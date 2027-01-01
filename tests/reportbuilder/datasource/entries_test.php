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
 * Tests of the report source.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\reportbuilder\datasource;

use core_reportbuilder\tests\core_reportbuilder_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\reportbuilder\local\entities\entry;

/**
 * Own reports over all quizzes.
 */
#[CoversClass(entries::class)]
#[CoversClass(entry::class)]
final class entries_test extends core_reportbuilder_testcase {
    /**
     * Makes one entry.
     *
     * @return \stdClass student
     */
    private function entry(): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Mechanics']);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'roomcode_enabled' => 1]);
        $student = $generator->create_and_enrol($course);
        $rooms = rooms::all($quiz->id);
        $quiz = \mod_quiz\quiz_settings::create($quiz->id, $student->id)->get_quiz();
        (new gate($quiz, $student->id))->let_in(array_key_first($rooms), 2, 'Late', time());
        return $student;
    }

    /**
     * The report as it is after creation.
     */
    public function test_default(): void {
        $student = $this->entry();
        $report = self::getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Entries', 'source' => entries::class, 'default' => 1]);
        $content = $this->get_custom_report_content($report->get('id'));
        $this->assertCount(1, $content);
        [$course, $person, , $room, $way] = array_values($content[0]);
        $this->assertSame(['Mechanics', fullname($student), '', 'Let in by staff'], [$course, $person, $room, $way]);
    }

    /**
     * Each column, each way to sum up and each condition works on this database.
     */
    public function test_everything_once(): void {
        $this->entry();
        $this->datasource_stress_test_columns(entries::class);
        $this->datasource_stress_test_columns_aggregation(entries::class);
        $this->datasource_stress_test_conditions(entries::class, 'entry:timecreated');
    }
}
