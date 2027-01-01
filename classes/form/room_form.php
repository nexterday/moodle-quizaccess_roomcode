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
 * Form for a room.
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
 * Name and group.
 */
class room_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $edit = $this->_customdata['room'] !== null;
        $mform->addElement('hidden', 'edit', $edit ? $this->_customdata['room']->id : 0);
        $mform->setType('edit', PARAM_INT);
        $title = $edit ? 'changeroom' : 'addroom';
        $mform->addElement('header', 'roomhead', get_string($title, 'quizaccess_roomcode'));
        $mform->addElement('text', 'name', get_string('roomname', 'quizaccess_roomcode'), ['size' => 30, 'maxlength' => 100]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addElement(
            'select',
            'groupid',
            get_string('roomfor', 'quizaccess_roomcode'),
            [0 => get_string('roomforall', 'quizaccess_roomcode')] + $this->_customdata['groups']
        );
        $mform->setType('groupid', PARAM_INT);
        $mform->addHelpButton('groupid', 'roomfor', 'quizaccess_roomcode');
        if ($edit) {
            $mform->setDefaults((array)$this->_customdata['room']);
        }
        $this->add_action_buttons($edit, $edit ? get_string('savechanges') : get_string('savenewroom', 'quizaccess_roomcode'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $name = trim($data['name']);
        $others = array_filter($this->_customdata['rooms'], fn($room) => (int)$room->id !== (int)$data['edit']);
        if ($name === '' && ($others || !$data['edit'])) {
            $errors['name'] = get_string('required');
        } else if (in_array($name, array_column($others, 'name'), true)) {
            $errors['name'] = get_string('roomexists', 'quizaccess_roomcode');
        }
        if ($data['groupid'] && in_array((int)$data['groupid'], array_map('intval', array_column($others, 'groupid')), true)) {
            $errors['groupid'] = get_string('grouphasroom', 'quizaccess_roomcode');
        }
        return $errors;
    }
}
