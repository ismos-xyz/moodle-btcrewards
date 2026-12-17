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
 * Points source factory.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_btcrewards\points_source;

/**
 * Resolves the configured points source implementation.
 */
class factory {
    /**
     * Instantiate the configured points source.
     *
     * @return base
     * @throws \moodle_exception If the configured source is unknown or unavailable.
     */
    public static function get(): base {
        $map = [
            'native' => native::class,
            // Further sources (such as an XP-based one) get registered here.
        ];

        $configured = get_config('local_btcrewards', 'points_source');
        if (empty($configured) || !isset($map[$configured])) {
            $configured = 'native';
        }

        $class = $map[$configured];
        /** @var base $instance */
        $instance = new $class();

        if (!$instance->is_available()) {
            throw new \moodle_exception('error_source_unavailable', 'local_btcrewards', '', $configured);
        }

        return $instance;
    }
}
