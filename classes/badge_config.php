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
 * Per-badge reward config (course-context badges only).
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

/**
 * Points awarded for earning a course badge.
 */
class badge_config extends item_config {
    /**
     * Name of the config table.
     *
     * @return string
     */
    protected static function table(): string {
        return 'local_btcrewards_badge_config';
    }

    /**
     * Name of the column that holds the item id.
     *
     * @return string
     */
    protected static function key_column(): string {
        return 'badgeid';
    }

    /**
     * List the course's badges (course-context only, badge.type=2) with their
     * configured points (if any). Returns rows: id, name, points (null if none).
     *
     * @param int $courseid The course id.
     * @return array
     */
    public static function list_for_course(int $courseid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT b.id, b.name, bc.points
               FROM {badge} b
          LEFT JOIN {local_btcrewards_badge_config} bc ON bc.badgeid = b.id
              WHERE b.courseid = ? AND b.type = 2
           ORDER BY b.name",
            [$courseid]
        );
    }
}
