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
 * Tests of the way through web services.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use mod_quiz_external;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\gate;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/door_testcase.php');
require_once($CFG->dirroot . '/mod/quiz/classes/external.php');

/**
 * Scripts and the app cannot start without an entry, and they get a text that says what to do.
 */
#[CoversClass(gate::class)]
#[CoversClass(\quizaccess_roomcode::class)]
final class webservice_test extends door_testcase {
    /**
     * Without an entry there is no attempt, with one there is.
     */
    public function test_start(): void {
        global $DB;
        $room = $this->open_door();
        $this->setUser($this->student);
        $refusal = get_string('browserfirst', 'quizaccess_roomcode');
        $this->assertSame($refusal, $this->gate()->refuse_without_form(time()));
        try {
            mod_quiz_external::start_attempt($this->quiz->id);
            $this->fail('An attempt began without a code.');
        } catch (\moodle_exception $e) {
            $this->assertSame(0, $DB->count_records('quiz_attempts'));
        }

        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $this->assertNull($this->gate()->refuse_without_form(time()));
        $result = mod_quiz_external::start_attempt($this->quiz->id);
        $this->assertSame([], $result['warnings']);
        $attemptid = $result['attempt']->id;
        $this->assertNull($this->gate()->refuse_without_form(time()));
        $this->assertCount(1, mod_quiz_external::get_attempt_data($attemptid, 0)['questions']);

        // Somebody whose time is over can still hand in, and after that a new attempt needs a new code.
        $DB->set_field('quiz_attempts', 'state', 'overdue', ['id' => $attemptid]);
        $this->assertNull($this->gate()->refuse_without_form(time()));
        $this->finish_attempt($attemptid);
        $this->assertSame($refusal, $this->gate()->refuse_without_form(time()));
    }
}
