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
 * The wall: the page for the projector.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\settings;
use quizaccess_roomcode\local\wall;

$cmid = required_param('id', PARAM_INT);
$roomid = optional_param('room', 0, PARAM_INT);
$language = optional_param('show', '', PARAM_LANG);
$door = optional_param('door', -1, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'viewreport');

$params = array_filter(['id' => $cmid, 'room' => $roomid, 'show' => $language]);
$url = new moodle_url('/mod/quiz/accessrule/roomcode/wall.php', $params);
$PAGE->set_url($url);
$PAGE->set_pagelayout('embedded');
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // Moodle 5.3 puts a bar with "Next" over the lower edge of every page of an activity.
    $PAGE->set_show_navigation_footer(false);
}
$PAGE->add_body_class('roomcode-page');

$rooms = $access->visible_rooms();
if (!$rooms) {
    throw new moodle_exception('nogroup', 'quizaccess_roomcode', $access->quizobj->view_url());
}
if (!$roomid && count($rooms) > 1) {
    $PAGE->set_pagelayout('incourse');
    $PAGE->set_title(get_string('choosewall', 'quizaccess_roomcode'));
    $PAGE->set_heading($course->fullname);
    $links = [];
    foreach ($rooms as $room) {
        $links[] = ['name' => format_string($room->name), 'url' => (new moodle_url($url, ['room' => $room->id]))->out(false)];
    }
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('quizaccess_roomcode/choose', ['rooms' => $links]);
    echo $OUTPUT->footer();
    die();
}
$room = $access->room($roomid ?: (int)array_key_first($rooms));
$url->param('room', $room->id);

// The way without JavaScript; with it, the page uses the web service and stays in full screen.
if ($door >= 0 && data_submitted()) {
    require_sesskey();
    $access->set_door($room, (bool)$door);
    redirect($url);
}

// The language of the wall is that of the room, not that of the teacher, and it must not change the session.
$languages = get_string_manager()->get_list_of_translations();
$language = isset($languages[$language]) ? $language : '';
$before = $language ? force_current_language($language) : '';
$choices = [];
foreach (count($languages) > 1 ? $languages : [] as $code => $name) {
    $choices[] = [
        'name' => $name,
        'url' => (new moodle_url($url, ['show' => $code]))->out(false),
        'lang' => str_replace('_', '-', $code),
        'current' => $code === current_language(),
    ];
}

$state = wall::state($access, $room, microtime(true));
$first = reset($state['codes']) ?: ['digits' => '', 'size' => 0, 'path' => ''];
$display = $access->settings->display;
$quizname = format_string($access->quizobj->get_quiz_name());
$PAGE->set_title(get_string('wallof', 'quizaccess_roomcode', $quizname));
$PAGE->requires->js_call_amd('quizaccess_roomcode/wall', 'init');
// Without JavaScript the page loads itself again, so the wall still shows a code that counts.
$CFG->additionalhtmlhead .= '<noscript><meta http-equiv="refresh" content="10"></noscript>';
$how = ['how_both', 'how_qr', 'how_digits'][$display];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_roomcode/wall', [
    'cmid' => $cmid,
    'roomid' => $room->id,
    'lang' => $language,
    'name' => (string)$room->name === '' ? '' : format_string($room->name),
    'quiz' => $quizname,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'canopen' => $access->can_open(),
    'state' => json_encode($state, JSON_UNESCAPED_SLASHES),
    'display' => $display,
    'open' => $state['open'],
    'waiting' => $state['waiting'],
    'closes' => $state['closes'],
    'hasdigits' => $display !== settings::QR,
    'hasqr' => $display !== settings::DIGITS,
    'digits' => array_map(fn($part) => ['part' => $part], explode(' ', $first['digits'])),
    'length' => strlen(str_replace(' ', '', $first['digits'])) ?: settings::length($access->settings, count($access->rooms)),
    'size' => $first['size'] ?: 1,
    'path' => $first['path'],
    'in' => $state['in'],
    'all' => $state['all'],
    'how' => get_string($how, 'quizaccess_roomcode'),
    'languages' => $choices,
    'haslanguages' => (bool)$choices,
    'back' => $access->quizobj->view_url()->out(false),
]);
echo $OUTPUT->footer();
if ($language) {
    // Moodle keeps a forced language in the session, so the other pages of the teacher would change too.
    force_current_language($before);
}
