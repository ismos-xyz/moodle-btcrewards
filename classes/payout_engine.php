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
 * Payout engine: records points, handles claims, submits pending payouts.
 *
 * Status transitions to terminal states (paid / failed) happen in webhook.php,
 * not here — the payment microservice pushes those updates to us.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

use local_btcrewards\points_source\base as points_source;
use local_btcrewards\points_source\factory as points_source_factory;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/btcrewards/lib.php');

/**
 * Coordinates point awards, student claims, and queue draining.
 */
class payout_engine {
    /** @var points_source */
    private $source;

    /**
     * Create an engine reading points from the given source.
     *
     * @param points_source|null $source Defaults to the configured points source.
     */
    public function __construct(?points_source $source = null) {
        $this->source = $source ?? points_source_factory::get();
    }

    /**
     * Record a points award. Silently no-ops on duplicate (userid, component, itemid).
     *
     * @param int $userid User who earned the points.
     * @param int $courseid Course the points were earned in.
     * @param int $points Points to award; nothing is recorded when not positive.
     * @param string $component What earned them: 'course', 'grade_items' or 'badge'.
     * @param int $itemid Id of the course, grade item or badge.
     * @return bool True if a new row was inserted, false if duplicate.
     */
    public function award_points(int $userid, int $courseid, int $points, string $component, int $itemid): bool {
        global $DB;

        if ($points <= 0) {
            return false;
        }

        try {
            $DB->insert_record('local_btcrewards_points', (object) [
                'userid'      => $userid,
                'courseid'    => $courseid,
                'points'      => $points,
                'component'   => $component,
                'itemid'      => $itemid,
                'timecreated' => time(),
            ]);
            return true;
        } catch (\dml_write_exception $e) {
            return false;
        }
    }

    /**
     * Claim all unclaimed points as a queued payout.
     *
     * @param int    $userid
     * @param string $destination
     * @param bool   $adminoverride Skip the course's approval step.
     * @param payment_client|null $client Defaults to a client for the configured service.
     * @return int Id of the new payout.
     * @throws \moodle_exception When misconfigured, below threshold, missing address, or already claiming.
     */
    public function claim(
        int $userid,
        string $destination,
        bool $adminoverride = false,
        ?payment_client $client = null
    ): int {
        $destination = $this->validate_destination($destination);

        // One claim at a time per user. A second one (e.g. a double-clicked
        // submit) is refused rather than queued: the first takes every point.
        $lock = \core\lock\lock_config::get_lock_factory('local_btcrewards')->get_lock("claim_$userid", 0);
        if (!$lock) {
            throw new \moodle_exception('claim_concurrent', 'local_btcrewards');
        }
        try {
            return $this->claim_locked($userid, $destination, $adminoverride, $client ?? new payment_client());
        } finally {
            $lock->release();
        }
    }

    /**
     * Claim the user's unclaimed points while holding their claim lock.
     *
     * @param int $userid
     * @param string $destination Trimmed destination.
     * @param bool $adminoverride Skip the course's approval step.
     * @param payment_client $client Client used to fetch the BTC/USD rate.
     * @return int Id of the new payout.
     * @throws \moodle_exception When misconfigured, below threshold, invalid address, or already claimed.
     */
    private function claim_locked(
        int $userid,
        string $destination,
        bool $adminoverride,
        payment_client $client
    ): int {
        global $DB;

        // Read the points once: the amount and the linked rows must come from
        // the same read, or points awarded in between change only one of them.
        $points   = $this->source->get_unclaimed_rows($userid);
        $pointids = array_keys($points);
        $usdcents = $this->compute_claim_value(array_sum($points));

        $this->validate_ln_address($destination);

        [$ratecents, $sats] = $this->lock_rate_and_sats($usdcents, $client);

        $initialstatus = $adminoverride
            ? payout_status::PENDING
            : $this->initial_status_for_points($pointids);

        // Second line of defence behind the lock: the unique index on
        // local_btcrewards_payout_items.pointsid rejects points already linked to a
        // payout, and the transaction rolls this claim's queue row back too,
        // leaving no orphan to be paid.
        $transaction = $DB->start_delegated_transaction();
        try {
            $payoutid = $this->persist_claim(
                $userid,
                $usdcents,
                $ratecents,
                $sats,
                $destination,
                $pointids,
                $initialstatus
            );
            $transaction->allow_commit();
            return $payoutid;
        } catch (\dml_write_exception $e) {
            $transaction->rollback(new \moodle_exception('claim_concurrent', 'local_btcrewards'));
        }
    }

    /**
     * If any source course requires admin approval, the queue row starts in
     * pending_approval; otherwise it goes straight to pending.
     *
     * @param int[] $pointids Ids of the claimed points rows.
     * @return string Initial payout status.
     */
    private function initial_status_for_points(array $pointids): string {
        global $DB;
        [$sql, $params] = $DB->get_in_or_equal($pointids);
        $courseids = $DB->get_fieldset_sql(
            "SELECT DISTINCT courseid FROM {local_btcrewards_points} WHERE id $sql",
            $params
        );
        foreach ($courseids as $cid) {
            if (course_config::claim_mode((int) $cid) === course_config::CLAIM_MODE_ADMIN_APPROVAL) {
                return payout_status::PENDING_APPROVAL;
            }
        }
        return payout_status::PENDING;
    }

    /**
     * Trim and require a non-empty destination string.
     *
     * @param string $destination
     * @return string The trimmed destination.
     * @throws \moodle_exception
     */
    private function validate_destination(string $destination): string {
        $destination = trim($destination);
        if ($destination === '') {
            throw new \moodle_exception('claim_no_destination', 'local_btcrewards');
        }
        return $destination;
    }

    /**
     * Read pricing config, compute the value of the claimed points in USD
     * cents, and gate against the configured minimum payout.
     *
     * @param int $points
     * @return int USD cents the user is claiming.
     * @throws \moodle_exception
     */
    private function compute_claim_value(int $points): int {
        $minpayoutcents = local_btcrewards_min_payout_cents();
        $centsperpoint  = local_btcrewards_cents_per_point();

        if ($minpayoutcents <= 0 || $centsperpoint <= 0) {
            throw new \moodle_exception('claim_misconfigured', 'local_btcrewards');
        }

        $usdcents = $points * $centsperpoint;
        if ($usdcents < $minpayoutcents) {
            throw new \moodle_exception(
                'claim_below_threshold',
                'local_btcrewards',
                '',
                number_format($minpayoutcents / 100, 2)
            );
        }
        return $usdcents;
    }

    /**
     * Lock the BTC/USD rate and convert the claim value to sats. The rate
     * stays on the queue row for audit so the same number is used at submit
     * time even if the live rate has drifted.
     *
     * @param int $usdcents Claim value, in US cents.
     * @param payment_client $client Client used to fetch the rate.
     * @return array{0: int, 1: int} [rate_cents_per_btc, sats]
     */
    private function lock_rate_and_sats(int $usdcents, payment_client $client): array {
        $ratecents = $client->fetch_rate();
        $sats      = (int) round($usdcents * 100000000 / $ratecents);
        return [$ratecents, $sats];
    }

    /**
     * Require a Lightning address on the configured allowed domain.
     *
     * @param string $destination
     * @return void
     * @throws \moodle_exception When no domain is configured or the address doesn't match it.
     */
    private function validate_ln_address(string $destination): void {
        $domain = strtolower(trim((string) get_config('local_btcrewards', 'allowed_ln_domain')));
        if ($domain === '') {
            throw new \moodle_exception('claim_misconfigured', 'local_btcrewards');
        }
        $expected = '/^[a-z0-9._%+-]+@' . preg_quote($domain, '/') . '$/i';
        if (!preg_match($expected, $destination)) {
            throw new \moodle_exception('claim_invalid_ln_address', 'local_btcrewards', '', $domain);
        }
    }

    /**
     * Insert the queue row and link every consumed point.
     *
     * @param int $userid
     * @param int $usdcents Claim value, in US cents.
     * @param int $ratecents Locked BTC/USD rate, in US cents per BTC.
     * @param int $sats Amount to pay, in sats.
     * @param string $destination
     * @param int[] $pointids Ids of the claimed points rows.
     * @param string $initialstatus Status the queue row starts in.
     * @return int payoutid of the new queue row.
     */
    private function persist_claim(
        int $userid,
        int $usdcents,
        int $ratecents,
        int $sats,
        string $destination,
        array $pointids,
        string $initialstatus
    ): int {
        global $DB;
        $now = time();
        $payoutid = $DB->insert_record('local_btcrewards_payout_queue', (object) [
            'userid'       => $userid,
            'usd_cents'    => $usdcents,
            'btc_usd_rate' => $ratecents,
            'sats'         => $sats,
            'destination'  => $destination,
            'dest_type'    => 'ln_address',
            'status'       => $initialstatus,
            'txid'         => null,
            'preimage'     => null,
            'attempts'     => 0,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        foreach ($pointids as $pid) {
            $DB->insert_record('local_btcrewards_payout_items', (object) [
                'payoutid' => $payoutid,
                'pointsid' => $pid,
            ]);
        }
        return (int) $payoutid;
    }

    /**
     * Free the points consumed by a failed payout so they can be claimed again.
     *
     * Admin-only — callers are responsible for authorization. The failed row
     * stays in the queue as an audit record, but its local_btcrewards_payout_items
     * links are dropped, returning those points to the user's unclaimed balance.
     *
     * A payout reported failed can still be paid later, and then the points
     * would be paid twice. So the payment service must first confirm it can no
     * longer be paid. When the service can't tell, an admin who checked the
     * wallet can release it anyway with $byhand, which is noted on the row.
     *
     * @param int  $payoutid
     * @param bool $byhand Release although the service can't confirm it.
     * @param payment_client|null $client Defaults to a client for the configured service.
     * @throws \moodle_exception When the row isn't failed or doesn't exist, or the service doesn't allow it.
     */
    public function requeue_failed(int $payoutid, bool $byhand = false, ?payment_client $client = null): void {
        global $DB, $USER;

        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $payoutid], '*', MUST_EXIST);
        if ($row->status !== payout_status::FAILED) {
            throw new \moodle_exception('requeue_not_failed', 'local_btcrewards');
        }
        $check = ($client ?? new payment_client())->release_check($payoutid);
        $fields = [];
        if (!$check['releasable']) {
            if ($check['releasable_at'] !== null) {
                throw new \moodle_exception('requeue_wait', 'local_btcrewards', '', userdate($check['releasable_at']));
            }
            if (!$byhand || !$check['check_by_hand']) {
                // The reason is the payment service's text: escape it, it ends up in an admin notification.
                throw new \moodle_exception('requeue_refused', 'local_btcrewards', '', s($check['reason']));
            }
            $fields['last_error'] = trim(($row->last_error ?? '') . "\nPoints released by hand by user {$USER->id} on "
                . userdate(time(), '%Y-%m-%d %H:%M %Z', 99, false)
                . ". The payment service could not confirm the payment did not go out: {$check['reason']}");
        }
        // Change the status first: the points return only if this call made the change.
        $transaction = $DB->start_delegated_transaction();
        try {
            if (!payout_queue::transition($payoutid, payout_status::FAILED, payout_status::REQUEUED, $fields)) {
                throw new \moodle_exception('requeue_not_failed', 'local_btcrewards');
            }
            $DB->delete_records('local_btcrewards_payout_items', ['payoutid' => $payoutid]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Admin approves a pending_approval row: it becomes pending and the next
     * cron tick will submit it.
     *
     * @param int $payoutid
     * @return void
     * @throws \moodle_exception When the row is missing or not pending approval.
     */
    public function approve_pending(int $payoutid): void {
        $this->load_pending_approval($payoutid);
        if (!payout_queue::transition($payoutid, payout_status::PENDING_APPROVAL, payout_status::PENDING)) {
            throw new \moodle_exception('approval_not_pending', 'local_btcrewards');
        }
    }

    /**
     * Admin rejects a pending_approval row: drop the items so points return
     * to the user's unclaimed balance, mark the row REQUEUED.
     *
     * @param int $payoutid
     * @return void
     * @throws \moodle_exception When the row is missing or not pending approval.
     */
    public function reject_pending(int $payoutid): void {
        global $DB;
        $this->load_pending_approval($payoutid);
        // Change the status first: the points return only if this call made the change.
        $transaction = $DB->start_delegated_transaction();
        try {
            if (!payout_queue::transition($payoutid, payout_status::PENDING_APPROVAL, payout_status::REQUEUED)) {
                throw new \moodle_exception('approval_not_pending', 'local_btcrewards');
            }
            $DB->delete_records('local_btcrewards_payout_items', ['payoutid' => $payoutid]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Load a queue row that must be in pending_approval — used by both the
     * approve and reject paths.
     *
     * @param int $payoutid
     * @return \stdClass The queue row.
     * @throws \moodle_exception When the row is missing or not pending approval.
     */
    private function load_pending_approval(int $payoutid): \stdClass {
        global $DB;
        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $payoutid], '*', MUST_EXIST);
        if ($row->status !== payout_status::PENDING_APPROVAL) {
            throw new \moodle_exception('approval_not_pending', 'local_btcrewards');
        }
        return $row;
    }

    /**
     * Process the payout queue: submit pending rows to the payment service.
     *
     * Terminal states (paid/failed) usually arrive later via webhook.php; this
     * loop only moves rows from PENDING to ACCEPTED (or PAID/FAILED if the
     * service responds synchronously).
     *
     * The service's webhook can change a row while /pay is in flight, so each
     * result is written only if the row is still pending: the webhook's final
     * state wins over the older /pay answer.
     *
     * @param payment_client|null $client Defaults to a client for the configured service.
     */
    public function process_queue(?payment_client $client = null): void {
        global $DB;

        $maxattempts = (int) get_config('local_btcrewards', 'max_attempts');
        $client = $client ?? new payment_client();

        $ids = $DB->get_fieldset_select('local_btcrewards_payout_queue', 'id', 'status = ?', [payout_status::PENDING]);
        foreach ($ids as $id) {
            // Earlier rows can take a minute each: check this one is still pending.
            $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id, 'status' => payout_status::PENDING]);
            if (!$row) {
                continue;
            }
            $this->submit($row, $client, $maxattempts);
        }
    }

    /**
     * Submit one pending payout and record the outcome.
     *
     * A payout becomes FAILED only when the service says so. An admin can then
     * return its points, so failing one whose outcome is unknown could pay the
     * student twice.
     *
     * @param \stdClass $row The pending queue row.
     * @param payment_client $client
     * @param int $maxattempts Attempts after which a retryable failure becomes final.
     * @return void
     */
    private function submit(\stdClass $row, payment_client $client, int $maxattempts): void {
        $attempts = (int) $row->attempts + 1;
        $fields = [];
        try {
            $result = $client->pay(
                (int) $row->sats,
                (string) $row->destination,
                payment_client::payout_key((int) $row->id)
            );
            if (!empty($result['transient'])) {
                // The answer doesn't tell whether the payout was paid (see
                // payment_client::pay). Retry the same key next run without
                // spending an attempt.
                $status = payout_status::PENDING;
                $fields['last_error'] = (string) $result['error'];
            } else {
                $fields['attempts'] = $attempts;
                if (!empty($result['tx_id'])) {
                    $fields['txid'] = $result['tx_id'];
                }
                if (!empty($result['dest_type'])) {
                    $fields['dest_type'] = $result['dest_type'];
                }
                $fields['last_error'] = !empty($result['error']) ? (string) $result['error'] : null;
                $status = $this->next_status($result, $attempts, $maxattempts);
            }
        } catch (\Throwable $e) {
            // The pay() call doesn't throw under normal HTTP/timeout conditions, so
            // hitting this means an unexpected error inside the client or
            // status mapping. The request may have gone out: the outcome is
            // unknown, as above.
            debugging('payout submit error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $fields['last_error'] = 'exception: ' . $e->getMessage();
            $status = payout_status::PENDING;
        }

        if (
            !payout_queue::transition($row->id, payout_status::PENDING, $status, $fields)
                && $status === payout_status::PAID
        ) {
            // The row changed during the call, and the service says the money
            // left: that must not stay recorded as failed. Apply it as the
            // settled webhook would.
            payout_event::apply((string) ($fields['txid'] ?? $row->txid), 'settled');
        }
    }

    /**
     * Map the service's /pay response onto a plugin-side queue status.
     *
     * @param array $result The service's /pay response.
     * @param int $attempts Attempts made, including this one.
     * @param int $maxattempts Attempts after which a retryable failure becomes final.
     * @return string
     */
    private function next_status(array $result, int $attempts, int $maxattempts): string {
        $servicestatus = $result['status'] ?? '';
        $retryable     = (bool) ($result['retryable'] ?? true);

        if ($servicestatus === payment_client::STATUS_SETTLED) {
            // Rare: payment completed synchronously before the webhook raced us.
            return payout_status::PAID;
        }
        if ($servicestatus === payment_client::STATUS_FAILED) {
            // Permanent failures (amount mismatch, bad destination) are
            // marked terminal immediately — retrying won't change the outcome.
            if (!$retryable || $attempts >= $maxattempts) {
                return payout_status::FAILED;
            }
            return payout_status::PENDING;
        }
        if (
            $servicestatus === payment_client::STATUS_PROCESSING ||
            $servicestatus === payment_client::STATUS_ACCEPTED
        ) {
            return payout_status::ACCEPTED;
        }
        // Unrecognised status: the outcome is unknown, ask again.
        return payout_status::PENDING;
    }
}
