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
 * Status changes on the payout queue.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

/**
 * Compare-and-set status transitions for local_btcrewards_payout_queue rows.
 *
 * Admin actions (release, approve, reject) and payout service webhooks can act
 * on the same row at the same moment. Writing back a whole row read earlier
 * lets one silently undo the other, e.g. a release returning the points of a
 * payout a webhook just marked PAID. A transition only applies if the row is
 * still in the status the caller read.
 */
final class payout_queue {
    /**
     * Move a payout from one status to another, if it is still in $from.
     *
     * @param int    $payoutid
     * @param string $from   Status the caller expects the row to be in.
     * @param string $to
     * @param array  $fields Other columns to set in the same update (column => value).
     * @return bool False when the row was no longer in $from: nothing changed.
     */
    public static function transition(int $payoutid, string $from, string $to, array $fields = []): bool {
        global $DB;

        $fields = ['status' => $to, 'timemodified' => time()] + $fields;
        $sets = [];
        $params = [];
        foreach ($fields as $column => $value) {
            $sets[] = "$column = :set_$column";
            $params["set_$column"] = $value;
        }
        $params['id'] = $payoutid;
        $params['from'] = $from;

        // Moodle doesn't report how many rows an UPDATE changed. Writing the row
        // without changing it locks it until the commit, so of several requests
        // making the same change only the first still reads $from.
        $transaction = $DB->start_delegated_transaction();
        $DB->execute('UPDATE {local_btcrewards_payout_queue} SET status = status WHERE id = :id', ['id' => $payoutid]);
        $applied = $DB->get_field('local_btcrewards_payout_queue', 'status', ['id' => $payoutid]) === $from;
        if ($applied) {
            $DB->execute('UPDATE {local_btcrewards_payout_queue} SET ' . implode(', ', $sets) .
                ' WHERE id = :id AND status = :from', $params);
        }
        $transaction->allow_commit();
        return $applied;
    }
}
