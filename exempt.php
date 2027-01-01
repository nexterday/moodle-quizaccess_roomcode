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
 * People and groups who need no code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core\output\notification;
use quizaccess_roomcode\form\exempt_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\exemptions;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\people;

$cmid = required_param('id', PARAM_INT);
$remove = optional_param('remove', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'manage');
$access->require_all_groups();
$url = page::prepare('exempt', $access);

if ($remove && data_submitted()) {
    require_sesskey();
    exemptions::remove($access, $remove);
    redirect($url, get_string('changessaved'), null, notification::NOTIFY_SUCCESS);
}
$people = people::labels(people::expected($access, people::name_fields()), $access);
$groups = array_map(fn($group) => format_string($group->name), groups_get_all_groups($course->id, 0, $cm->groupingid));
$form = new exempt_form($url, ['people' => $people, 'groups' => $groups]);
if ($data = $form->get_data()) {
    foreach ($form->chosen($data, 'userids', 'people') as $userid) {
        exemptions::add($access, $userid, 0, trim($data->reason));
    }
    foreach ($form->chosen($data, 'groupids', 'groups') as $groupid) {
        exemptions::add($access, 0, $groupid, trim($data->reason));
    }
    redirect($url, get_string('changessaved'), null, notification::NOTIFY_SUCCESS);
}

$rows = [];
foreach (exemptions::all($access->settings->quizid) as $row) {
    // Names of groups are escaped already, names of people are not.
    $person = s($people[$row->userid] ?? get_string('personleft', 'quizaccess_roomcode'));
    $group = get_string('thegroup', 'quizaccess_roomcode', $groups[$row->groupid] ?? '?');
    $rows[] = ['id' => $row->id, 'who' => $row->userid ? $person : $group, 'reason' => $row->reason];
}
echo page::header('exempt', $access);
echo $OUTPUT->render_from_template('quizaccess_roomcode/exempt', [
    'rows' => $rows,
    'hasrows' => (bool)$rows,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
]);
$form->display();
echo $OUTPUT->footer();
