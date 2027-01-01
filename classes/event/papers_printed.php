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
 * Event: paper codes were made.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\event;

/**
 * Somebody made codes to print. The codes themselves are never logged.
 */
class papers_printed extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_roomcode_room';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_papers_printed', 'quizaccess_roomcode');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' made {$this->other['count']} paper codes for the room with id '$this->objectid' " .
            "for the quiz with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/roomcode/papers.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Rooms get new ids when a backup is restored.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_roomcode_room', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * The number needs no mapping.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['count' => \core\event\base::NOT_MAPPED];
    }
}
