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
 * The rooms of a quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core\output\notification;
use quizaccess_roomcode\form\room_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\seats;

$cmid = required_param('id', PARAM_INT);
$edit = optional_param('edit', 0, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'manage');
$access->require_all_groups();
$url = page::prepare('rooms', $access);

$groups = array_map(fn($group) => format_string($group->name), groups_get_all_groups($course->id, 0, $cm->groupingid));
$room = $edit ? $access->room($edit) : null;
$form = new room_form($url, ['room' => $room, 'rooms' => $access->rooms, 'groups' => $groups]);

if ($form->is_cancelled()) {
    redirect($url);
}
if ($data = $form->get_data()) {
    $groupid = isset($groups[$data->groupid]) ? (int)$data->groupid : 0;
    if ($room) {
        rooms::change($room, trim($data->name), $groupid);
    } else {
        rooms::add($access->rooms, trim($data->name), $groupid);
    }
    redirect($url, get_string('changessaved'), null, notification::NOTIFY_SUCCESS);
}
if ($action !== '' && data_submitted()) {
    require_sesskey();
    if ($action === 'delete') {
        $why = rooms::delete($access->room($delete));
        redirect($url, $why ?? get_string('roomdeleted', 'quizaccess_roomcode'), null, $why === null
            ? notification::NOTIFY_SUCCESS : notification::NOTIFY_ERROR);
    }
    if ($action === 'groups') {
        $count = rooms::from_groups($access->rooms, $groups);
        redirect($url, get_string('roomsadded', 'quizaccess_roomcode', $count), null, notification::NOTIFY_SUCCESS);
    }
    if ($action === 'takeover') {
        [$a['rooms'], $a['people']] = seats::update($access);
        redirect($url, get_string('takenover', 'quizaccess_roomcode', $a), null, notification::NOTIFY_SUCCESS);
    }
}

$rows = [];
foreach ($access->rooms as $item) {
    $rows[] = [
        'name' => (string)$item->name === '' ? get_string('onlyroom', 'quizaccess_roomcode') : format_string($item->name),
        'group' => $item->groupid ? ($groups[$item->groupid] ?? get_string('groupgone', 'quizaccess_roomcode'))
            : get_string('roomforall', 'quizaccess_roomcode'),
        'id' => $item->id,
        'edit' => page::url('rooms', $cmid, ['edit' => $item->id])->out(false),
        'candelete' => count($access->rooms) > 1,
    ];
}
echo page::header('rooms', $access);
echo $OUTPUT->render_from_template('quizaccess_roomcode/rooms', [
    'rooms' => $rows,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'hasgroups' => (bool)array_diff_key($groups, array_flip(array_column($access->rooms, 'groupid'))),
    'hassystem' => seats::available(),
    'show' => !$edit,
]);
$form->display();
echo $OUTPUT->footer();
