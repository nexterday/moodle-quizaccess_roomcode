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
 * Paper codes: make, print, make useless.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core\output\notification;
use quizaccess_roomcode\form\papers_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\papers;

$cmid = required_param('id', PARAM_INT);
$void = optional_param('void', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'manage');
$access->require_all_groups();
$url = page::prepare('papers', $access);

if ($void && data_submitted()) {
    require_sesskey();
    papers::void($access->room($void));
    redirect($url, get_string('papersvoid', 'quizaccess_roomcode'), null, notification::NOTIFY_SUCCESS);
}
$names = array_map(fn($room) => format_string((string)$room->name), $access->rooms);
$form = new papers_form($url, ['rooms' => $names]);
if ($data = $form->get_data()) {
    // The sheet is the answer to this request and exists nowhere else. So there is no redirect, and no copy in the browser.
    $room = $access->room((int)$data->roomid);
    $codes = papers::make($access, $room, (int)$data->count);
    $PAGE->set_pagelayout('embedded');
    $PAGE->set_cacheable(false);
    $PAGE->requires->js_amd_inline("document.querySelector('[data-action=\"print\"]').addEventListener('click', () => print());");
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('quizaccess_roomcode/sheet', [
        'codes' => array_map(fn($code) => ['code' => $code], $codes),
        'room' => $names[$room->id],
        'quiz' => format_string($access->quizobj->get_quiz_name()),
        'back' => $url->out(false),
    ]);
    echo $OUTPUT->footer();
    die();
}

$rows = [];
foreach (papers::counts($access->settings->quizid) as $roomid => $count) {
    $rows[] = [
        'id' => $roomid,
        'room' => ($names[$roomid] ?? '') === '' ? get_string('onlyroom', 'quizaccess_roomcode') : $names[$roomid],
        'made' => (int)$count->made,
        'used' => (int)$count->used,
        'free' => $count->made > $count->used,
    ];
}
echo page::header('papers', $access);
echo $OUTPUT->render_from_template('quizaccess_roomcode/papers', [
    'rows' => $rows,
    'hasrows' => (bool)$rows,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
]);
$form->display();
echo $OUTPUT->footer();
