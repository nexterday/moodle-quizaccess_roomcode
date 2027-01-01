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
 * Tries to start an attempt through the web service of the Moodle app, over HTTP.
 *
 * Usage: php webservice.php --quiz=<id>. Switches web services on, so only for a test site.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use mod_quiz\quiz_settings;
use quizaccess_roomcode\local\code;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

[$options] = cli_get_params(['quiz' => 0]);
$quiz = $DB->get_record('quiz', ['id' => $options['quiz']], '*', MUST_EXIST);
$user = $DB->get_record_sql(
    "SELECT u.* FROM {user} u
      WHERE u.username LIKE :name AND u.username NOT LIKE 'staff%'
            AND NOT EXISTS (SELECT 1 FROM {quiz_attempts} a WHERE a.quiz = :quiz AND a.userid = u.id)
   ORDER BY u.id DESC",
    ['name' => "s%-$quiz->course", 'quiz' => $quiz->id],
    IGNORE_MULTIPLE
);
set_config('enablewebservices', 1);
set_config('enablemobilewebservice', 1);
set_config('webserviceprotocols', 'rest');
assign_capability('webservice/rest:use', CAP_ALLOW, $CFG->defaultuserroleid, context_system::instance()->id);
$service = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE], '*', MUST_EXIST);
$DB->set_field('external_services', 'enabled', 1, ['id' => $service->id]);
$token = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $user->id, context_system::instance());

$call = function (string $name, array $data) use ($token): array {
    global $CFG;
    $browser = curl_init("$CFG->wwwroot/webservice/rest/server.php");
    $data += ['wstoken' => $token, 'wsfunction' => $name, 'moodlewsrestformat' => 'json'];
    curl_setopt_array($browser, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => http_build_query($data, '', '&')]);
    return json_decode(curl_exec($browser), true);
};
$rooms = rooms::for_user(rooms::all($quiz->id), $user->id);
$room = reset($rooms);
$settings = settings::load($quiz->id);
$now = fn() => code::at($room, code::step(time(), $settings->period), settings::length($settings, count(rooms::all($quiz->id))));
$reason = fn($answer) => $answer['warnings'][0]['message'] ?? $answer['message'] ?? 'started';

$data = ['quizid' => $quiz->id];
cli_writeln('without a code:       ' . $reason($call('mod_quiz_start_attempt', $data)));
$preflight = ['preflightdata' => [['name' => 'roomcode_code', 'value' => $now()]]];
cli_writeln('with the right code:  ' . $reason($call('mod_quiz_start_attempt', $data + $preflight)));
$gate = new gate(quiz_settings::create($quiz->id, $user->id)->get_quiz(), $user->id);
$gate->enter($now(), time());
$answer = $call('mod_quiz_start_attempt', $data);
cli_writeln('after an entry:       ' . $reason($answer));
$attempt = $answer['attempt']['id'] ?? 0;
$page = $call('mod_quiz_get_attempt_data', ['attemptid' => $attempt, 'page' => 0]);
cli_writeln('first page:           ' . count($page['questions'] ?? []) . ' question(s)');
$answer = $call('mod_quiz_process_attempt', ['attemptid' => $attempt, 'finishattempt' => 1]);
cli_writeln('handing in:           ' . ($answer['state'] ?? $reason($answer)));
cli_writeln('another attempt:      ' . $reason($call('mod_quiz_start_attempt', $data)));
