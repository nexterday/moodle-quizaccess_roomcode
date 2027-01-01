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
 * Lets somebody in by hand, with a reason.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_roomcode\form\letin_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\people;

$cmid = required_param('id', PARAM_INT);
$userid = optional_param('user', 0, PARAM_INT);
$roomid = optional_param('room', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'exempt');

$url = page::prepare('letin', $access);
// Most people come from the list and go on there. Who may not see it stays here.
$from = has_capability('quizaccess/roomcode:viewreport', $access->context)
    ? page::url('staff', $cmid, array_filter(['room' => $roomid])) : $url;

$rooms = array_map(fn($room) => format_string((string)$room->name), $access->visible_rooms());
if (!$rooms) {
    throw new moodle_exception('nogroup', 'quizaccess_roomcode', $access->quizobj->view_url());
}
$users = people::expected($access, people::name_fields());
$people = people::labels($users, $access);
$form = new letin_form(new moodle_url($url, array_filter(['room' => $roomid])), [
    'people' => $people,
    'rooms' => $rooms,
    'room' => $roomid ?: ($users[$userid]->roomid ?? 0),
]);
if (isset($people[$userid])) {
    $form->set_data(['userid' => $userid]);
}

if ($form->is_cancelled()) {
    redirect($from);
}
if ($data = $form->get_data()) {
    $room = $access->room((int)$data->roomid);
    $gate = new gate(mod_quiz\quiz_settings::create_for_cmid($cmid, (int)$data->userid)->get_quiz(), (int)$data->userid);
    $gate->let_in((int)$room->id, (int)$USER->id, letin_form::reason($data), time());
    $name = fullname($users[$data->userid]);
    redirect($from, get_string('isin', 'quizaccess_roomcode', s($name)), null, core\output\notification::NOTIFY_SUCCESS);
}

echo page::header('letin', $access);
echo html_writer::tag('p', get_string('letin_how', 'quizaccess_roomcode', gate::FREE_BYHAND / MINSECS));
if ($people) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('nostudents', 'quizaccess_roomcode'), 'info', false);
}
echo $OUTPUT->footer();
