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
 * Event: somebody needs a code again.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\event;

/**
 * A person or a group was taken off the list of those who need no code.
 */
class exemption_removed extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_roomcode_exempt';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_exemption_removed', 'quizaccess_roomcode');
    }

    #[\Override]
    public function get_description() {
        $who = $this->relateduserid ? "user with id '$this->relateduserid'" : "group with id '{$this->other['groupid']}'";
        return "The user with id '$this->userid' decided that the $who needs the code of the quiz with course module id " .
            "'$this->contextinstanceid' again.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/roomcode/exempt.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Exemptions are not mapped.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_roomcode_exempt', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Groups are.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
