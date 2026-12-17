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
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(payout_engine::class)]
/**
 * Tests for draining the payout queue.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_btcrewards\payout_engine
 */
final class payout_engine_test extends \advanced_testcase {
    /**
     * A client that answers pay() with the given results in order and records each call.
     *
     * @param array[] $results Results pay() returns, one per call.
     * @return payment_client
     */
    private function scripted_client(array $results): payment_client {
        return new class ($results) extends payment_client {
            /** @var array[] Each call as [sats, destination, payout key]. */
            public array $calls = [];

            /**
             * Store the results pay() returns.
             *
             * @param array[] $results Results pay() returns, one per call.
             */
            public function __construct(
                /** @var array[] Results pay() returns, one per call. */
                private array $results
            ) {
                parent::__construct();
            }

            /**
             * Record the call and return the next stored result.
             *
             * @param int $sats
             * @param string $destination
             * @param string $payoutkey
             * @return array
             */
            public function pay(int $sats, string $destination, string $payoutkey): array {
                $this->calls[] = [$sats, $destination, $payoutkey];
                return array_shift($this->results) + ['tx_id' => '', 'dest_type' => '', 'error' => '', 'transient' => false];
            }
        };
    }

    /**
     * Insert a pending payout and return its id.
     *
     * @param int $attempts
     * @return int
     */
    private function pending_payout(int $attempts = 0): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        return (int) $DB->insert_record('local_btcrewards_payout_queue', (object) [
            'userid' => $user->id, 'usd_cents' => 100, 'btc_usd_rate' => 6000000, 'sats' => 1667,
            'destination' => 'student@pay.ismos.xyz', 'dest_type' => '', 'status' => payout_status::PENDING,
            'attempts' => $attempts, 'timecreated' => time(), 'timemodified' => time(),
        ]);
    }

    /**
     * Run one cron pass with the given client.
     *
     * @param payment_client $client
     */
    private function drain(payment_client $client): void {
        (new payout_engine())->process_queue($client);
    }

    public function test_every_attempt_sends_the_same_key(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 5, 'local_btcrewards');
        $id = $this->pending_payout();
        $client = $this->scripted_client([
            ['status' => payment_client::STATUS_FAILED, 'retryable' => true, 'error' => 'no route'],
            ['status' => payment_client::STATUS_PROCESSING, 'retryable' => true, 'tx_id' => 'tx-1'],
        ]);

        $this->drain($client);
        $this->drain($client);

        $this->assertSame(payment_client::payout_key($id), $client->calls[0][2]);
        $this->assertSame($client->calls[0][2], $client->calls[1][2]);
        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
        $this->assertSame(payout_status::ACCEPTED, $row->status);
        $this->assertSame('tx-1', $row->txid);
        $this->assertEquals(2, $row->attempts);
    }

    public function test_transient_failure_keeps_the_payout_pending_without_spending_an_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 1, 'local_btcrewards');
        $id = $this->pending_payout();
        $client = $this->scripted_client([
            ['status' => payment_client::STATUS_FAILED, 'retryable' => true, 'transient' => true, 'error' => 'HTTP 0: '],
            ['status' => payment_client::STATUS_FAILED, 'retryable' => true, 'transient' => true, 'error' => 'HTTP 429: cap'],
        ]);

        $this->drain($client);
        $this->drain($client);

        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
        $this->assertSame(payout_status::PENDING, $row->status);
        $this->assertEquals(0, $row->attempts);
        $this->assertSame('HTTP 429: cap', $row->last_error);
        $this->assertCount(2, $client->calls);
    }

    public function test_an_unknown_outcome_never_fails_the_payout(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 1, 'local_btcrewards');
        $id = $this->pending_payout(1);  // Already at the limit.

        $this->drain($this->scripted_client([['status' => 'queued', 'retryable' => true]]));
        $this->assertSame(payout_status::PENDING, $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $id]));

        $this->drain($this->client_during_pay(fn() => throw new \RuntimeException('client bug')));
        $this->assertDebuggingCalled();
        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
        $this->assertSame(payout_status::PENDING, $row->status);
        $this->assertSame('exception: client bug', $row->last_error);

        // An earlier attempt had paid it after all.
        $this->drain($this->scripted_client([['status' => payment_client::STATUS_SETTLED, 'tx_id' => 'tx-1']]));
        $this->assertSame(payout_status::PAID, $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $id]));
    }

    public function test_service_failure_fails_the_payout_after_the_last_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 2, 'local_btcrewards');
        $id = $this->pending_payout(1);
        $client = $this->scripted_client([
            ['status' => payment_client::STATUS_FAILED, 'retryable' => true, 'error' => 'no route'],
        ]);

        $this->drain($client);

        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
        $this->assertSame(payout_status::FAILED, $row->status);
        $this->assertSame('no route', $row->last_error);
    }

    public function test_final_failure_fails_the_payout_at_once(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 5, 'local_btcrewards');
        $id = $this->pending_payout();
        $client = $this->scripted_client([
            ['status' => payment_client::STATUS_FAILED, 'retryable' => false, 'tx_id' => 'tx-1', 'error' => ''],
        ]);

        $this->drain($client);

        $this->assertSame(payout_status::FAILED, $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $id]));
    }

    /**
     * A client whose pay() runs $during, as if it happened while the call was in flight.
     *
     * @param callable $during Returns the pay() result, or throws.
     * @return payment_client
     */
    private function client_during_pay(callable $during): payment_client {
        return new class ($during) extends payment_client {
            /**
             * Store the callback that pay() runs.
             *
             * @param \Closure $during Returns the pay() result, or throws.
             */
            public function __construct(
                /** @var \Closure Returns the pay() result, or throws. */
                private \Closure $during
            ) {
                parent::__construct();
            }

            /**
             * Run the stored callback and return its result.
             *
             * @param int $sats
             * @param string $destination
             * @param string $payoutkey
             * @return array
             */
            public function pay(int $sats, string $destination, string $payoutkey): array {
                return ($this->during)() + ['tx_id' => '', 'dest_type' => '', 'error' => '', 'transient' => false];
            }
        };
    }

    /**
     * Answers to a /pay call that a webhook overtakes.
     *
     * @return array[]
     */
    public static function overtaken_answers(): array {
        return [
            'accepted' => [['status' => payment_client::STATUS_PROCESSING, 'tx_id' => 'tx-1']],
            'retryable failure' => [['status' => payment_client::STATUS_FAILED, 'retryable' => true, 'error' => 'no route']],
            'final failure' => [['status' => payment_client::STATUS_FAILED, 'retryable' => false, 'error' => 'bad address']],
            'transient failure' => [['status' => payment_client::STATUS_FAILED, 'transient' => true, 'error' => 'HTTP 0: ']],
            'exception' => [null],
        ];
    }

    /**
     * A webhook that arrives while /pay is in flight decides the payout's final status.
     *
     * @param array|null $answer What pay() returns, or null to throw.
     * @dataProvider overtaken_answers (for PHPUnit 9, Moodle 4.5; PHPUnit 10+ reads the attribute)
     */
    #[DataProvider('overtaken_answers')]
    public function test_a_webhook_during_the_call_wins_over_its_answer(?array $answer): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 1, 'local_btcrewards');

        foreach (['settled' => payout_status::PAID, 'failed' => payout_status::FAILED] as $event => $expected) {
            $id = $this->pending_payout();
            $DB->set_field('local_btcrewards_payout_queue', 'txid', 'tx-1', ['id' => $id]);

            $this->drain($this->client_during_pay(function () use ($answer, $event) {
                payout_event::apply('tx-1', $event, 'preimage-1');
                return $answer ?? throw new \RuntimeException('client bug');
            }));
            if ($answer === null) {
                $this->assertDebuggingCalled();
            }

            $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
            $this->assertSame($expected, $row->status);
            $this->assertSame('preimage-1', $row->preimage);
            $this->assertNull($row->last_error);
            $DB->delete_records('local_btcrewards_payout_queue', ['id' => $id]);
        }
    }

    public function test_a_settled_answer_is_kept_when_a_failed_webhook_arrives_during_the_call(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 5, 'local_btcrewards');
        $id = $this->pending_payout();
        $DB->set_field('local_btcrewards_payout_queue', 'txid', 'tx-1', ['id' => $id]);

        $this->drain($this->client_during_pay(function () {
            payout_event::apply('tx-1', 'failed');
            return ['status' => payment_client::STATUS_SETTLED, 'tx_id' => 'tx-1'];
        }));

        $this->assertSame(payout_status::PAID, $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $id]));
    }

    public function test_a_payout_settled_while_an_earlier_one_was_sent_is_not_submitted(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('max_attempts', 5, 'local_btcrewards');
        $ids = [$this->pending_payout(), $this->pending_payout()];
        $DB->set_field('local_btcrewards_payout_queue', 'txid', 'tx-a', ['id' => $ids[0]]);
        $DB->set_field('local_btcrewards_payout_queue', 'txid', 'tx-b', ['id' => $ids[1]]);
        $calls = 0;

        $this->drain($this->client_during_pay(function () use (&$calls) {
            $calls++;
            payout_event::apply('tx-a', 'settled');
            payout_event::apply('tx-b', 'settled');
            return ['status' => payment_client::STATUS_PROCESSING];
        }));

        $this->assertSame(1, $calls);
        $this->assertSame(2, $DB->count_records('local_btcrewards_payout_queue', ['status' => payout_status::PAID]));
    }
}
