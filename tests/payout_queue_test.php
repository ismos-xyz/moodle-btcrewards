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
 * Tests for compare-and-set status changes and the admin actions built on them.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_btcrewards\payout_queue
 * @covers     \local_btcrewards\payout_engine
 */
#[CoversClass(payout_queue::class)]
#[CoversClass(payout_engine::class)]
final class payout_queue_test extends \advanced_testcase {
    /**
     * Insert a payout with one linked point and return its id.
     *
     * @param string $status
     * @return int
     */
    private function payout(string $status): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $id = (int) $DB->insert_record('local_btcrewards_payout_queue', (object) [
            'userid' => $user->id, 'usd_cents' => 100, 'btc_usd_rate' => 6000000, 'sats' => 1667,
            'destination' => 'student@pay.ismos.xyz', 'dest_type' => 'ln_address', 'status' => $status,
            'txid' => 'tx-' . $status, 'attempts' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('local_btcrewards_payout_items', (object) ['payoutid' => $id, 'pointsid' => $id * 100]);
        return $id;
    }

    /** @var array The service's answer for a payout whose payment can no longer arrive. */
    private const RELEASABLE = ['releasable' => true, 'reason' => 'not paid', 'releasable_at' => null, 'check_by_hand' => false];

    /**
     * A client whose release_check() gives $answer, or throws if $answer is null, and records each payout asked about.
     *
     * @param array|null $answer
     * @return payment_client
     */
    private function service(?array $answer): payment_client {
        return new class ($answer) extends payment_client {
            /** @var int[] */
            public array $asked = [];

            /**
             * Store the answer release_check() gives.
             *
             * @param array|null $answer
             */
            public function __construct(
                /** @var array|null */
                private ?array $answer
            ) {
                parent::__construct();
            }

            /**
             * Record the call and return the stored answer, or throw when there is none.
             *
             * @param int $payoutid
             * @return array
             */
            public function release_check(int $payoutid): array {
                $this->asked[] = $payoutid;
                return $this->answer ?? throw new \moodle_exception('requeue_check_unavailable', 'local_btcrewards');
            }
        };
    }

    /**
     * Try to release a failed payout and return the error code, or '' if it was released.
     *
     * @param int $id
     * @param array|null $answer The service's answer.
     * @param bool $byhand
     * @return string
     */
    private function release(int $id, ?array $answer, bool $byhand = false): string {
        try {
            (new payout_engine())->requeue_failed($id, $byhand, $this->service($answer));
            return '';
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
    }

    /**
     * Status of a payout queue row.
     *
     * @param int $id
     * @return string
     */
    private function status_of(int $id): string {
        global $DB;
        return $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $id]);
    }

    /**
     * Number of points rows linked to a payout.
     *
     * @param int $id
     * @return int
     */
    private function items(int $id): int {
        global $DB;
        return $DB->count_records('local_btcrewards_payout_items', ['payoutid' => $id]);
    }

    /**
     * Run $fn with PHP's error_log redirected to a file and return what was logged.
     *
     * @param callable $fn
     * @return string
     */
    private function capture_error_log(callable $fn): string {
        $file = make_request_directory() . '/error.log';
        $previous = ini_set('error_log', $file);
        try {
            $fn();
        } finally {
            ini_set('error_log', $previous);
        }
        return is_readable($file) ? file_get_contents($file) : '';
    }

    public function test_transition_applies_from_the_expected_status(): void {
        global $DB;
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);

        $this->assertTrue(payout_queue::transition(
            $id,
            payout_status::FAILED,
            payout_status::PAID,
            ['preimage' => 'p1', 'last_error' => 'note']
        ));

        $row = $DB->get_record('local_btcrewards_payout_queue', ['id' => $id]);
        $this->assertSame(payout_status::PAID, $row->status);
        $this->assertSame('p1', $row->preimage);
        $this->assertSame('note', $row->last_error);
    }

    public function test_transition_from_a_stale_status_changes_nothing(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::PAID);  // A webhook got here first.

        $this->assertFalse(payout_queue::transition($id, payout_status::FAILED, payout_status::REQUEUED));
        $this->assertSame(payout_status::PAID, $this->status_of($id));
    }

    public function test_transition_is_false_when_another_request_already_made_it(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);

        $this->assertTrue(payout_queue::transition($id, payout_status::FAILED, payout_status::REQUEUED));
        $this->assertFalse(payout_queue::transition($id, payout_status::FAILED, payout_status::REQUEUED));
    }

    public function test_release_returns_the_points_of_a_failed_payout(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);

        (new payout_engine())->requeue_failed($id, false, $this->service(self::RELEASABLE));

        $this->assertSame(payout_status::REQUEUED, $this->status_of($id));
        $this->assertSame(0, $this->items($id));
    }

    public function test_release_of_a_payout_that_is_no_longer_failed_keeps_its_points(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::PAID);

        try {
            (new payout_engine())->requeue_failed($id, false, $client = $this->service(self::RELEASABLE));
            $this->fail('A paid payout must not be released.');
        } catch (\moodle_exception $e) {
            $this->assertSame('requeue_not_failed', $e->errorcode);
        }
        $this->assertSame(payout_status::PAID, $this->status_of($id));
        $this->assertSame(1, $this->items($id));
        $this->assertSame([], $client->asked);
    }

    public function test_release_waits_while_the_payment_can_still_go_through(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);
        $wait = ['releasable' => false, 'reason' => 'it can still settle', 'releasable_at' => time() + 3600] + self::RELEASABLE;

        $this->assertSame('requeue_wait', $this->release($id, $wait));
        $this->assertSame('requeue_wait', $this->release($id, $wait, true));
        $this->assertSame(payout_status::FAILED, $this->status_of($id));
        $this->assertSame(1, $this->items($id));
    }

    public function test_release_is_refused_when_the_service_says_no_or_cannot_answer(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);
        $paid = ['releasable' => false, 'reason' => 'the wallet has this payment as settled'] + self::RELEASABLE;

        $this->assertSame('requeue_refused', $this->release($id, $paid));
        $this->assertSame('requeue_refused', $this->release($id, $paid, true));
        $this->assertSame('requeue_check_unavailable', $this->release($id, null, true));
        $this->assertSame(payout_status::FAILED, $this->status_of($id));
        $this->assertSame(1, $this->items($id));
    }

    public function test_release_by_hand_only_when_the_service_cannot_tell_and_is_noted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $id = $this->payout(payout_status::FAILED);
        $DB->set_field('local_btcrewards_payout_queue', 'last_error', 'no route', ['id' => $id]);
        $unknown = ['releasable' => false, 'reason' => 'its invoice is not on record', 'check_by_hand' => true] + self::RELEASABLE;

        $this->assertSame('requeue_refused', $this->release($id, $unknown));
        $this->assertSame('', $this->release($id, $unknown, true));

        $this->assertSame(payout_status::REQUEUED, $this->status_of($id));
        $this->assertSame(0, $this->items($id));
        $note = $DB->get_field('local_btcrewards_payout_queue', 'last_error', ['id' => $id]);
        $this->assertStringStartsWith("no route\nPoints released by hand by user " . get_admin()->id, $note);
        $this->assertStringEndsWith('its invoice is not on record', $note);
    }

    public function test_reject_returns_the_points_and_approve_releases_to_the_queue(): void {
        $this->resetAfterTest();
        $rejected = $this->payout(payout_status::PENDING_APPROVAL);
        $approved = $this->payout(payout_status::PENDING_APPROVAL);

        (new payout_engine())->reject_pending($rejected);
        (new payout_engine())->approve_pending($approved);

        $this->assertSame(payout_status::REQUEUED, $this->status_of($rejected));
        $this->assertSame(0, $this->items($rejected));
        $this->assertSame(payout_status::PENDING, $this->status_of($approved));
        $this->assertSame(1, $this->items($approved));
    }

    public function test_settled_webhook_after_a_release_flags_instead_of_paying_again(): void {
        $this->resetAfterTest();
        $id = $this->payout(payout_status::FAILED);
        (new payout_engine())->requeue_failed($id, false, $this->service(self::RELEASABLE));

        $log = $this->capture_error_log(function () use (&$code, &$body) {
            [$code, $body] = payout_event::apply('tx-failed', 'settled');
        });

        $this->assertStringContainsString('double payment', $log);
        $this->assertSame(200, $code);
        $this->assertSame('settled after requeue', $body['warning']);
        $this->assertSame(payout_status::REQUEUED, $this->status_of($id));
    }
}
