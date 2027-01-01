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
 * Tests of export and deletion of personal data.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\door_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/door_testcase.php');

/**
 * Every table with a person in it is named, exported and emptied.
 */
#[CoversClass(provider::class)]
final class provider_test extends door_testcase {
    /** @var \stdClass Member of staff. */
    private \stdClass $teacher;

    /** @var \context_module Quiz. */
    private \context_module $context;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->teacher = self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->context = \context_module::instance($this->quiz->cmid);
        $room = $this->open_door();
        $DB->set_field('quizaccess_roomcode_room', 'openedby', $this->teacher->id);
        $base = ['quizid' => $this->quiz->id, 'timecreated' => 1800000000];
        $person = ['userid' => $this->student->id];
        $staff = ['createdby' => $this->teacher->id];
        $DB->insert_record('quizaccess_roomcode_entry', $base + $person + $staff
            + ['roomid' => $room->id, 'way' => 4, 'reason' => 'Camera is broken']);
        $DB->insert_record('quizaccess_roomcode_miss', $base + $person + ['misses' => 3]);
        $DB->insert_record('quizaccess_roomcode_seat', $base + $person + ['roomid' => $room->id]);
        $DB->insert_record('quizaccess_roomcode_checked', $base + $person
            + ['checkedby' => $this->teacher->id, 'timechecked' => 1800000000]);
        $DB->insert_record('quizaccess_roomcode_exempt', $base + $person + $staff + ['reason' => 'At home']);
        $DB->insert_record('quizaccess_roomcode_exempt', $base + $staff + ['groupid' => 99, 'reason' => 'Group at home']);
        $DB->insert_record('quizaccess_roomcode_paper', $base + $staff + ['roomid' => $room->id, 'codehash' => 'x',
            'usedby' => $this->student->id, 'timeused' => 1800000000]);
    }

    /**
     * Each text about a stored field exists.
     */
    public function test_metadata(): void {
        $tables = provider::get_metadata(new collection('quizaccess_roomcode'))->get_collection();
        $this->assertCount(7, $tables);
        foreach ($tables as $table) {
            foreach ([$table->get_summary(), ...array_values($table->get_privacy_fields())] as $key) {
                $this->assertTrue(get_string_manager()->string_exists($key, 'quizaccess_roomcode'), $key);
            }
        }
    }

    /**
     * Each column of each table is declared or is known to say nothing about a person.
     */
    public function test_all_columns_declared(): void {
        global $DB;
        $declared = [];
        foreach (provider::get_metadata(new collection('quizaccess_roomcode'))->get_collection() as $table) {
            $declared[$table->get_name()] = array_keys($table->get_privacy_fields());
        }
        $technical = ['id', 'quizid', 'timemodified', 'groupid', 'name', 'secret', 'externalid', 'state', 'timeclose', 'codehash'];
        foreach (['entry', 'miss', 'seat', 'checked', 'exempt', 'paper', 'room'] as $name) {
            $columns = array_keys($DB->get_columns("quizaccess_roomcode_$name"));
            $known = [...$declared["quizaccess_roomcode_$name"], ...$technical];
            // The room of a printed code says nothing about a person who has not used it; the entry names it then.
            $left = array_diff($columns, $known, $name === 'paper' ? ['roomid'] : []);
            $this->assertSame([], array_values($left), $name);
        }
    }

    /**
     * Both people are found, and each gets the own data only.
     */
    public function test_find_and_export(): void {
        foreach ([$this->student, $this->teacher] as $user) {
            $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        }
        $userlist = new userlist($this->context, 'quizaccess_roomcode');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->student->id, $this->teacher->id], $userlist->get_userids());

        $path = [get_string('pluginname', 'quizaccess_roomcode')];
        provider::export_user_data(new approved_contextlist($this->student, 'quizaccess_roomcode', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data($path);
        $this->assertSame('Camera is broken', $data->entry[0]->reason);
        $this->assertSame('Let in by staff', $data->entry[0]->way);
        $this->assertCount(1, $data->actions);
        $this->assertEquals(3, $data->miss[0]->misses);

        writer::reset();
        provider::export_user_data(new approved_contextlist($this->teacher, 'quizaccess_roomcode', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data($path);
        $this->assertFalse(isset($data->entry));
        $this->assertCount(6, $data->actions);
        $this->assertStringNotContainsString('Camera', json_encode($data));
    }

    /**
     * A student goes: the rows go, and the printed code stays used.
     */
    public function test_delete_student(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->student, 'quizaccess_roomcode', [$this->context->id]));
        foreach (['entry', 'miss', 'seat', 'checked'] as $table) {
            $this->assertSame(0, $DB->count_records("quizaccess_roomcode_$table"), $table);
        }
        $this->assertSame(1, $DB->count_records('quizaccess_roomcode_exempt', ['groupid' => 99]));
        $paper = $DB->get_record('quizaccess_roomcode_paper', []);
        $this->assertEquals([0, 1800000000], [$paper->usedby, $paper->timeused]);
        $this->assertEmpty(provider::get_contexts_for_userid($this->student->id)->get_contextids());
    }

    /**
     * A member of staff goes: what was done for students stays, without the name.
     */
    public function test_delete_staff(): void {
        global $DB;
        provider::delete_data_for_users(new approved_userlist($this->context, 'quizaccess_roomcode', [$this->teacher->id]));
        $this->assertEquals(0, $DB->get_field('quizaccess_roomcode_entry', 'createdby', []));
        $this->assertSame(2, $DB->count_records('quizaccess_roomcode_exempt'));
        $this->assertEmpty(provider::get_contexts_for_userid($this->teacher->id)->get_contextids());
    }

    /**
     * Everybody goes: rooms and groups stay.
     */
    public function test_delete_all(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $userlist = new userlist($this->context, 'quizaccess_roomcode');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
        $this->assertSame(1, $DB->count_records('quizaccess_roomcode_room'));
        $this->assertSame(1, $DB->count_records('quizaccess_roomcode_exempt'));
    }
}
