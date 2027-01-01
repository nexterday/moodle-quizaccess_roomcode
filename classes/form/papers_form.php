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
 * Form for paper codes.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\form;

use quizaccess_roomcode\local\papers;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Room and number.
 */
class papers_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $rooms = $this->_customdata['rooms'];
        if (count($rooms) > 1) {
            $mform->addElement('select', 'roomid', get_string('room', 'quizaccess_roomcode'), $rooms);
        } else {
            $mform->addElement('hidden', 'roomid', array_key_first($rooms));
        }
        $mform->setType('roomid', PARAM_INT);
        $mform->addElement('text', 'count', get_string('howmany', 'quizaccess_roomcode'), ['size' => 5, 'inputmode' => 'numeric']);
        $mform->setType('count', PARAM_INT);
        $mform->setDefault('count', 20);
        $this->add_action_buttons(false, get_string('makepapers', 'quizaccess_roomcode'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($data['count'] < 1 || $data['count'] > papers::MOST) {
            $errors['count'] = get_string('howmany_wrong', 'quizaccess_roomcode', papers::MOST);
        }
        return $errors;
    }
}
