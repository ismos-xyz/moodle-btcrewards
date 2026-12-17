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
 * Per-course config: enable flag + course-completion points.
 *
 * Quiz and badge rewards live in separate per-item tables (see quiz_config,
 * badge_config); this class only handles the course-level concerns.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

/**
 * Per-course reward settings: enable flag, course-completion points and claim mode.
 */
class course_config {
    /** Student submits claim, immediate processing. */
    public const CLAIM_MODE_SELF = 'self';
    /** Student submits claim, held until an admin approves. */
    public const CLAIM_MODE_ADMIN_APPROVAL = 'admin_approval';

    /**
     * The course's config row.
     *
     * @param int $courseid The course id.
     * @return \stdClass|false The row, or false if the course has none.
     */
    public static function get(int $courseid) {
        global $DB;
        return $DB->get_record('local_btcrewards_course_config', ['courseid' => $courseid]);
    }

    /**
     * Whether rewards are enabled for the course.
     *
     * @param int $courseid The course id.
     * @return bool
     */
    public static function is_course_enabled(int $courseid): bool {
        if ($courseid <= 0) {
            return false;
        }
        $row = self::get($courseid);
        return $row && !empty($row->enabled);
    }

    /**
     * Points for completing the course. 0 if not configured.
     *
     * @param int $courseid The course id.
     * @return int
     */
    public static function course_completion_points(int $courseid): int {
        $row = self::get($courseid);
        if (!$row || empty($row->enabled)) {
            return 0;
        }
        return $row->points_course_completed !== null ? (int) $row->points_course_completed : 0;
    }

    /**
     * Claim mode for this course. Defaults to admin_approval when no row exists.
     *
     * @param int $courseid The course id.
     * @return string
     */
    public static function claim_mode(int $courseid): string {
        $row = self::get($courseid);
        if (!$row || empty($row->claim_mode)) {
            return self::CLAIM_MODE_ADMIN_APPROVAL;
        }
        return $row->claim_mode;
    }

    /**
     * Create or update the course's config. An unknown claim mode falls back to admin approval.
     *
     * @param int $courseid The course id.
     * @param bool $enabled Whether rewards are enabled for the course.
     * @param int|null $pointscoursecompleted Points for completing the course, or null for none.
     * @param string $claimmode One of the CLAIM_MODE_* constants.
     * @return void
     */
    public static function save(
        int $courseid,
        bool $enabled,
        ?int $pointscoursecompleted,
        string $claimmode
    ): void {
        global $DB;

        if (!in_array($claimmode, [self::CLAIM_MODE_SELF, self::CLAIM_MODE_ADMIN_APPROVAL], true)) {
            $claimmode = self::CLAIM_MODE_ADMIN_APPROVAL;
        }

        $now = time();
        $existing = self::get($courseid);
        $data = (object) [
            'courseid'                 => $courseid,
            'enabled'                  => $enabled ? 1 : 0,
            'points_course_completed'  => $pointscoursecompleted,
            'claim_mode'               => $claimmode,
            'timemodified'             => $now,
        ];

        if ($existing) {
            $data->id = $existing->id;
            $DB->update_record('local_btcrewards_course_config', $data);
            return;
        }
        $DB->insert_record('local_btcrewards_course_config', $data);
    }
}
