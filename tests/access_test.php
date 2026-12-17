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

use PHPUnit\Framework\Attributes\CoversFunction;

#[CoversFunction('local_btcrewards_render_navbar_output')]
/**
 * Tests for who sees the rewards: the local/btcrewards:view capability and the navbar link it gates.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_btcrewards_render_navbar_output
 */
final class access_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/btcrewards/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * The navbar HTML for the current user.
     *
     * @return string
     */
    private function navbar(): string {
        global $PAGE;
        return local_btcrewards_render_navbar_output($PAGE->get_renderer('core'));
    }

    public function test_student_without_the_capability_sees_nothing(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertFalse(has_capability('local/btcrewards:view', \context_system::instance()));
        $this->assertSame('', $this->navbar());
    }

    public function test_guest_and_logged_out_see_nothing(): void {
        $this->resetAfterTest();
        $this->setGuestUser();
        $this->assertSame('', $this->navbar());

        $this->setUser(null);
        $this->assertSame('', $this->navbar());
    }

    public function test_site_admin_sees_the_link(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertStringContainsString('/local/btcrewards/my.php', $this->navbar());
    }

    public function test_user_with_a_role_that_allows_it_sees_the_link(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $roleid = $generator->create_role(['shortname' => 'btcrewards']);
        $system = \context_system::instance();
        assign_capability('local/btcrewards:view', CAP_ALLOW, $roleid, $system->id);
        role_assign($roleid, $user->id, $system->id);
        $this->setUser($user);

        $this->assertStringContainsString('/local/btcrewards/my.php', $this->navbar());
    }

    public function test_allowed_for_everyone_except_a_prohibited_user(): void {
        global $CFG;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $system = \context_system::instance();
        assign_capability('local/btcrewards:view', CAP_ALLOW, $CFG->defaultuserroleid, $system->id);
        $roleid = $generator->create_role(['shortname' => 'nobtcrewards']);
        assign_capability('local/btcrewards:view', CAP_PROHIBIT, $roleid, $system->id);
        $everyone = $generator->create_user();
        $blocked = $generator->create_user();
        role_assign($roleid, $blocked->id, $system->id);

        $this->setUser($everyone);
        $this->assertStringContainsString('/local/btcrewards/my.php', $this->navbar());

        $this->setUser($blocked);
        $this->assertSame('', $this->navbar());
    }
}
