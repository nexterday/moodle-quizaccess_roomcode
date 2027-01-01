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
 * Makes the course of the real test. Only for a test site, never for one with real people.
 *
 * Usage: php seed.php [--students=405] [--rooms=3]
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
if (is_readable($CFG->dirroot . '/vendor/autoload.php')) {
    require_once($CFG->dirroot . '/vendor/autoload.php');
}
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

use quizaccess_roomcode\local\rooms;

[$options] = cli_get_params(['students' => 405, 'rooms' => 3]);
if (!$CFG->debugdisplay && !debugging()) {
    cli_error('This script makes people with a known password. Switch on the debugging mode of your test site first.');
}
\core\session\manager::set_user(get_admin());
set_config('sendcoursewelcomemessage', 0, 'enrol_manual');
$generator = new testing_data_generator();
$course = $generator->create_course(['fullname' => 'Mechanics I: statics & strength', 'shortname' => 'MECH-' . time()]);
$password = hash_internal_user_password('Trial-2027-x', true);
$first = ['Lena', 'Marco', 'Aylin', 'Jonas', 'Noémie', 'Tomasz', 'Priya', 'Øystein', 'Chloé', 'Dmitri', 'Siobhán', 'Yuki'];
$last = ['Keller', "O'Neill", 'Ferrari', 'Yılmaz', 'Nowak', 'Berger-Lüthi', 'Rao', 'Dubois', 'Hansen', 'Sato', 'Petrov'];

$groups = [];
for ($i = 1; $i <= $options['rooms'] && $options['rooms'] > 1; $i++) {
    $groups[$i] = $generator->create_group(['courseid' => $course->id, 'name' => "Group $i"])->id;
}
$person = function (string $name, int $number, string $role) use ($generator, $course, $password, $first, $last, $DB): int {
    $user = $generator->create_user([
        'username' => $name . $course->id,
        'firstname' => $first[$number % count($first)],
        'lastname' => $last[$number % count($last)],
        'idnumber' => sprintf('27-%03d-%03d', $course->id % 1000, $number),
    ]);
    $DB->set_field('user', 'password', $password, ['id' => $user->id]);
    $generator->enrol_user($user->id, $course->id, $role);
    return $user->id;
};
for ($i = 1; $i <= $options['students']; $i++) {
    $userid = $person("s$i-", $i, 'student');
    if ($groups) {
        groups_add_member($groups[($i - 1) % count($groups) + 1], $userid);
    }
}
$person('lecturer-', 1, 'editingteacher');
for ($i = 1; $i <= $options['rooms']; $i++) {
    $userid = $person("staff$i-", 20 + $i, 'teacher');
    if ($groups) {
        groups_add_member($groups[$i], $userid);
    }
}

$quiz = $generator->get_plugin_generator('mod_quiz')->create_instance([
    'course' => $course->id, 'name' => 'Midterm: beams and trusses', 'roomcode_enabled' => 1, 'grade' => 10, 'sumgrades' => 5,
    'groupmode' => $groups ? SEPARATEGROUPS : NOGROUPS, 'attempts' => 0,
]);
$questions = $generator->get_plugin_generator('core_question');
$category = $questions->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
for ($i = 1; $i <= 5; $i++) {
    $question = $questions->create_question('truefalse', null, ['category' => $category->id, 'name' => "Beam $i"]);
    quiz_add_quiz_question($question->id, $quiz);
}
if ($groups) {
    foreach (['HG E 7', 'HG F 30', 'ML D 28', 'CAB G 61', 'HPH G 1'] as $i => $name) {
        isset($groups[$i + 1]) && rooms::create($quiz->id, $name, $groups[$i + 1]);
    }
}
foreach (rooms::all($quiz->id) as $room) {
    rooms::open($room, 0, get_admin()->id, time());
}
cli_writeln("course $course->id, quiz $quiz->id, page {$CFG->wwwroot}/mod/quiz/view.php?id=$quiz->cmid");
cli_writeln("students s1-$course->id to s{$options['students']}-$course->id, staff lecturer-$course->id and staff1-$course->id");
