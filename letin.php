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
use quizaccess_roomcode\local\people;

$cmid = required_param('id', PARAM_INT);
$userid = optional_param('user', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'exempt');

$url = new moodle_url('/mod/quiz/accessrule/roomcode/letin.php', ['id' => $cmid]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('letsomebodyin', 'quizaccess_roomcode'));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    $PAGE->set_show_navigation_footer(false);
}

$rooms = array_map(fn($room) => format_string((string)$room->name), $access->visible_rooms());
if (!$rooms) {
    throw new moodle_exception('nogroup', 'quizaccess_roomcode', $access->quizobj->view_url());
}
$users = people::expected($access, people::name_fields());
$people = people::labels($users, $access);
$form = new letin_form($url, ['people' => $people, 'rooms' => $rooms, 'room' => $users[$userid]->roomid ?? 0]);
if (isset($people[$userid])) {
    $form->set_data(['userid' => $userid]);
}

if ($form->is_cancelled()) {
    redirect($access->quizobj->view_url());
}
if ($data = $form->get_data()) {
    $room = $access->room((int)$data->roomid);
    $gate = new gate(mod_quiz\quiz_settings::create_for_cmid($cmid, (int)$data->userid)->get_quiz(), (int)$data->userid);
    $gate->let_in((int)$room->id, (int)$USER->id, letin_form::reason($data), time());
    $name = fullname($users[$data->userid]);
    redirect($url, get_string('isin', 'quizaccess_roomcode', s($name)), null, core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('letsomebodyin', 'quizaccess_roomcode'));
echo html_writer::tag('p', get_string('letin_how', 'quizaccess_roomcode', gate::FREE_BYHAND / MINSECS));
if ($people) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('nostudents', 'quizaccess_roomcode'), 'info', false);
}
echo $OUTPUT->footer();
