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
 * Tests of the list of entries and of the identity check.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use core_external\external_api;
use core_reportbuilder\system_report_factory;
use core_reportbuilder\table\system_report_table;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\external\set_checked;
use quizaccess_roomcode\form\letin_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\identity;
use quizaccess_roomcode\local\roster;
use quizaccess_roomcode\local\settings;
use quizaccess_roomcode\reportbuilder\local\entities\entry;
use quizaccess_roomcode\reportbuilder\local\systemreports\entries;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * What staff see afterwards, and the tick beside a name.
 */
#[CoversClass(entries::class)]
#[CoversClass(entry::class)]
#[CoversClass(identity::class)]
#[CoversClass(roster::class)]
#[CoversClass(set_checked::class)]
final class lists_test extends door_testcase {
    /**
     * Rows of the list for the current user.
     *
     * @return array[]
     */
    private function rows(): array {
        global $PAGE;
        $PAGE->set_url('/');
        $report = system_report_factory::create(entries::class, \context_module::instance($this->quiz->cmid));
        $table = system_report_table::create($report->get_report_persistent()->get('id'), []);
        $table->define_baseurl($PAGE->url);
        $table->setup();
        $table->query_db(0, false);
        $rows = [];
        foreach ($table->rawdata as $record) {
            $rows[] = array_values($table->format_row($record));
        }
        $table->close_recordset();
        return $rows;
    }

    /**
     * The list names person, room, way, reason and staff, and only entries of this quiz.
     */
    public function test_list(): void {
        $room = $this->open_door();
        $this->gate()->let_in($room->id, get_admin()->id, 'Lamp <b>broken</b> & dark', time());
        $quiz = $this->quiz;
        $this->quiz = $this->make_quiz();
        $this->gate()->enter($this->code($this->open_door(), time()), time());
        $this->quiz = $quiz;
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $text = implode('|', $rows[0]);
        $this->assertStringContainsString(fullname($this->student), $text);
        $this->assertStringContainsString('Let in by staff', $text);
        $this->assertStringContainsString('Lamp &lt;b&gt;broken&lt;/b&gt; &amp; dark', $text);
        $this->assertStringContainsString(fullname(get_admin()), $text);
    }

    /**
     * Staff read about the people of their groups, and about nobody without a group.
     */
    public function test_list_groups(): void {
        global $DB;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $generator = self::getDataGenerator();
        $other = $generator->create_and_enrol($this->course);
        $staff = $generator->create_and_enrol($this->course, 'teacher');
        $lost = $generator->create_and_enrol($this->course, 'teacher');
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $this->student);
        groups_add_member($group, $staff);
        $room = $this->open_door();
        foreach ([$this->student, $other] as $user) {
            $this->assertNull($this->gate($user)->enter($this->code($room, time()), time()));
        }
        $this->assertCount(2, $this->rows());
        $this->setUser($staff);
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertStringContainsString(fullname($this->student), implode('|', $rows[0]));
        $this->setUser($lost);
        $this->assertCount(0, $this->rows());
        $this->setUser($this->student);
        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $this->rows();
    }

    /**
     * A reason that looks like a formula becomes plain text.
     */
    public function test_reason_without_formula(): void {
        $data = (object)['reason' => 'other', 'note' => ' =HYPERLINK("http://x")'];
        $this->assertSame('HYPERLINK("http://x")', letin_form::reason($data));
    }

    /**
     * The tick: only for people of this quiz, only if it is switched on, and logged once.
     */
    public function test_identity(): void {
        global $DB;
        $this->assertFalse(roster::state(new access($this->quiz->cmid, 'viewreport'), 0, time())['identity']);
        settings::save($this->quiz->id, ['identity' => 1]);
        $room = $this->open_door();
        $this->gate()->enter($this->code($room, time()), time());
        $state = fn() => roster::state(new access($this->quiz->cmid, 'viewreport'), 0, time());
        $before = $state();
        $this->assertSame(1, $before['unchecked']);
        $this->assertStringContainsString('/u/f1', $before['people'][0]['picture']);

        $sink = $this->redirectEvents();
        $tick = fn(bool $checked, int $userid) => external_api::clean_returnvalue(
            set_checked::execute_returns(),
            set_checked::execute($this->quiz->cmid, $userid, $checked)
        );
        $this->assertSame(['checked' => true], $tick(true, $this->student->id));
        $tick(true, $this->student->id);
        $this->assertCount(1, $sink->get_events());
        $this->assertStringContainsString('checked the identity', $sink->get_events()[0]->get_description());
        $this->assertSame(0, $state()['unchecked']);
        $this->assertTrue($state()['people'][0]['checked']);
        $tick(false, $this->student->id);
        $this->assertSame(0, $DB->count_records(identity::TABLE));

        $outsider = self::getDataGenerator()->create_user();
        try {
            $tick(true, $outsider->id);
            $this->fail('Somebody from outside was ticked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('choosestudent', $e->errorcode);
        }
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        $tick(true, $this->student->id);
    }

    /**
     * The pictures of many people cost no question each.
     */
    public function test_pictures_in_one_go(): void {
        global $DB;
        settings::save($this->quiz->id, ['identity' => 1]);
        $cost = function () use ($DB): int {
            \context_helper::reset_caches();
            $access = new access($this->quiz->cmid, 'viewreport');
            $before = $DB->perf_get_reads();
            roster::state($access, 0, time());
            return $DB->perf_get_reads() - $before;
        };
        $cost();
        $few = $cost();
        for ($i = 0; $i < 20; $i++) {
            $user = self::getDataGenerator()->create_and_enrol($this->course);
            $DB->set_field('user', 'picture', 1, ['id' => $user->id]);
        }
        $this->assertLessThanOrEqual($few + 2, $cost());
    }
}
