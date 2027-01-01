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
 * Tests of deletion after a time, course reset and group deletion.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\retention;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;
use quizaccess_roomcode\task\cleanup;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * Names go when they are due, and not before.
 */
#[CoversClass(retention::class)]
#[CoversClass(cleanup::class)]
#[CoversClass(observer::class)]
final class retention_test extends door_testcase {
    /** @var string[] Tables with people. */
    private const TABLES = ['entry', 'checked', 'miss', 'paper', 'exempt', 'seat'];

    /**
     * Fills all tables of the quiz.
     *
     * @param int $time
     */
    private function fill(int $time): void {
        global $DB;
        $room = $this->open_door();
        $DB->set_field(rooms::TABLE, 'timeopened', $time, ['id' => $room->id]);
        $row = ['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'roomid' => $room->id, 'timecreated' => $time,
            'createdby' => 2, 'checkedby' => 2, 'timechecked' => $time, 'timemodified' => $time, 'timeused' => $time,
            'reason' => 'Late', 'way' => 1, 'codehash' => 'x'];
        foreach (self::TABLES as $table) {
            $DB->insert_record("quizaccess_roomcode_$table", $row);
        }
    }

    /**
     * Numbers of rows.
     *
     * @return int[]
     */
    private function counts(): array {
        global $DB;
        return array_map(fn($table) => $DB->count_records("quizaccess_roomcode_$table"), self::TABLES);
    }

    /**
     * Both dates have to be past: that of the quiz and that of the row.
     */
    public function test_due(): void {
        global $DB;
        $now = time();
        settings::save($this->quiz->id, ['keepdays' => 30]);
        $this->fill($now - 40 * DAYSECS);
        $DB->set_field('quiz', 'timeclose', $now - 29 * DAYSECS, ['id' => $this->quiz->id]);
        $this->assertSame(0, retention::run($now));
        $DB->set_field('quiz', 'timeclose', $now - 31 * DAYSECS, ['id' => $this->quiz->id]);
        // Somebody wrote later than the others.
        $DB->set_field('quizaccess_roomcode_entry', 'timecreated', $now - 20 * DAYSECS);
        $this->assertSame(5, retention::run($now));
        $this->assertSame([1, 0, 0, 0, 0, 0], $this->counts());
        $this->assertEquals(0, $DB->get_field(rooms::TABLE, 'openedby', []));
        $this->assertSame(1, retention::run($now + 11 * DAYSECS));
        $this->assertSame(1, $DB->count_records(rooms::TABLE));
        $this->assertSame(1, $DB->count_records('quiz'));
    }

    /**
     * A quiz without an end forgets too, but keeps exceptions and seats, and entries of attempts that run.
     */
    public function test_no_closing_date(): void {
        global $DB;
        $this->fill(time() - 200 * DAYSECS);
        $this->setUser($this->student);
        $attempt = $this->start_attempt();
        $DB->set_field('quizaccess_roomcode_entry', 'attemptid', $attempt->id);
        $this->expectOutputString("Deleted rows: 3\nDeleted rows: 1\n");
        (new cleanup())->execute();
        $this->assertSame([1, 0, 0, 0, 1, 1], $this->counts());
        $this->finish_attempt($attempt->id);
        (new cleanup())->execute();
        $this->assertSame([0, 0, 0, 0, 1, 1], $this->counts());
    }

    /**
     * A reset of the course empties the lists and closes the doors, and leaves other courses alone.
     */
    public function test_course_reset(): void {
        global $DB;
        $this->fill(time());
        $first = $this->quiz;
        $this->course = self::getDataGenerator()->create_course();
        $this->quiz = $this->make_quiz();
        $this->fill(time());
        $data = ['id' => $first->course, 'courseid' => $first->course, 'reset_start_date_old' => 0];
        reset_course_userdata((object)($data + ['reset_quiz_attempts' => 1]));
        $this->assertSame([1, 1, 1, 1, 2, 1], $this->counts());
        $this->assertEquals(rooms::WAITING, $DB->get_field(rooms::TABLE, 'state', ['quizid' => $first->id]));
        $this->assertEquals(rooms::OPEN, $DB->get_field(rooms::TABLE, 'state', ['quizid' => $this->quiz->id]));
        reset_course_userdata((object)($data + ['reset_quiz_user_overrides' => 1]));
        $this->assertSame([1, 1, 1, 1, 1, 1], $this->counts());
    }

    /**
     * With the group its exception goes.
     */
    public function test_group_deleted(): void {
        global $DB;
        $group = self::getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $row = ['quizid' => $this->quiz->id, 'reason' => 'x', 'createdby' => 2, 'timecreated' => 1];
        $DB->insert_record('quizaccess_roomcode_exempt', $row + ['groupid' => $group->id]);
        $DB->insert_record('quizaccess_roomcode_exempt', $row + ['userid' => $this->student->id]);
        groups_delete_group($group);
        $this->assertEquals([$this->student->id], $DB->get_fieldset('quizaccess_roomcode_exempt', 'userid'));
    }
}
