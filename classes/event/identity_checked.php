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
 * Event: staff have checked the identity of somebody.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\event;

/**
 * The tick beside a name was set or taken away.
 */
class identity_checked extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_identity_checked', 'quizaccess_roomcode');
    }

    #[\Override]
    public function get_description() {
        $what = $this->other['checked'] ? 'checked the identity' : 'took back the identity check';
        return "The user with id '$this->userid' $what of the user with id '$this->relateduserid' for the quiz with course " .
            "module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/roomcode/staff.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * The tick needs no mapping.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['checked' => \core\event\base::NOT_MAPPED];
    }
}
