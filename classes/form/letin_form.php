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
 * Form with which staff let somebody in.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Person, room and reason.
 */
class letin_form extends \moodleform {
    /** @var string[] Usual reasons, by the end of the key of their text. */
    public const REASONS = ['nocamera', 'late', 'otherroom', 'other'];

    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        ['people' => $people, 'rooms' => $rooms, 'room' => $room] = $this->_customdata;
        $mform->addElement('autocomplete', 'userid', get_string('student', 'quizaccess_roomcode'), ['' => ''] + $people, [
            'noselectionstring' => get_string('choosestudent', 'quizaccess_roomcode'),
        ]);
        $mform->addRule('userid', null, 'required', null, 'client');
        $mform->setType('userid', PARAM_INT);
        if (count($rooms) > 1) {
            $mform->addElement('select', 'roomid', get_string('room', 'quizaccess_roomcode'), $rooms);
            $mform->setDefault('roomid', $room);
        } else {
            $mform->addElement('hidden', 'roomid', array_key_first($rooms));
        }
        $mform->setType('roomid', PARAM_INT);
        $reasons = [];
        foreach (self::REASONS as $reason) {
            $reasons[$reason] = get_string("reason_$reason", 'quizaccess_roomcode');
        }
        $mform->addElement('select', 'reason', get_string('reason', 'quizaccess_roomcode'), $reasons);
        $mform->setDefault('reason', self::REASONS[0]);
        $mform->addElement('text', 'note', get_string('reasonnote', 'quizaccess_roomcode'), ['size' => 40, 'maxlength' => 200]);
        $mform->setType('note', PARAM_TEXT);
        $this->add_action_buttons(true, get_string('letin', 'quizaccess_roomcode'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset($this->_customdata['people'][(int)($data['userid'] ?? 0)])) {
            $errors['userid'] = get_string('choosestudent', 'quizaccess_roomcode');
        }
        if (!in_array($data['reason'] ?? '', self::REASONS, true)) {
            $errors['reason'] = get_string('required');
        }
        if (($data['reason'] ?? '') === 'other' && trim($data['note'] ?? '', "=+-@ \t\r\n") === '') {
            $errors['note'] = get_string('reasonneeded', 'quizaccess_roomcode');
        }
        return $errors;
    }

    /**
     * The reason as one text, as it is stored.
     *
     * @param \stdClass $data
     * @return string
     */
    public static function reason(\stdClass $data): string {
        // The reason appears in downloaded lists, where a program for tables would run a text that begins like a formula.
        $note = trim(ltrim($data->note ?? '', "=+-@ \t\r\n"));
        $name = get_string("reason_$data->reason", 'quizaccess_roomcode');
        return $data->reason === 'other' ? $note : ($note === '' ? $name : "$name: $note");
    }
}
