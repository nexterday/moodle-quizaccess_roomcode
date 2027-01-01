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
 * Tests of the wall and its web services.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\external\get_wall;
use quizaccess_roomcode\external\set_door;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\code;
use quizaccess_roomcode\local\people;
use quizaccess_roomcode\local\qr;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;
use quizaccess_roomcode\local\wall;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * Who sees a wall, and what is on it.
 */
#[CoversClass(wall::class)]
#[CoversClass(access::class)]
#[CoversClass(people::class)]
#[CoversClass(qr::class)]
#[CoversClass(get_wall::class)]
#[CoversClass(set_door::class)]
final class wall_test extends door_testcase {
    /**
     * Calls a web service as the page does, with a check of the answer.
     *
     * @param string $class
     * @param array $arguments
     * @return array
     */
    private function call(string $class, array $arguments): array {
        return external_api::clean_returnvalue($class::execute_returns(), $class::execute(...$arguments));
    }

    /**
     * The codes on the wall are those that open the quiz, without holes, and no key is among them.
     */
    public function test_codes(): void {
        $room = $this->open_door();
        $answer = $this->call(get_wall::class, [$this->quiz->cmid, $room->id]);
        $this->assertTrue($answer['open']);
        $this->assertCount(5, $answer['codes']);
        $this->assertLessThanOrEqual($answer['now'], $answer['codes'][0]['from']);
        foreach ($answer['codes'] as $i => $code) {
            $this->assertSame($answer['codes'][0]['from'] + 30 * $i, $code['from']);
            $digits = str_replace(' ', '', $code['digits']);
            $this->assertSame(0, code::age($room, $digits, $code['from'], 30, 6));
            $this->assertGreaterThan(20, $code['size']);
        }
        $this->assertNull($this->gate()->enter($answer['codes'][0]['digits'], time()));
        $this->assertStringNotContainsString($room->secret, json_encode($answer));

        // The next question sends only what is new, unless the settings have changed.
        $last = $answer['codes'][4]['from'];
        // One may be new, if the code changes while this test runs.
        $new = $this->call(get_wall::class, [$this->quiz->cmid, $room->id, $last, $answer['key']])['codes'];
        $this->assertContains(array_column($new, 'from'), [[], [$last + 30]]);
        settings::save($this->quiz->id, ['codelength' => 8]);
        $changed = $this->call(get_wall::class, [$this->quiz->cmid, $room->id, $last, $answer['key']]);
        $this->assertCount(5, $changed['codes']);
        $this->assertNotSame($answer['key'], $changed['key']);
    }

    /**
     * Only QR code, only digits.
     */
    public function test_display(): void {
        $room = $this->open_door();
        settings::save($this->quiz->id, ['display' => settings::QR]);
        $code = $this->call(get_wall::class, [$this->quiz->cmid, $room->id])['codes'][0];
        $this->assertSame('', $code['digits']);
        $this->assertNotSame('', $code['path']);
        settings::save($this->quiz->id, ['display' => settings::DIGITS]);
        $code = $this->call(get_wall::class, [$this->quiz->cmid, $room->id])['codes'][0];
        $this->assertMatchesRegularExpression('/^\d{3} \d{3}$/', $code['digits']);
        $this->assertSame(['', 0], [$code['path'], $code['size']]);
        $this->assertSame(['1234', '1234 5678'], [wall::spaced('1234'), wall::spaced('12345678')]);
    }

    /**
     * The drawing begins and ends with the corner marks every scanner looks for. The rest differs from call to call, because
     * the library picks one of several patterns by chance.
     */
    public function test_qr(): void {
        [$size, $path] = qr::draw('https://example.com/?r=1&c=123456');
        $this->assertGreaterThanOrEqual(25, $size);
        $this->assertMatchesRegularExpression('/^(M\d+ \d+h\d+v1h-\d+z)+$/', $path);
        foreach (['M0 0h7v1h-7z', 'M' . ($size - 7) . ' 0h7v1h-7z', 'M0 ' . ($size - 7) . 'h7v1h-7z'] as $corner) {
            $this->assertStringContainsString($corner, $path);
        }
    }

    /**
     * The door is opened and closed, each once in the log, and a closed door shows no code.
     */
    public function test_door(): void {
        $rooms = rooms::all($this->quiz->id);
        $room = reset($rooms);
        $answer = $this->call(get_wall::class, [$this->quiz->cmid, $room->id]);
        $this->assertSame([false, true, []], [$answer['open'], $answer['waiting'], $answer['codes']]);

        settings::save($this->quiz->id, ['doorminutes' => 1]);
        $sink = $this->redirectEvents();
        $this->assertTrue($this->call(set_door::class, [$this->quiz->cmid, $room->id, true])['open']);
        $this->assertTrue($this->call(set_door::class, [$this->quiz->cmid, $room->id, true])['open']);
        $answer = $this->call(get_wall::class, [$this->quiz->cmid, $room->id]);
        $this->assertStringContainsString('closes at', $answer['closes']);
        // The door closes in a minute, so there are no codes for later.
        $this->assertLessThan(time() + 61, end($answer['codes'])['from']);
        $this->assertFalse($this->call(set_door::class, [$this->quiz->cmid, $room->id, false])['open']);
        $answer = $this->call(get_wall::class, [$this->quiz->cmid, $room->id]);
        $this->assertSame([false, false, []], [$answer['open'], $answer['waiting'], $answer['codes']]);
        $events = array_map(fn($event) => $event->eventname, $sink->get_events());
        $this->assertSame(['\\' . event\room_opened::class, '\\' . event\room_closed::class], $events);
        foreach ($sink->get_events() as $event) {
            $this->assertStringContainsString("room with id '$room->id'", $event->get_description());
            $this->assertNotEmpty($event->get_url());
        }
    }

    /**
     * A student gets neither the codes nor the door.
     */
    public function test_student(): void {
        $room = $this->open_door();
        $this->setUser($this->student);
        foreach ([[get_wall::class, []], [set_door::class, [true]]] as [$class, $more]) {
            try {
                $class::execute($this->quiz->cmid, $room->id, ...$more);
                $this->fail("$class answered a student.");
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }

    /**
     * The texts for the wall come in its own language, and the person keeps theirs.
     */
    public function test_language(): void {
        global $SESSION;
        $room = $this->open_door();
        $SESSION->forcelang = '';
        $answer = $this->call(get_wall::class, [$this->quiz->cmid, $room->id, 0, '', 'en']);
        $this->assertTrue($answer['open']);
        $this->assertSame('', $SESSION->forcelang);
    }

    /**
     * The room of another quiz cannot be reached through a quiz the person may look after.
     */
    public function test_room_of_other_quiz(): void {
        $this->open_door();
        $rooms = rooms::all($this->make_quiz()->id);
        $this->expectExceptionMessage(get_string('nosuchroom', 'quizaccess_roomcode'));
        get_wall::execute($this->quiz->cmid, reset($rooms)->id);
    }

    /**
     * A quiz without the rule has no wall.
     */
    public function test_not_enabled(): void {
        $quiz = $this->make_quiz(['roomcode_enabled' => 0]);
        $this->expectExceptionMessage(get_string('notenabled', 'quizaccess_roomcode'));
        new access($quiz->cmid, 'viewreport');
    }

    /**
     * Separate groups: own rooms and own people only, and in no group means nobody.
     */
    public function test_groups(): void {
        global $DB;
        $generator = self::getDataGenerator();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        [$first, $second] = [$generator->create_group(['courseid' => $this->course->id]),
            $generator->create_group(['courseid' => $this->course->id])];
        $one = rooms::create($this->quiz->id, 'One', $first->id);
        $two = rooms::create($this->quiz->id, 'Two', $second->id);
        $all = rooms::create($this->quiz->id, 'All');
        $people = [];
        foreach ([$first, $first, $second] as $i => $group) {
            $people[$i] = $generator->create_and_enrol($this->course);
            groups_add_member($group, $people[$i]);
        }
        $room = rooms::open(rooms::all($this->quiz->id)[$one], 0, 2, time());
        $this->assertNull($this->gate($people[0])->enter($this->code($room, time()), time()));

        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        groups_add_member($first, $tutor);
        $this->setUser($tutor);
        $access = new access($this->quiz->cmid, 'viewreport');
        $this->assertEquals([$one, $all], array_keys($access->visible_rooms()));
        $this->assertSame([1, 2], people::count($access, $access->room($one)));
        $expected = array_map(fn($user) => $user->roomid, people::expected($access));
        $this->assertEquals([$people[0]->id => $one, $people[1]->id => $one], $expected);
        try {
            $access->room($two);
            $this->fail('A room of another group was shown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nosuchroom', $e->errorcode);
        }

        $lost = $generator->create_and_enrol($this->course, 'teacher');
        $this->setUser($lost);
        $access = new access($this->quiz->cmid, 'viewreport');
        $this->assertSame([[], []], [$access->visible_rooms(), people::expected($access)]);

        // The lecturer sees everybody; who has no group belongs into the room for all.
        $this->setAdminUser();
        $access = new access($this->quiz->cmid, 'viewreport');
        $expected = people::expected($access);
        $this->assertSame($all, $expected[$this->student->id]->roomid);
        $this->assertSame($two, $expected[$people[2]->id]->roomid);
        // A seat counts more than a group.
        $seat = ['quizid' => $this->quiz->id, 'roomid' => $all, 'userid' => $people[2]->id];
        $DB->insert_record('quizaccess_roomcode_seat', $seat);
        $this->assertSame($all, people::expected($access)[$people[2]->id]->roomid);
    }
}
