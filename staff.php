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
 * Who is in and who is missing, made for the phone.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\identity;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\roster;

$cmid = required_param('id', PARAM_INT);
$roomid = optional_param('room', 0, PARAM_INT);
$doorid = optional_param('doorroom', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'viewreport');

$url = page::prepare('staff', $access, array_filter(['room' => $roomid]));
$rooms = $access->visible_rooms();
if (!$rooms) {
    throw new moodle_exception('nogroup', 'quizaccess_roomcode', $access->quizobj->view_url());
}
if ($roomid) {
    $access->room($roomid);
}
if ($doorid && data_submitted()) {
    require_sesskey();
    $access->set_door($access->room($doorid), required_param('door', PARAM_BOOL));
    redirect($url);
}

$check = optional_param('check', 0, PARAM_INT);
if ($check && data_submitted()) {
    require_sesskey();
    identity::set($access, $check, required_param('checked', PARAM_BOOL));
    redirect($url);
}

$state = roster::state($access, $roomid, time());
$choices = [];
foreach (count($rooms) > 1 ? [0 => null] + $rooms : [] as $id => $room) {
    $choices[] = [
        'name' => $room ? format_string((string)$room->name) : get_string('allrooms', 'quizaccess_roomcode'),
        'url' => page::url('staff', $cmid, array_filter(['room' => $id]))->out(false),
        'current' => $id === $roomid,
    ];
}
$PAGE->requires->js_call_amd('quizaccess_roomcode/staff', 'init');

echo page::header('staff', $access);
echo $OUTPUT->render_from_template('quizaccess_roomcode/staff', [
    'cmid' => $cmid,
    'roomid' => $roomid,
    'key' => md5(json_encode($state)),
    'identity' => $state['identity'],
    'choices' => $choices,
    'haschoices' => (bool)$choices,
    'roster' => $OUTPUT->render_from_template('quizaccess_roomcode/roster', $state + ['sesskey' => sesskey()]),
]);
echo $OUTPUT->footer();
