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
 * The page behind the QR code.
 *
 * Opening it lets nobody in, because chats and mail programs open links on their own to show a preview. It takes one tap.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// The login comes below, after the arrival was noted.
// phpcs:disable moodle.Files.RequireLogin.Missing
require(__DIR__ . '/../../../../config.php');

use mod_quiz\quiz_settings;
use quizaccess_roomcode\local\arrival;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;

$roomid = required_param('r', PARAM_INT);
$code = substr(required_param('c', PARAM_ALPHANUM), 0, 20);
$go = optional_param('go', '', PARAM_ALPHA);

$now = time();
$arrived = arrival::note($roomid, $code, $now);
$PAGE->set_url('/mod/quiz/accessrule/roomcode/enter.php', ['r' => $roomid, 'c' => $code]);
$quizid = $DB->get_field(rooms::TABLE, 'quizid', ['id' => $roomid]);
if (!$quizid) {
    // A guest sees the login in any case, so nobody finds out which rooms exist.
    require_login();
    throw new moodle_exception('scanagain', 'quizaccess_roomcode', $CFG->wwwroot);
}
[$course, $cm] = get_course_and_cm_from_instance($quizid, 'quiz');
require_login($course, false, $cm);

$quizobj = quiz_settings::create_for_cmid($cm->id, (int)$USER->id);
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(format_string($quizobj->get_quiz_name()));
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    $PAGE->set_show_navigation_footer(false);
}
if ($quizobj->is_preview_user()) {
    redirect($quizobj->view_url(), get_string('staffneednocode', 'quizaccess_roomcode'));
}
require_capability('mod/quiz:attempt', $quizobj->get_context());
$gate = new gate($quizobj->get_quiz(), (int)$USER->id);
if (!$gate->settings->enabled) {
    redirect($quizobj->view_url());
}

$error = '';
$in = false;
if ($go !== '' && data_submitted()) {
    require_sesskey();
    $error = (string)$gate->enter($code, $now, gate::SCANNED, $arrived);
    $in = $error === '';
    if ($in) {
        arrival::forget();
        $timeopen = (int)$quizobj->get_quiz()->timeopen;
        if ($go === 'here' && $timeopen <= $now) {
            // The start page of the quiz does the rest: other rules, a running attempt, a limit of attempts.
            $gate->resume_running($now);
            redirect($quizobj->start_attempt_url());
        }
    }
}

$waits = $gate->waits_elsewhere();
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_roomcode/enter', [
    'quiz' => format_string($quizobj->get_quiz_name()),
    'action' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'person' => get_string('youare', 'quizaccess_roomcode', s(fullname($USER))),
    'logout' => (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out(false),
    'error' => $error,
    'in' => $in,
    'opens' => $in && $quizobj->get_quiz()->timeopen > $now
        ? get_string('opensat', 'quizaccess_roomcode', userdate($quizobj->get_quiz()->timeopen)) : '',
    'waits' => $waits,
    'minutes' => gate::FREE / MINSECS,
    'view' => $quizobj->view_url()->out(false),
]);
echo $OUTPUT->footer();
