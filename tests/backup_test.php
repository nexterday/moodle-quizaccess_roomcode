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
 * Tests of backup, restore and copies.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/door_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_subplugin.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_subplugin.class.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/roomcode/backup/moodle2/backup_quizaccess_roomcode_subplugin.class.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/roomcode/backup/moodle2/restore_quizaccess_roomcode_subplugin.class.php');

/**
 * A copy of a quiz keeps its protection, and a file never holds what opens a door.
 */
#[CoversClass(\backup_quizaccess_roomcode_subplugin::class)]
#[CoversClass(\restore_quizaccess_roomcode_subplugin::class)]
#[RunTestsInSeparateProcesses]
final class backup_test extends door_testcase {
    /** @var \stdClass Group with a room and an exception. */
    private \stdClass $group;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $generator = self::getDataGenerator();
        $this->group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Zurich']);
        settings::save($this->quiz->id, ['period' => 15, 'codelength' => 8, 'message' => 'Left screen: a < b']);
        $room = $this->open_door();
        rooms::create($this->quiz->id, 'HG E 7 & 9', $this->group->id, 'room-17');
        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $this->setUser($this->student);
        $this->finish_attempt($this->start_attempt()->id);
        $this->setAdminUser();
        $row = ['quizid' => $this->quiz->id, 'userid' => $this->student->id];
        $DB->insert_record('quizaccess_roomcode_checked', $row + ['checkedby' => 2, 'timechecked' => 1700000000]);
        $DB->insert_record('quizaccess_roomcode_seat', $row + ['roomid' => $room->id]);
        $DB->insert_record('quizaccess_roomcode_miss', $row + ['misses' => 2]);
        $staff = ['createdby' => 2, 'timecreated' => 1700000000];
        $DB->insert_record('quizaccess_roomcode_exempt', $row + $staff + ['reason' => 'At home']);
        $group = ['quizid' => $this->quiz->id, 'groupid' => $this->group->id, 'reason' => 'Writes in Zurich'];
        $DB->insert_record('quizaccess_roomcode_exempt', $group + $staff);
        $paper = ['quizid' => $this->quiz->id, 'roomid' => $room->id, 'codehash' => 'paperhash'];
        $DB->insert_record('quizaccess_roomcode_paper', $paper + $staff);
    }

    /**
     * Makes a backup of the course.
     *
     * @param bool $people with user data
     * @return string folder with the unpacked backup
     */
    private function backup(bool $people): string {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $people ? \backup::MODE_GENERAL : \backup::MODE_IMPORT,
            $USER->id
        );
        $controller->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $controller->get_plan()->get_setting('users')->set_value($people);
        $id = $controller->get_backupid();
        $controller->execute_plan();
        $file = $controller->get_results()['backup_destination'] ?? null;
        $controller->destroy();
        $folder = make_backup_temp_directory($id, false);
        if ($file) {
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $folder);
        }
        return $folder;
    }

    /**
     * Restores into a new course.
     *
     * @param string $folder
     * @return int id of the new quiz
     */
    private function restore(string $folder): int {
        global $DB, $USER;
        $course = self::getDataGenerator()->create_course();
        $controller = new \restore_controller(
            basename($folder),
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($controller->execute_precheck());
        $controller->execute_plan();
        $controller->destroy();
        return (int)$DB->get_field('quiz', 'id', ['course' => $course->id], MUST_EXIST);
    }

    /**
     * Everything comes along with user data, tied to the new people, groups, rooms and attempts.
     */
    public function test_with_people(): void {
        global $DB;
        $old = $DB->get_records_menu(rooms::TABLE, ['quizid' => $this->quiz->id], 'id', 'id, secret');
        $folder = $this->backup(true);
        $xml = file_get_contents(glob("$folder/activities/quiz_*/quiz.xml")[0]);
        $this->assertStringContainsString('room-17', $xml);
        foreach ([...array_values($old), 'paperhash', 'waituntil'] as $secret) {
            $this->assertStringNotContainsString($secret, $xml);
        }

        $quizid = $this->restore($folder);
        $settings = settings::load($quizid);
        $this->assertSame([1, 15, 8, 'Left screen: a < b'], [
            $settings->enabled, $settings->period, $settings->codelength, $settings->message,
        ]);
        $rooms = array_values(rooms::all($quizid));
        $this->assertCount(2, $rooms);
        $this->assertEquals([rooms::WAITING, rooms::WAITING], array_column($rooms, 'state'));
        $this->assertSame(['', 'HG E 7 & 9'], array_column($rooms, 'name'));
        $this->assertSame('room-17', $rooms[1]->externalid);
        $this->assertEmpty(array_intersect($old, array_column($rooms, 'secret')));
        $course = $DB->get_field('quiz', 'course', ['id' => $quizid]);
        $this->assertEquals($course, $DB->get_field('groups', 'courseid', ['id' => $rooms[1]->groupid]));

        $entry = $DB->get_record('quizaccess_roomcode_entry', ['quizid' => $quizid], '*', MUST_EXIST);
        $this->assertEquals([$this->student->id, $rooms[0]->id], [$entry->userid, $entry->roomid]);
        $this->assertEquals($quizid, $DB->get_field('quiz_attempts', 'quiz', ['id' => $entry->attemptid]));
        $this->assertEquals($rooms[0]->id, $DB->get_field('quizaccess_roomcode_seat', 'roomid', ['quizid' => $quizid]));
        $this->assertEquals(1700000000, $DB->get_field('quizaccess_roomcode_checked', 'timechecked', ['quizid' => $quizid]));
        $this->assertSame(2, $DB->count_records('quizaccess_roomcode_exempt', ['quizid' => $quizid]));
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_miss', ['quizid' => $quizid]));
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_paper', ['quizid' => $quizid]));
    }

    /**
     * Without user data no person is in the file.
     */
    public function test_without_people(): void {
        global $DB;
        $folder = $this->backup(false);
        $xml = file_get_contents(glob("$folder/activities/quiz_*/quiz.xml")[0]);
        $this->assertStringNotContainsString('At home', $xml);
        $this->assertStringNotContainsString('<roomcode_entry ', $xml);
        $quizid = $this->restore($folder);
        $this->assertSame(1, settings::load($quizid)->enabled);
        $this->assertCount(2, rooms::all($quizid));
        foreach (['entry', 'seat', 'checked'] as $table) {
            $this->assertSame(0, $DB->count_records("quizaccess_roomcode_$table", ['quizid' => $quizid]), $table);
        }
    }

    /**
     * A copy inside of the course keeps room and exception of the group.
     */
    public function test_copy(): void {
        global $DB;
        $actions = \core_courseformat\formatactions::cm($this->course);
        // Moodle 5.2 moved this function.
        $cm = method_exists($actions, 'duplicate')
            ? $actions->duplicate($this->quiz->cmid)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($this->quiz->cmid));
        $groups = array_column(rooms::all($cm->instance), 'groupid');
        $this->assertEquals([0, $this->group->id], array_values($groups));
        $this->assertEquals($this->group->id, $DB->get_field('quizaccess_roomcode_exempt', 'groupid', ['quizid' => $cm->instance]));
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_entry', ['quizid' => $cm->instance]));
    }

    /**
     * Values changed by hand in the file do no harm.
     */
    public function test_edited_file(): void {
        global $DB;
        $folder = $this->backup(true);
        $file = glob("$folder/activities/quiz_*/quiz.xml")[0];
        $xml = file_get_contents($file);
        $changes = [
            '~<period>15</period>~' => '<period>1</period>',
            '~<codelength>8</codelength>~' => '<codelength>1</codelength>',
            '~<keepdays>180</keepdays>~' => '<keepdays>999999</keepdays>',
            '~<name>HG E 7 &amp; 9</name>~' => '<name>&lt;script&gt;alert(1)&lt;/script&gt;HG</name>',
            '~(<roomcode_room id="\d+">.*?<groupid>)' . $this->group->id . '<~s' => '${1}987654<',
            '~<way>1</way>~' => '<way>7</way>',
            '~<reason>At home</reason>~' => '<reason>' . str_repeat('x', 400) . '</reason>',
        ];
        foreach ($changes as $from => $to) {
            $xml = preg_replace($from, $to, $xml, -1, $count);
            $this->assertGreaterThan(0, $count, $from);
        }
        file_put_contents($file, $xml);
        $quizid = $this->restore($folder);
        $settings = settings::load($quizid);
        $this->assertSame([30, 6, settings::MAX_KEEP], [$settings->period, $settings->codelength, $settings->keepdays]);
        $room = array_values(rooms::all($quizid))[1];
        $this->assertStringNotContainsString('<', $room->name);
        $this->assertLessThan(0, $room->groupid);
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_entry', ['quizid' => $quizid]));
        $long = $DB->get_field('quizaccess_roomcode_exempt', 'reason', ['quizid' => $quizid, 'userid' => $this->student->id]);
        $this->assertSame(255, strlen($long));
    }

    /**
     * The id in each event belongs to the table the event names.
     */
    public function test_event_mappings(): void {
        $classes = \core_component::get_component_classes_in_namespace('quizaccess_roomcode', 'event');
        $this->assertCount(7, $classes);
        foreach (array_keys($classes) as $class) {
            $table = $class::get_static_info()['objecttable'];
            $this->assertSame($table, $table ? $class::get_objectid_mapping()['db'] : $table, $class);
        }
    }
}
