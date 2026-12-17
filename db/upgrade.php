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
 * Upgrade steps for local_btcrewards.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin from an older version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_btcrewards_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026052500) {
        $table = new xmldb_table('btcrewards_payout_queue');
        $field = new xmldb_field('last_error', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026052500, 'local', 'btcrewards');
    }

    if ($oldversion < 2026061901) {
        global $CFG;
        require_once($CFG->dirroot . '/local/btcrewards/lib.php');
        local_btcrewards_ensure_profile_field();
        upgrade_plugin_savepoint(true, 2026061901, 'local', 'btcrewards');
    }

    if ($oldversion < 2026121701) {
        // The Moodle plugins directory requires every table to start with the plugin's full name.
        // A table an old install never got (see ENG-842) is left for the step that creates it.
        $tables = ['points', 'payout_items', 'payout_queue', 'course_config', 'quiz_config', 'badge_config'];
        foreach ($tables as $name) {
            $old = new xmldb_table('btcrewards_' . $name);
            if ($dbman->table_exists($old) && !$dbman->table_exists('local_btcrewards_' . $name)) {
                $dbman->rename_table($old, 'local_btcrewards_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121701, 'local', 'btcrewards');
    }

    return true;
}
