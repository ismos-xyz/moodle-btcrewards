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
 * Core event observers for local_btcrewards.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards;

/**
 * Awards reward points when a course is completed, a grade passes or a badge is awarded.
 */
class observer {
    /**
     * Award the course's completion points to the user who completed it.
     *
     * @param \core\event\course_completed $event The course completion event.
     * @return void
     */
    public static function course_completed(\core\event\course_completed $event): void {
        $userid   = (int) $event->relateduserid;
        $courseid = (int) $event->courseid;
        $points   = course_config::course_completion_points($courseid);
        if ($points <= 0) {
            return;
        }
        (new payout_engine())->award_points($userid, $courseid, $points, 'course', $courseid);
    }

    /**
     * Award the grade item's points when the user's final grade reaches its pass mark.
     *
     * @param \core\event\user_graded $event The user graded event.
     * @return void
     */
    public static function user_graded(\core\event\user_graded $event): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $userid   = (int) $event->relateduserid;
        $courseid = (int) $event->courseid;
        if (!course_config::is_course_enabled($courseid)) {
            return;
        }

        $grade = $event->get_grade();
        if (!$grade) {
            return;
        }
        $finalgrade = $grade->finalgrade;
        $gradeitem  = $grade->grade_item ?? null;
        if ($finalgrade === null || !$gradeitem) {
            return;
        }

        $passmark = isset($gradeitem->gradepass) ? (float) $gradeitem->gradepass : 0.0;
        if ($passmark <= 0 || (float) $finalgrade < $passmark) {
            return;
        }

        $gradeitemid = (int) $gradeitem->id;
        $points = quiz_config::points($gradeitemid);
        if ($points <= 0) {
            return;
        }
        (new payout_engine())->award_points($userid, $courseid, $points, 'grade_items', $gradeitemid);
    }

    /**
     * Award the badge's points when a course badge is awarded in an enabled course.
     *
     * @param \core\event\badge_awarded $event The badge awarded event.
     * @return void
     */
    public static function badge_awarded(\core\event\badge_awarded $event): void {
        $userid   = (int) $event->relateduserid;
        $courseid = (int) $event->courseid;
        $badgeid  = (int) $event->objectid;

        // Strict: no rewards for site-wide badges (courseid == SITEID).
        if ($courseid <= SITEID) {
            return;
        }
        if (!course_config::is_course_enabled($courseid)) {
            return;
        }
        $points = badge_config::points($badgeid);
        if ($points <= 0) {
            return;
        }
        (new payout_engine())->award_points($userid, $courseid, $points, 'badge', $badgeid);
    }
}
