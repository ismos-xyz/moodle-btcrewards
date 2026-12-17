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
 * Native points source backed by local_btcrewards_points.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards\points_source;

/**
 * Native built-in implementation of the points source interface.
 */
class native implements base {
    /**
     * Return the total lifetime points for a user.
     *
     * @param int $userid
     * @return int
     */
    public function get_points(int $userid): int {
        global $DB;
        $sql = "SELECT COALESCE(SUM(points), 0) FROM {local_btcrewards_points} WHERE userid = :userid";
        return (int) $DB->get_field_sql($sql, ['userid' => $userid]);
    }

    /**
     * Return the total unclaimed points for a user (not yet linked to any payout).
     *
     * @param int $userid
     * @return int
     */
    public function get_unclaimed_points(int $userid): int {
        global $DB;
        $sql = "SELECT COALESCE(SUM(p.points), 0)
                  FROM {local_btcrewards_points} p
             LEFT JOIN {local_btcrewards_payout_items} pi ON pi.pointsid = p.id
                 WHERE p.userid = :userid AND pi.id IS NULL";
        return (int) $DB->get_field_sql($sql, ['userid' => $userid]);
    }

    /**
     * Return a user's unclaimed point rows, read in one query so a claim can
     * value exactly the rows it links.
     *
     * @param int $userid
     * @return int[] Points of each row, keyed by row id.
     */
    public function get_unclaimed_rows(int $userid): array {
        global $DB;
        $sql = "SELECT p.id, p.points
                  FROM {local_btcrewards_points} p
             LEFT JOIN {local_btcrewards_payout_items} pi ON pi.pointsid = p.id
                 WHERE p.userid = :userid AND pi.id IS NULL";
        return array_map('intval', $DB->get_records_sql_menu($sql, ['userid' => $userid]));
    }

    /**
     * {@inheritdoc}
     */
    public function is_available(): bool {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function get_name(): string {
        return 'Native (built-in)';
    }
}
