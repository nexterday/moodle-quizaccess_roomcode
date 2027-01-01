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
 * Tests of the rule inside of the quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\gate;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * The quiz asks the rule at the right moments, and no way leads around it.
 */
#[CoversClass(\quizaccess_roomcode::class)]
#[CoversClass(hook_callbacks::class)]
final class rule_test extends door_testcase {
    /**
     * The access manager of the quiz for the current user.
     *
     * @return \mod_quiz\access_manager
     */
    private function manager(): \mod_quiz\access_manager {
        global $USER;
        return quiz_settings::create($this->quiz->id, $USER->id)->get_access_manager(time());
    }

    /**
     * The start form is refused and passed.
     */
    public function test_start_form(): void {
        $room = $this->open_door();
        $this->setUser($this->student);
        $this->assertTrue($this->manager()->is_preflight_check_required(null));
        $errors = $this->manager()->validate_preflight_check(['roomcode_code' => ''], [], null);
        $this->assertSame(['roomcode_code' => get_string('entercode', 'quizaccess_roomcode')], $errors);
        $errors = $this->manager()->validate_preflight_check(['roomcode_code' => ['1']], [], null);
        $this->assertArrayHasKey('roomcode_code', $errors);
        $code = $this->code($room, time());
        $this->assertSame([], $this->manager()->validate_preflight_check(['roomcode_code' => $code], [], null));
        $this->assertFalse($this->manager()->is_preflight_check_required(null));
        $this->assertSame([], $this->manager()->prevent_access());
    }

    /**
     * Staff can preview without a code.
     */
    public function test_preview(): void {
        $teacher = self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertFalse($this->manager()->is_preflight_check_required(null));
    }

    /**
     * An attempt that was prepared before the opening still needs a code, and takes its entry when it begins.
     */
    public function test_prepared_attempt(): void {
        global $DB;
        $quizobj = quiz_settings::create($this->quiz->id, $this->student->id);
        $this->setUser($this->student);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour('deferredfeedback');
        $attempt = quiz_create_attempt($quizobj, 1, false, time(), false, $this->student->id);
        $attempt = quiz_start_new_attempt($quizobj, $quba, $attempt, 1, time());
        $prepared = quiz_attempt_save_not_started($quba, $attempt);
        $this->assertSame('notstarted', $DB->get_field('quiz_attempts', 'state', ['id' => $prepared->id]));
        $this->assertSame(0, $DB->count_records(gate::TABLE));
        $this->assertTrue($this->manager()->is_preflight_check_required($prepared->id));

        $room = $this->open_door();
        $this->assertSame([], $this->manager()->validate_preflight_check(
            ['roomcode_code' => $this->code($room, time())],
            [],
            $prepared->id
        ));
        $this->assertFalse($this->manager()->is_preflight_check_required($prepared->id));
        quiz_attempt_save_started($quizobj, $quba, $prepared);
        $this->assertEquals($prepared->id, $DB->get_field(gate::TABLE, 'attemptid', []));
        $this->assertFalse($this->manager()->is_preflight_check_required($prepared->id));
    }
}
