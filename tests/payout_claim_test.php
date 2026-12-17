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

use local_btcrewards\points_source\native;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for claiming points while other requests claim or award at the same time.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_btcrewards\payout_engine
 * @covers     \local_btcrewards\points_source\native
 */
#[CoversClass(payout_engine::class)]
#[CoversClass(native::class)]
final class payout_claim_test extends \advanced_testcase {
    /** @var string */
    private const ADDRESS = 'student@pay.ismos.xyz';

    /** @var \stdClass */
    private \stdClass $user;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();  // A refused claim rolls back its own transaction.
        set_config('usd_per_point', '0.01', 'local_btcrewards');
        set_config('min_payout_usd', '1.00', 'local_btcrewards');
        set_config('allowed_ln_domain', 'pay.ismos.xyz', 'local_btcrewards');
        $this->user = $this->getDataGenerator()->create_user();
    }

    /**
     * Award points for a new item and return the row's id.
     *
     * @param int $points
     * @param int $itemid
     * @return int
     */
    private function award(int $points, int $itemid): int {
        global $DB;
        $this->assertTrue((new payout_engine())->award_points($this->user->id, 1, $points, 'test', $itemid));
        return (int) $DB->get_field('local_btcrewards_points', 'id', ['userid' => $this->user->id, 'itemid' => $itemid]);
    }

    /**
     * Claim the user's points at a fixed rate.
     *
     * @param native|null $source
     * @return int
     */
    private function claim(?native $source = null): int {
        $client = new class extends payment_client {
            /**
             * Return a fixed BTC/USD rate.
             *
             * @return int
             */
            public function fetch_rate(): int {
                return 6000000;
            }
        };
        return (new payout_engine($source))->claim($this->user->id, self::ADDRESS, true, $client);
    }

    /**
     * A points source that runs $after once, right after the claim reads its points.
     *
     * @param \Closure $after
     * @return native
     */
    private function source_then(\Closure $after): native {
        return new class ($after) extends native {
            /**
             * Store the callback to run after the first read.
             *
             * @param \Closure|null $after
             */
            public function __construct(
                /** @var \Closure|null Runs once, after the first read. */
                private ?\Closure $after
            ) {
            }

            /**
             * Read the unclaimed rows, then run the callback once.
             *
             * @param int $userid
             * @return int[]
             */
            public function get_unclaimed_rows(int $userid): array {
                $rows = parent::get_unclaimed_rows($userid);
                [$after, $this->after] = [$this->after, null];
                if ($after) {
                    $after();
                }
                return $rows;
            }
        };
    }

    /**
     * Assert every payout is worth exactly the points linked to it, at 1 cent each.
     */
    private function assert_payouts_match_points(): void {
        global $DB;
        foreach ($DB->get_records('local_btcrewards_payout_queue') as $payout) {
            $points = $DB->get_field_sql(
                'SELECT COALESCE(SUM(p.points), 0) FROM {local_btcrewards_points} p
                   JOIN {local_btcrewards_payout_items} pi ON pi.pointsid = p.id WHERE pi.payoutid = ?',
                [$payout->id]
            );
            $this->assertEquals($points, $payout->usd_cents);
        }
    }

    public function test_claim_links_and_pays_every_unclaimed_point(): void {
        global $DB;
        $this->award(100, 1);
        $this->award(50, 2);

        $payout = $DB->get_record('local_btcrewards_payout_queue', ['id' => $this->claim()]);

        $this->assertEquals(150, $payout->usd_cents);
        $this->assertEquals(2500, $payout->sats);
        $this->assertSame(2, $DB->count_records('local_btcrewards_payout_items', ['payoutid' => $payout->id]));
        $this->assertSame(0, (new native())->get_unclaimed_points($this->user->id));
    }

    public function test_points_awarded_during_a_claim_stay_unclaimed(): void {
        global $DB;
        $this->award(100, 1);

        $id = $this->claim($this->source_then(fn() => $this->award(1, 2)));

        $this->assertEquals(100, $DB->get_field('local_btcrewards_payout_queue', 'usd_cents', ['id' => $id]));
        $this->assertSame(1, (new native())->get_unclaimed_points($this->user->id));
        $this->assert_payouts_match_points();
    }

    public function test_a_second_claim_is_refused_while_one_is_running(): void {
        global $CFG, $DB;
        // PostgreSQL locks belong to the connection, which both claims share here.
        $CFG->lock_factory = \core\lock\db_record_lock_factory::class;
        $this->award(100, 1);
        $error = '';

        $this->claim($this->source_then(function () use (&$error) {
            try {
                $this->claim();
            } catch (\moodle_exception $e) {
                $error = $e->errorcode;
            }
            $this->award(1, 2);
        }));

        $this->assertSame('claim_concurrent', $error);
        $this->assertSame(1, $DB->count_records('local_btcrewards_payout_queue'));
        $this->assert_payouts_match_points();
    }

    public function test_points_taken_without_the_lock_are_not_paid_twice(): void {
        global $DB;
        $pointsid = $this->award(100, 1);

        try {
            $this->claim($this->source_then(function () use ($DB, $pointsid) {
                $DB->insert_record('local_btcrewards_payout_items', (object) ['payoutid' => 999, 'pointsid' => $pointsid]);
                $this->award(1, 2);
            }));
            $this->fail('Points linked to another payout must not be claimed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('claim_concurrent', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records('local_btcrewards_payout_queue'));
    }

    public function test_a_refused_claim_frees_the_lock(): void {
        $this->award(99, 1);
        try {
            $this->claim();
            $this->fail('99 cents is below the minimum.');
        } catch (\moodle_exception $e) {
            $this->assertSame('claim_below_threshold', $e->errorcode);
        }

        $this->award(1, 2);
        $this->assertGreaterThan(0, $this->claim());
    }
}
