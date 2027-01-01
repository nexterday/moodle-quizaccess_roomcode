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
 * Event: a student came in.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\event;

/**
 * A student has shown a right code or was let in, and may start now.
 */
class student_entered extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'quizaccess_roomcode_entry';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_student_entered', 'quizaccess_roomcode');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->relateduserid' came into the room with id '{$this->other['roomid']}' for the quiz with " .
            "course module id '$this->contextinstanceid' (way: {$this->other['way']}, by the user with id '$this->userid').";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/quiz/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Entries are not part of a backup without people, and get new ids in one with people.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_roomcode_entry', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * The room is not mapped either.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['roomid' => \core\event\base::NOT_MAPPED, 'way' => \core\event\base::NOT_MAPPED];
    }
}
