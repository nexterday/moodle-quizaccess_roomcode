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
 * Backup of the room code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Writes settings, rooms and exceptions, and with user data also who came in.
 *
 * Secrets of rooms and paper codes never go into a file: whoever has it could work out codes of a running exam. Wrong tries
 * are left out because they matter for minutes only.
 */
class backup_quizaccess_roomcode_subplugin extends backup_mod_quiz_access_subplugin {
    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $people = $this->get_setting_value('userinfo');
        $quiz = [backup::VAR_ACTIVITYID];

        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $subplugin->add_child($wrapper);

        $settings = new backup_nested_element('roomcode_settings', null, array_keys(\quizaccess_roomcode\local\settings::DEFAULTS));
        $settings->set_source_table('quizaccess_roomcode', ['quizid' => backup::VAR_ACTIVITYID]);
        $wrapper->add_child($settings);

        $room = new backup_nested_element('roomcode_room', ['id'], ['name', 'groupid', 'externalid']);
        $room->set_source_sql('SELECT * FROM {quizaccess_roomcode_room} WHERE quizid = ? ORDER BY id', $quiz);
        $room->annotate_ids('group', 'groupid');
        $wrapper->add_child($room);

        $exempt = new backup_nested_element('roomcode_exempt', ['id'], ['userid', 'groupid', 'reason', 'createdby', 'timecreated']);
        $exempt->set_source_sql(
            'SELECT * FROM {quizaccess_roomcode_exempt} WHERE quizid = ?' . ($people ? '' : ' AND userid = 0'),
            $quiz
        );
        $exempt->annotate_ids('group', 'groupid');
        $wrapper->add_child($exempt);

        $fields = ['userid', 'roomid', 'way', 'attemptid', 'timecreated', 'timeused', 'createdby', 'reason'];
        $entry = new backup_nested_element('roomcode_entry', ['id'], $fields);
        $seat = new backup_nested_element('roomcode_seat', ['id'], ['userid', 'roomid']);
        $checked = new backup_nested_element('roomcode_checked', ['id'], ['userid', 'checkedby', 'timechecked']);
        $wrapper->add_child($entry);
        $wrapper->add_child($seat);
        $wrapper->add_child($checked);
        if ($people) {
            $entry->set_source_table('quizaccess_roomcode_entry', ['quizid' => backup::VAR_ACTIVITYID], 'id');
            $seat->set_source_table('quizaccess_roomcode_seat', ['quizid' => backup::VAR_ACTIVITYID], 'id');
            $checked->set_source_table('quizaccess_roomcode_checked', ['quizid' => backup::VAR_ACTIVITYID], 'id');
            foreach ([$entry, $seat, $checked, $exempt] as $element) {
                $element->annotate_ids('user', 'userid');
            }
            $entry->annotate_ids('user', 'createdby');
            $exempt->annotate_ids('user', 'createdby');
            $checked->annotate_ids('user', 'checkedby');
        }
        return $subplugin;
    }
}
