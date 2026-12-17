<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * HTTP client for the internal payment microservice.
 *
 * The service classifies the destination itself (bolt11/bolt12/ln_address/onchain)
 * and pushes terminal state back via webhook — the plugin no longer polls.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

/**
 * REST client wrapping the payment microservice POST /pay contract.
 */
class payment_client {
    /** @var string */
    private $baseurl;

    /** @var string */
    private $secret;

    /** Initial state — submitted, nothing observable yet. */
    public const STATUS_ACCEPTED = 'accepted';

    /** In flight on Lightning or broadcast awaiting confirmations. */
    public const STATUS_PROCESSING = 'processing';

    /** Final, confirmed. */
    public const STATUS_SETTLED = 'settled';

    /** Terminal failure. */
    public const STATUS_FAILED = 'failed';

    /** HTTP codes with which the service refuses a payout: bad request, key used for another payment, invalid fields. */
    private const REFUSED_CODES = [400, 409, 422];

    /**
     * Read the service URL and shared secret from the plugin settings.
     */
    public function __construct() {
        $this->baseurl = rtrim((string) get_config('local_btcrewards', 'payment_service_url'), '/');
        $this->secret  = (string) get_config('local_btcrewards', 'payment_service_secret');
    }

    /**
     * The service's idempotency key for a payout queue row: unique per Moodle
     * site, so two sites sharing one service can't collide.
     *
     * @param int $payoutid local_btcrewards_payout_queue.id
     * @return string
     */
    public static function payout_key(int $payoutid): string {
        return get_site_identifier() . ':' . $payoutid;
    }

    /**
     * Submit a new payment. The service auto-detects the destination type.
     * Terminal state arrives later via the webhook, not via polling.
     *
     * The service pays a $payoutkey at most once, so retrying the same key
     * after a timeout or error is always safe.
     *
     * Never throws — transport / HTTP errors are reported as status=failed with
     * a `retryable` flag so the caller can decide whether to retry. `transient`
     * marks answers that don't tell what happened to the payout (service
     * unreachable, timed out, busy, misconfigured, daily cap reached, garbled
     * answer): an earlier attempt may have paid it, so the caller must keep it
     * and retry the same key later without counting it as an attempt.
     *
     * @param int    $sats
     * @param string $destination  Bitcoin address, bolt11, bolt12 offer, or LN address.
     * @param string $payoutkey    From payout_key().
     * @return array{tx_id: string, status: string, dest_type: string, error: string, retryable: bool, transient: bool}
     */
    public function pay(int $sats, string $destination, string $payoutkey): array {
        if ($sats <= 0) {
            return self::no_payment("invalid amount: $sats sats", false);
        }
        $payload = json_encode([
            'payout_id'   => $payoutkey,
            'amount_sats' => $sats,
            'destination' => $destination,
        ]);

        [$code, $raw] = $this->request('POST', '/pay', $payload, 60000);

        if ($code < 200 || $code >= 300) {
            // Only the codes the service uses to refuse a payout are final. Any
            // other says nothing about it: timeouts (0, 408), redirects, a wrong
            // token or URL (401, 403, 404), the daily cap (429), 5xx.
            $final = in_array($code, self::REFUSED_CODES, true);
            $decoded = json_decode($raw, true);
            $detail = is_array($decoded) ? ($decoded['detail'] ?? $decoded['error'] ?? '') : '';
            $detail = is_string($detail) ? $detail : json_encode($detail);
            return self::no_payment("HTTP $code: $detail", !$final);
        }

        $response = json_decode($raw, true);
        $status = is_array($response) ? ($response['status'] ?? null) : null;
        $txid = is_array($response) ? ($response['tx_id'] ?? '') : '';
        $sent = in_array($status, [self::STATUS_ACCEPTED, self::STATUS_PROCESSING, self::STATUS_SETTLED], true);
        // Without its tx_id, a sent payment could never be matched to its webhook.
        if (!is_string($txid) || ($sent ? $txid === '' : $status !== self::STATUS_FAILED)) {
            return self::no_payment("HTTP $code: unusable answer: " . shorten_text(clean_param($raw, PARAM_TEXT), 200), true);
        }
        return [
            'tx_id'     => $txid,
            'status'    => $status,
            'dest_type' => (string) ($response['dest_type'] ?? ''),
            'error'     => (string) ($response['error'] ?? ''),
            // Default to retryable=true if the service omits the flag, so older
            // service builds stay compatible.
            'retryable' => (bool) ($response['retryable'] ?? true),
            'transient' => false,
        ];
    }

    /**
     * A pay() result for an answer that carries no payment.
     *
     * @param string $error
     * @param bool   $transient True if the payout may still have been paid; false if it was refused.
     * @return array
     */
    private static function no_payment(string $error, bool $transient): array {
        return [
            'tx_id'     => '',
            'status'    => self::STATUS_FAILED,
            'dest_type' => '',
            'error'     => $error,
            'retryable' => $transient,
            'transient' => $transient,
        ];
    }

    /**
     * Ask the service whether a failed payout's points can be returned to the
     * student: only once its payment can no longer arrive.
     *
     * @param int $payoutid local_btcrewards_payout_queue.id
     * @return array{releasable: bool, reason: string, releasable_at: ?int, check_by_hand: bool}
     *         releasable_at: when to ask again, if only waiting is needed.
     *         check_by_hand: the service can't tell; a person checking the wallet must decide.
     * @throws \moodle_exception If the service can't answer.
     */
    public function release_check(int $payoutid): array {
        // The service may ask the receiver about each invoice, 20 s at most each.
        [$code, $raw] = $this->request(
            'GET',
            '/payouts/release?payout_id=' . rawurlencode(self::payout_key($payoutid)),
            null,
            45000
        );
        $body = json_decode($raw, true);
        $at = $body['releasable_at'] ?? null;
        if (
            $code !== 200 || !is_array($body) || !is_bool($body['releasable'] ?? null)
                || !is_string($body['reason'] ?? null) || !(is_int($at) || $at === null)
        ) {
            throw new \moodle_exception('requeue_check_unavailable', 'local_btcrewards', '', "HTTP $code");
        }
        return [
            'releasable'    => $body['releasable'],
            'reason'        => $body['reason'],
            'releasable_at' => $at,
            'check_by_hand' => ($body['check_by_hand'] ?? false) === true,
        ];
    }

    /**
     * Fetch the current BTC/USD rate in cents per BTC from the payment service.
     *
     * @return int
     * @throws \moodle_exception If the service is unreachable or can't resolve a rate.
     */
    public function fetch_rate(): int {
        $cache = \cache::make('local_btcrewards', 'service_rate');
        if (($cents = $cache->get('cents')) !== false) {
            return (int) $cents;
        }
        $body = $this->get_json('/rate', 'error_rate_unavailable');
        $cents = (int) ($body['cents_per_btc'] ?? 0);
        if ($cents <= 0) {
            throw new \moodle_exception('error_rate_unavailable', 'local_btcrewards', '', 'no rate in body');
        }
        $cache->set('cents', $cents);
        return $cents;
    }

    /**
     * Fetch the wallet balance (settled + pending) from the payment service.
     *
     * @return array{balance_sat: int, pending_send_sat: int, pending_receive_sat: int}
     * @throws \moodle_exception
     */
    public function fetch_balance(): array {
        $cache = \cache::make('local_btcrewards', 'service_balance');
        if (($hit = $cache->get('wallet')) !== false) {
            return $hit;
        }
        $body = $this->get_json('/balance', 'error_balance_unavailable');
        $wallet = [
            'balance_sat'         => (int) ($body['balance_sat'] ?? 0),
            'pending_send_sat'    => (int) ($body['pending_send_sat'] ?? 0),
            'pending_receive_sat' => (int) ($body['pending_receive_sat'] ?? 0),
        ];
        $cache->set('wallet', $wallet);
        return $wallet;
    }

    /**
     * Create a bolt11 invoice that pays into the service wallet, so an admin
     * can fund it from an external wallet.
     *
     * @param int $sats Amount the invoice should request.
     * @return array{payment_request: string, fee_sat: int}
     * @throws \moodle_exception If the service is unreachable or refuses.
     */
    public function create_deposit_invoice(int $sats): array {
        $payload = json_encode(['amount_sats' => $sats]);
        [$code, $raw] = $this->request('POST', '/deposit', $payload, 30000);
        if ($code < 200 || $code >= 300) {
            throw new \moodle_exception('error_deposit_unavailable', 'local_btcrewards', '', "HTTP $code");
        }
        $body = json_decode((string) $raw, true) ?: [];
        $invoice = (string) ($body['payment_request'] ?? '');
        if ($invoice === '') {
            throw new \moodle_exception('error_deposit_unavailable', 'local_btcrewards', '', 'no invoice in body');
        }
        return ['payment_request' => $invoice, 'fee_sat' => (int) ($body['fee_sat'] ?? 0)];
    }

    /**
     * GET a JSON endpoint and return the decoded body. Centralises the
     * request → 2xx → decode dance shared by every read endpoint.
     *
     * @param string $path Endpoint path, relative to the service URL.
     * @param string $errkey Lang string used when the response is non-2xx.
     * @return array Decoded body (empty array if not JSON-parseable).
     * @throws \moodle_exception on non-2xx response.
     */
    private function get_json(string $path, string $errkey): array {
        [$code, $raw] = $this->request('GET', $path, null);
        if ($code < 200 || $code >= 300) {
            throw new \moodle_exception($errkey, 'local_btcrewards', '', "HTTP $code");
        }
        return json_decode((string) $raw, true) ?: [];
    }

    /**
     * Send a request to the payment service with the internal token.
     *
     * Returns code 0 and an empty body when no service URL is configured.
     *
     * @param string $method HTTP method: POST, or anything else for GET.
     * @param string $path Endpoint path, relative to the service URL.
     * @param string|null $body JSON body for a POST.
     * @param int $timeoutms Total request timeout, in milliseconds.
     * @return array{0: int, 1: string} HTTP code and raw body.
     */
    protected function request(string $method, string $path, ?string $body, int $timeoutms = 3000): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        if ($this->baseurl === '') {
            return [0, ''];
        }

        // Ignoresecurity: the payment service URL is an admin-configured internal
        // endpoint and usually resolves to localhost/LAN, which Moodle's default
        // SSRF blocklist would reject.
        $curl = new \curl(['ignoresecurity' => true]);
        $curl->setopt([
            'CURLOPT_CONNECTTIMEOUT_MS' => 2000,
            'CURLOPT_TIMEOUT_MS'        => $timeoutms,
            // This request carries the token that authorizes wallet payouts. Moodle's
            // curl skips certificate checks and repeats the request, token included,
            // at any URL the answer redirects to; the service never redirects.
            'CURLOPT_SSL_VERIFYPEER'    => true,
            'CURLOPT_FOLLOWLOCATION'    => false,
        ]);
        $curl->setHeader([
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Internal-Token: ' . $this->secret,
        ]);

        $url = $this->baseurl . $path;
        if ($method === 'POST') {
            $raw = $curl->post($url, $body ?? '');
        } else {
            $raw = $curl->get($url);
        }

        $info = $curl->get_info();
        $code = (int) ($info['http_code'] ?? 0);
        return [$code, (string) $raw];
    }
}
