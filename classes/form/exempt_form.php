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
 * Form for people and groups who need no code.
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
 * People, groups and the reason.
 */
class exempt_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        ['people' => $people, 'groups' => $groups] = $this->_customdata;
        $mform->addElement('autocomplete', 'userids', get_string('people', 'quizaccess_roomcode'), $people, ['multiple' => true]);
        $mform->setType('userids', PARAM_INT);
        if ($groups) {
            $mform->addElement('autocomplete', 'groupids', get_string('groups'), $groups, ['multiple' => true]);
            $mform->setType('groupids', PARAM_INT);
        }
        $mform->addElement('text', 'reason', get_string('reason', 'quizaccess_roomcode'), ['size' => 40, 'maxlength' => 200]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', null, 'required', null, 'client');
        $mform->addElement('static', 'reasonhint', '', get_string('reasonhint', 'quizaccess_roomcode'));
        $this->add_action_buttons(false, get_string('saveexempt', 'quizaccess_roomcode'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!$this->chosen((object)$data, 'userids', 'people') && !$this->chosen((object)$data, 'groupids', 'groups')) {
            $errors['userids'] = get_string('choosesomebody', 'quizaccess_roomcode');
        }
        if (trim($data['reason']) === '') {
            $errors['reason'] = get_string('reasonneeded', 'quizaccess_roomcode');
        }
        return $errors;
    }

    /**
     * What was chosen, without anything that was not offered.
     *
     * @param \stdClass $data
     * @param string $field
     * @param string $offered
     * @return int[]
     */
    public function chosen(\stdClass $data, string $field, string $offered): array {
        $ids = array_map('intval', is_array($data->$field ?? null) ? $data->$field : []);
        return array_values(array_intersect($ids, array_keys($this->_customdata[$offered])));
    }
}
