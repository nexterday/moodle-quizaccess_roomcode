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
 * Shared set-up of the unit tests.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_roomcode\local\code;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

/**
 * A physics course with a quiz that asks for the code.
 */
abstract class door_testcase extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass Quiz. */
    protected \stdClass $quiz;

    /** @var \stdClass Student. */
    protected \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = self::getDataGenerator()->create_course(['fullname' => 'Mechanics A & B']);
        $this->quiz = $this->make_quiz();
        $this->student = self::getDataGenerator()->create_and_enrol($this->course);
    }

    /**
     * Makes a quiz with one question.
     *
     * @param array $settings of the quiz and of the rule
     * @return \stdClass
     */
    protected function make_quiz(array $settings = []): \stdClass {
        $generator = self::getDataGenerator();
        $quiz = $generator->get_plugin_generator('mod_quiz')->create_instance($settings + [
            'course' => $this->course->id,
            'roomcode_enabled' => 1,
            'grade' => 10,
            'sumgrades' => 1,
        ]);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        quiz_add_quiz_question($questions->create_question('truefalse', null, ['category' => $category->id])->id, $quiz);
        return $quiz;
    }

    /**
     * Opens the door of the first room.
     *
     * @param int $minutes
     * @return \stdClass room
     */
    protected function open_door(int $minutes = 0): \stdClass {
        $rooms = rooms::all($this->quiz->id);
        return rooms::open(reset($rooms), $minutes, 2, time());
    }

    /**
     * The door of the test quiz for a person.
     *
     * @param \stdClass|null $user the student if empty
     * @return gate
     */
    protected function gate(?\stdClass $user = null): gate {
        $userid = (int)($user ?? $this->student)->id;
        return new gate(quiz_settings::create($this->quiz->id, $userid)->get_quiz(), $userid);
    }

    /**
     * The code a room shows at a moment.
     *
     * @param \stdClass $room
     * @param int $time
     * @return string
     */
    protected function code(\stdClass $room, int $time): string {
        global $DB;
        $settings = settings::load($room->quizid);
        $count = $DB->count_records(rooms::TABLE, ['quizid' => $room->quizid]);
        return code::at($room, code::step($time, $settings->period), settings::length($settings, $count));
    }

    /**
     * A code that is certainly wrong: no room shows it now or showed it just before.
     *
     * @param int $time
     * @return string
     */
    protected function wrong_code(int $time): string {
        $shown = [];
        foreach (rooms::all($this->quiz->id) as $room) {
            $shown[] = $this->code($room, $time);
            $shown[] = $this->code($room, $time - settings::load($room->quizid)->period);
        }
        for ($number = 111111; in_array((string)$number, $shown); $number++) {
            continue;
        }
        return (string)$number;
    }

    /**
     * Starts an attempt of the current user, past the form.
     *
     * @return \stdClass
     */
    protected function start_attempt(): \stdClass {
        global $USER;
        $quizobj = quiz_settings::create($this->quiz->id, $USER->id);
        $number = count(quiz_get_user_attempts($this->quiz->id, $USER->id, 'all', true)) + 1;
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, $number, false, time(), false, $USER->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, $number, time());
        return quiz_attempt_save_started($quizobj, $quba, $attempt);
    }

    /**
     * Hands in an attempt.
     *
     * @param int $attemptid
     */
    protected function finish_attempt(int $attemptid): void {
        global $DB;
        $DB->set_field('quiz_attempts', 'state', quiz_attempt::FINISHED, ['id' => $attemptid]);
    }
}
