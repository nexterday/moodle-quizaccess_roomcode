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
 * Lets a lecture hall start at the same time, over HTTP, and measures it.
 *
 * Usage: php load.php --quiz=<id> [--seconds=30] [--students=400] [--guess]
 *
 * With --guess, one student sends wrong codes from ten browsers at once instead.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use quizaccess_roomcode\local\code;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

[$options] = cli_get_params(['quiz' => 0, 'seconds' => 30, 'students' => 400, 'guess' => false]);
$quiz = $DB->get_record('quiz', ['id' => $options['quiz']], '*', MUST_EXIST);
$cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
$settings = settings::load($quiz->id);
$rooms = rooms::all($quiz->id);

/**
 * One browser.
 *
 * @param string $url
 * @param array|null $post
 * @param \CurlHandle|null $browser
 * @return \CurlHandle
 */
function visit(string $url, ?array $post = null, ?\CurlHandle $browser = null): \CurlHandle {
    $browser ??= curl_init();
    curl_setopt_array($browser, [
        CURLOPT_URL => $url, CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60, CURLOPT_HTTPGET => $post === null,
    ]);
    if ($post !== null) {
        curl_setopt_array($browser, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post, '', '&')]);
    }
    return $browser;
}

/**
 * Sends requests at their times and waits for all of them.
 *
 * @param array $jobs each with at (seconds from now) and make (returns the browser)
 * @return array answers with text, seconds and address, by key of the job
 */
function run(array $jobs): array {
    $multi = curl_multi_init();
    $start = microtime(true);
    $waiting = [];
    $answers = [];
    uasort($jobs, fn($a, $b) => $a['at'] <=> $b['at']);
    while ($jobs || $waiting) {
        foreach ($jobs as $key => $job) {
            if ($job['at'] > microtime(true) - $start || count($waiting) >= ($job['most'] ?? 1000)) {
                break;
            }
            $browser = $job['make']();
            $waiting[(int)spl_object_id($browser)] = $key;
            curl_multi_add_handle($multi, $browser);
            unset($jobs[$key]);
        }
        curl_multi_exec($multi, $active);
        while ($done = curl_multi_info_read($multi)) {
            $browser = $done['handle'];
            $key = $waiting[spl_object_id($browser)];
            unset($waiting[spl_object_id($browser)]);
            $answers[$key] = (object)[
                'text' => (string)curl_multi_getcontent($browser),
                'seconds' => curl_getinfo($browser, CURLINFO_TOTAL_TIME),
                'url' => curl_getinfo($browser, CURLINFO_EFFECTIVE_URL),
            ];
            curl_multi_remove_handle($multi, $browser);
        }
        curl_multi_select($multi, 0.01);
    }
    return $answers;
}

/**
 * Logs people in, twenty at a time.
 *
 * @param string[] $names by key
 * @param int $cmid
 * @return array browsers and session keys
 */
function login(array $names, int $cmid): array {
    global $CFG;
    $browsers = [];
    // The first visit of a fresh site fills the caches.
    run([['at' => 0, 'make' => fn() => visit("$CFG->wwwroot/login/index.php")]]);
    $jobs = [];
    foreach ($names as $key => $name) {
        $browsers[$key] = curl_init();
        $make = fn() => visit("$CFG->wwwroot/login/index.php", null, $browsers[$key]);
        $jobs[$key] = ['at' => 0, 'most' => 20, 'make' => $make];
    }
    $jobs = array_map(function ($answer, $key) use ($names, $browsers) {
        global $CFG;
        preg_match('/name="logintoken" value="(\w+)"/', $answer->text, $token)
            || cli_error("No login form: $answer->url\n" . substr($answer->text, 0, 500));
        $post = ['username' => $names[$key], 'password' => 'Trial-2027-x', 'logintoken' => $token[1]];
        $make = fn() => visit("$CFG->wwwroot/login/index.php", $post, $browsers[$key]);
        return [$key, ['at' => 0, 'most' => 20, 'make' => $make]];
    }, $answers = run($jobs), array_keys($answers));
    run(array_column($jobs, 1, 0));
    $jobs = [];
    foreach ($browsers as $key => $browser) {
        $make = fn() => visit("$CFG->wwwroot/mod/quiz/view.php?id=$cmid", null, $browser);
        $jobs[$key] = ['at' => 0, 'most' => 20, 'make' => $make];
    }
    $keys = [];
    foreach (run($jobs) as $key => $answer) {
        preg_match('/"sesskey":"(\w+)"/', $answer->text, $sesskey);
        $keys[$key] = str_contains($answer->url, '/mod/quiz/view.php') && $sesskey
            ? $sesskey[1] : cli_error("No login for {$names[$key]}: $answer->url");
    }
    return [$browsers, $keys];
}

$people = $DB->get_records_sql(
    "SELECT u.id, u.username FROM {user} u
      WHERE u.username LIKE :name AND u.username NOT LIKE 'staff%'
            AND NOT EXISTS (SELECT 1 FROM {quiz_attempts} a WHERE a.quiz = :quiz AND a.userid = u.id)
   ORDER BY u.id",
    ['name' => 's%-' . $quiz->course, 'quiz' => $quiz->id],
    0,
    $options['guess'] ? 1 : $options['students']
);
$form = fn($sesskey, $typed) => [
    'cmid' => $cmid, 'sesskey' => $sesskey, '_qf__mod_quiz_form_preflight_check_form' => 1, 'roomcode_code' => $typed,
    'submitbutton' => 1,
];
$action = "$CFG->wwwroot/mod/quiz/startattempt.php";

if ($options['guess']) {
    $user = reset($people);
    [$browsers, $keys] = login(array_fill(0, 10, $user->username), $cmid);
    $jobs = [];
    foreach ($browsers as $i => $browser) {
        $jobs[$i] = ['at' => 0, 'make' => fn() => visit($action, $form($keys[$i], '00' . $i), $browser)];
    }
    $wait = substr(get_string('pleasewait', 'quizaccess_roomcode', 0), 0, 20);
    $held = count(array_filter(run($jobs), fn($answer) => str_contains($answer->text, $wait)));
    cli_writeln("10 wrong codes at once: $held answers asked to wait (6 expected)");
    exit($held === 6 ? 0 : 1);
}

cli_writeln(count($people) . ' people log in ...');
[$browsers, $keys] = login(array_column($people, 'username', 'id'), $cmid);
$before = $DB->count_records('quiz_attempts', ['quiz' => $quiz->id]);
$jobs = [];
$i = 0;
foreach ($browsers as $userid => $browser) {
    $mine = rooms::for_user($rooms, $userid);
    $room = reset($mine);
    $jobs[$userid] = [
        'at' => $options['seconds'] * $i++ / count($browsers),
        'make' => fn() => visit($action, $form($keys[$userid], code::at(
            $room,
            code::step(time(), $settings->period),
            settings::length($settings, count($rooms))
        )), $browser),
    ];
}
$answers = run($jobs);
$good = array_filter($answers, fn($answer) => str_contains($answer->url, '/mod/quiz/attempt.php'));
$times = array_column($answers, 'seconds');
sort($times);
$at = fn($share) => sprintf('%.2f s', $times[(int)floor($share * (count($times) - 1))]);
$bound = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT e.attemptid) FROM {quizaccess_roomcode_entry} e JOIN {quiz_attempts} a ON a.id = e.attemptid
      WHERE a.quiz = :quiz AND e.userid = a.userid",
    ['quiz' => $quiz->id]
);
$new = $DB->count_records('quiz_attempts', ['quiz' => $quiz->id]) - $before;
cli_writeln(count($good) . ' of ' . count($answers) . " reached the first question");
cli_writeln("$new new attempts, $bound attempts with an entry");
cli_writeln("from the click to the first question: half {$at(0.5)}, 95 % {$at(0.95)}, longest {$at(1)}");
if (count($good) !== count($answers)) {
    $bad = current(array_diff_key($answers, $good));
    cli_writeln('first failure: ' . $bad->url . "\n" . substr(strip_tags($bad->text), 0, 600));
    exit(1);
}
