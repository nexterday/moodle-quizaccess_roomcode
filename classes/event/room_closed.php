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
 * Event: a door was closed.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\event;

/**
 * A member of staff closed the door of a room. A door that closes by itself after its time makes no event.
 */
class room_closed extends room_opened {
    #[\Override]
    public static function get_name() {
        return get_string('event_room_closed', 'quizaccess_roomcode');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' closed the door of the room with id '$this->objectid' for the quiz with course " .
            "module id '$this->contextinstanceid'.";
    }
}
