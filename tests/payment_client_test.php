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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_btcrewards;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the payment service client.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_btcrewards\payment_client
 */
#[CoversClass(payment_client::class)]
final class payment_client_test extends \advanced_testcase {
    /**
     * A client that records the requests it would send and answers each with $response.
     *
     * @param array $response [HTTP code, raw body]
     * @return payment_client
     */
    private function recording_client(array $response = [200, '{"tx_id": "tx-1", "status": "processing"}']): payment_client {
        return new class ($response) extends payment_client {
            /** @var array[] Each request as [method, path, decoded body]. */
            public array $requests = [];

            /**
             * Store the response every request returns.
             *
             * @param array $response [HTTP code, raw body]
             */
            public function __construct(
                /** @var array [HTTP code, raw body] */
                private array $response
            ) {
                parent::__construct();
            }

            /**
             * Record the request and return the stored response.
             *
             * @param string $method
             * @param string $path
             * @param string|null $body
             * @param int $timeoutms
             * @return array
             */
            protected function request(string $method, string $path, ?string $body, int $timeoutms = 3000): array {
                $this->requests[] = [$method, $path, json_decode((string) $body, true)];
                return $this->response;
            }
        };
    }

    public function test_pay_sends_the_payout_key(): void {
        $this->resetAfterTest();
        $client = $this->recording_client();

        $result = $client->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(42));

        $this->assertCount(1, $client->requests);
        [$method, $path, $body] = $client->requests[0];
        $this->assertSame('POST', $method);
        $this->assertSame('/pay', $path);
        $this->assertSame([
            'payout_id'   => get_site_identifier() . ':42',
            'amount_sats' => 150,
            'destination' => 'student@pay.ismos.xyz',
        ], $body);
        $this->assertSame('tx-1', $result['tx_id']);
    }

    public function test_payout_keys_differ_per_row(): void {
        $this->resetAfterTest();
        $this->assertNotSame(payment_client::payout_key(1), payment_client::payout_key(2));
        $this->assertStringStartsWith(get_site_identifier() . ':', payment_client::payout_key(1));
    }

    public function test_non_positive_amounts_are_never_sent(): void {
        $this->resetAfterTest();
        $client = $this->recording_client();

        foreach ([0, -10] as $sats) {
            $result = $client->pay($sats, 'student@pay.ismos.xyz', payment_client::payout_key(1));
            $this->assertSame(payment_client::STATUS_FAILED, $result['status']);
            $this->assertFalse($result['retryable']);
            $this->assertFalse($result['transient']);
        }
        $this->assertSame([], $client->requests);
    }

    public function test_unknown_outcome_from_the_service_is_not_retryable(): void {
        $this->resetAfterTest();
        $client = $this->recording_client([200, json_encode([
            'tx_id' => '', 'status' => 'failed', 'dest_type' => 'ln_address',
            'error' => 'send outcome unknown', 'retryable' => false,
        ])]);

        $result = $client->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));

        $this->assertSame(payment_client::STATUS_FAILED, $result['status']);
        $this->assertFalse($result['retryable']);
    }

    public function test_conflict_from_the_service_is_not_retryable(): void {
        $this->resetAfterTest();
        $client = $this->recording_client([409, '{"detail": "payout_id was already used for a different payment"}']);

        $result = $client->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));

        $this->assertFalse($result['retryable']);
        $this->assertFalse($result['transient']);
        $this->assertStringContainsString('409', $result['error']);
    }

    public function test_codes_that_do_not_refuse_the_payout_are_transient(): void {
        $this->resetAfterTest();
        foreach ([0, 300, 302, 401, 403, 404, 408, 429, 500, 502, 503] as $code) {
            $client = $this->recording_client([$code, '{"detail": "x"}']);
            $result = $client->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));
            $this->assertTrue($result['transient'], "HTTP $code");
            $this->assertTrue($result['retryable'], "HTTP $code");
        }
    }

    public function test_a_refused_payout_is_final(): void {
        $this->resetAfterTest();
        foreach ([400 => '{"detail": "bad address"}', 422 => '{"detail": [{"msg": "too long"}]}'] as $code => $body) {
            $result = $this->recording_client([$code, $body])
                ->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));
            $this->assertSame(payment_client::STATUS_FAILED, $result['status'], "HTTP $code");
            $this->assertFalse($result['transient'], "HTTP $code");
            $this->assertFalse($result['retryable'], "HTTP $code");
        }
        $this->assertStringContainsString('too long', $result['error']);
    }

    public function test_an_unusable_success_answer_is_transient(): void {
        $this->resetAfterTest();
        $bodies = [
            '', '{"tx_id": "tx-1", "sta', 'null', '[]', '{}', '"settled"', '<html>login</html>',
            '{"tx_id": "tx-1"}', '{"tx_id": "tx-1", "status": "queued"}', '{"tx_id": "tx-1", "status": ["settled"]}',
            '{"status": "accepted"}', '{"tx_id": "", "status": "processing"}', '{"tx_id": null, "status": "settled"}',
            '{"tx_id": ["tx-1"], "status": "settled"}',
        ];
        foreach ($bodies as $body) {
            $result = $this->recording_client([200, $body])
                ->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));
            $this->assertTrue($result['transient'], $body);
            $this->assertSame('', $result['tx_id'], $body);
            $this->assertStringContainsString('HTTP 200', $result['error'], $body);
        }
    }

    public function test_every_sent_status_with_its_payment_id_is_accepted(): void {
        $this->resetAfterTest();
        foreach (['accepted', 'processing', 'settled'] as $status) {
            $result = $this->recording_client([200, json_encode(['tx_id' => 'tx-1', 'status' => $status])])
                ->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));
            $this->assertSame([$status, 'tx-1', false], [$result['status'], $result['tx_id'], $result['transient']]);
            $this->assertTrue($result['retryable']);
        }
    }

    public function test_service_answer_is_not_transient(): void {
        $this->resetAfterTest();
        $client = $this->recording_client([200, '{"tx_id": "", "status": "failed", "retryable": true}']);
        $result = $client->pay(150, 'student@pay.ismos.xyz', payment_client::payout_key(7));
        $this->assertFalse($result['transient']);
        $this->assertTrue($result['retryable']);
    }

    public function test_release_check_asks_about_the_payout_key(): void {
        $this->resetAfterTest();
        $client = $this->recording_client([200, json_encode(
            ['payout_id' => 'x', 'releasable' => false, 'reason' => 'it can still settle', 'releasable_at' => 1800000000]
        )]);

        $answer = $client->release_check(42);

        $this->assertSame(['releasable' => false, 'reason' => 'it can still settle', 'releasable_at' => 1800000000,
            'check_by_hand' => false], $answer);
        $this->assertSame(
            ['GET', '/payouts/release?payout_id=' . rawurlencode(payment_client::payout_key(42)), null],
            $client->requests[0]
        );
    }

    public function test_release_check_without_a_clear_answer_throws(): void {
        $this->resetAfterTest();
        $answers = [
            [0, ''], [404, '{"detail": "Not Found"}'], [503, '{"detail": "payment lookup unavailable"}'],
            [302, ''], [200, ''], [200, '{}'], [200, '{"releasable": "yes", "reason": ""}'],
            [200, '{"releasable": true}'], [200, '{"releasable": true, "reason": "x", "releasable_at": "soon"}'],
        ];
        foreach ($answers as [$code, $body]) {
            try {
                $this->recording_client([$code, $body])->release_check(1);
                $this->fail("HTTP $code $body must not count as an answer.");
            } catch (\moodle_exception $e) {
                $this->assertSame('requeue_check_unavailable', $e->errorcode, "HTTP $code $body");
            }
        }
    }

    public function test_service_with_an_untrusted_certificate_is_refused(): void {
        $this->resetAfterTest();
        // A service on the configured host name, but with a certificate no CA vouches for.
        [$server, $port] = $this->tls_server(make_request_directory(), false);
        try {
            set_config('payment_service_url', "https://localhost:$port", 'local_btcrewards');
            set_config('payment_service_secret', 'test-token', 'local_btcrewards');

            // The token is never sent: the TLS handshake fails before the request.
            $this->expectException(\moodle_exception::class);
            (new payment_client())->fetch_balance();
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    public function test_service_with_a_trusted_certificate_is_reached(): void {
        global $CFG;
        $this->resetAfterTest();
        // The same service, with a certificate from a CA Moodle trusts.
        $dir = make_request_directory();
        [$server, $port] = $this->tls_server($dir, true);
        copy("$dir/ca.pem", "$CFG->dataroot/moodleorgca.crt");
        try {
            set_config('payment_service_url', "https://localhost:$port", 'local_btcrewards');
            set_config('payment_service_secret', 'test-token', 'local_btcrewards');

            // The openssl status page isn't JSON, so the balance reads as zero.
            $this->assertSame(0, (new payment_client())->fetch_balance()['balance_sat']);
        } finally {
            unlink("$CFG->dataroot/moodleorgca.crt");
            proc_terminate($server);
            proc_close($server);
        }
    }

    public function test_redirects_from_the_service_are_not_followed(): void {
        $this->resetAfterTest();
        // A service that redirects /balance elsewhere and records any token sent there.
        $dir = make_request_directory();
        file_put_contents("$dir/router.php", '<?php
            if ($_SERVER["REQUEST_URI"] === "/balance") {
                header("Location: /elsewhere", true, 302);
            } else {
                file_put_contents(__DIR__ . "/leaked", $_SERVER["HTTP_X_INTERNAL_TOKEN"] ?? "");
                echo "{\"balance_sat\": 1}";
            }');
        $port = $this->free_port();
        $server = $this->serve([PHP_BINARY, '-S', "localhost:$port", "$dir/router.php"], $port);
        try {
            set_config('payment_service_url', "http://localhost:$port", 'local_btcrewards');
            set_config('payment_service_secret', 'test-token', 'local_btcrewards');

            try {
                (new payment_client())->fetch_balance();
                $this->fail('A redirect must not count as an answer.');
            } catch (\moodle_exception $e) {
                $this->assertSame('HTTP 302', $e->a);
            }
            $this->assertFileDoesNotExist("$dir/leaked");
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /**
     * Start an HTTPS server for localhost.
     *
     * @param string $dir Where the certificates go.
     * @param bool $signed Sign the certificate with a test CA, written to $dir/ca.pem.
     *                     Otherwise it is self-signed.
     * @return array The server process and its port.
     */
    private function tls_server(string $dir, bool $signed): array {
        exec('command -v openssl', $unused, $status);
        if ($status !== 0) {
            $this->markTestSkipped('openssl is needed to serve HTTPS.');
        }
        $quiet = ' 2>/dev/null';
        if ($signed) {
            file_put_contents("$dir/san.ext", "subjectAltName=DNS:localhost\n");
            exec("openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=test-ca" .
                " -keyout $dir/ca.key -out $dir/ca.pem$quiet");
            exec("openssl req -newkey rsa:2048 -nodes -subj /CN=localhost" .
                " -keyout $dir/key.pem -out $dir/cert.csr$quiet");
            exec("openssl x509 -req -in $dir/cert.csr -CA $dir/ca.pem -CAkey $dir/ca.key -CAcreateserial" .
                " -days 1 -extfile $dir/san.ext -out $dir/cert.pem$quiet");
        } else {
            exec("openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost" .
                " -addext subjectAltName=DNS:localhost -keyout $dir/key.pem -out $dir/cert.pem$quiet");
        }
        $port = $this->free_port();
        $server = $this->serve(['openssl', 's_server', '-accept', (string) $port, '-www',
            '-cert', "$dir/cert.pem", '-key', "$dir/key.pem"], $port);
        return [$server, $port];
    }

    /**
     * A local port nothing listens on.
     *
     * @return int
     */
    private function free_port(): int {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        return $port;
    }

    /**
     * Start a local server and wait until it accepts connections.
     *
     * Fails the test if it never does, so a test can't pass against no server at all.
     *
     * @param array $command The server command line.
     * @param int $port The port it listens on.
     * @return resource The server process.
     */
    private function serve(array $command, int $port) {
        $server = proc_open($command, [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 50; $i++) {
            if ($connection = @fsockopen('localhost', $port)) {
                fclose($connection);
                return $server;
            }
            usleep(100000);
        }
        proc_terminate($server);
        proc_close($server);
        $this->fail('The test server did not start: ' . implode(' ', $command));
    }
}
