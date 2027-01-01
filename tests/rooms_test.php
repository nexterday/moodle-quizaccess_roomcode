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
 * Tests of several rooms, paper codes, exceptions and the staff view.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\external\get_roster;
use quizaccess_roomcode\hook\collect_rooms;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\exemptions;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\local\papers;
use quizaccess_roomcode\local\people;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\roster;
use quizaccess_roomcode\local\seats;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * Three rooms, each with its own people.
 */
#[CoversClass(access::class)]
#[CoversClass(collect_rooms::class)]
#[CoversClass(exemptions::class)]
#[CoversClass(gate::class)]
#[CoversClass(get_roster::class)]
#[CoversClass(page::class)]
#[CoversClass(papers::class)]
#[CoversClass(people::class)]
#[CoversClass(rooms::class)]
#[CoversClass(roster::class)]
#[CoversClass(seats::class)]
final class rooms_test extends door_testcase {
    /** @var string[] Rooms the other system reports: name by external id. */
    private static array $rooms = [];

    /** @var string[] People the other system reports: external id by user id. */
    private static array $sits = [];

    /**
     * Plays the other system.
     *
     * @param collect_rooms $hook
     */
    public static function report_rooms(collect_rooms $hook): void {
        foreach (self::$rooms as $id => $name) {
            $hook->add_room($id, $name);
        }
        foreach (self::$sits as $userid => $id) {
            $hook->add_person($id, $userid);
        }
    }

    /**
     * The rights of the current user.
     *
     * @return access
     */
    private function access(): access {
        return new access($this->quiz->cmid, 'viewreport');
    }

    /**
     * Makes a group with people.
     *
     * @param string $name
     * @param \stdClass[] $users
     * @return int id
     */
    private function group(string $name, array $users = []): int {
        $group = self::getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => $name]);
        foreach ($users as $user) {
            groups_add_member($group, $user);
        }
        return (int)$group->id;
    }

    /**
     * Rooms of the quiz as name => group.
     *
     * @return array
     */
    private function names(): array {
        return array_column(rooms::all($this->quiz->id), 'groupid', 'name');
    }

    /**
     * Rooms from groups: once each, and the nameless room goes if nobody used it.
     */
    public function test_rooms_from_groups(): void {
        global $DB;
        $one = $this->group('HG E 7 & 8', [$this->student]);
        $two = $this->group('<b>HG</b> F 30');
        $groups = [$one => 'x', $two => 'y'];
        $this->assertSame(2, rooms::from_groups(rooms::all($this->quiz->id), $groups));
        $this->assertEquals(['HG E 7 & 8' => $one, 'HG F 30' => $two], $this->names());
        $this->assertSame(0, rooms::from_groups(rooms::all($this->quiz->id), $groups));
        $this->assertSame(2, $DB->count_records(rooms::TABLE));
    }

    /**
     * What may be deleted and what stays.
     */
    public function test_add_and_delete(): void {
        $first = $this->open_door();
        $this->assertSame(get_string('lastroom', 'quizaccess_roomcode'), rooms::delete($first));
        rooms::add(rooms::all($this->quiz->id), 'HG E 7', 0);
        $this->assertEquals(['First room' => 0, 'HG E 7' => 0], $this->names());
        $this->assertSame(get_string('roomisopen', 'quizaccess_roomcode'), rooms::delete($first));
        $this->assertNull($this->gate()->enter($this->code($first, time()), time()));
        rooms::close($first);
        $this->assertSame(get_string('roomhasentries', 'quizaccess_roomcode'), rooms::delete($first));
        $rooms = rooms::all($this->quiz->id);
        $second = end($rooms);
        papers::make($this->access(), $second, 2);
        $this->assertSame(get_string('roomhaspapers', 'quizaccess_roomcode'), rooms::delete($second));
        papers::void($second);
        $this->assertNull(rooms::delete($second));
        $this->assertSame(0, array_sum(array_column(papers::counts($this->quiz->id), 'made')));
        rooms::change($first, 'ML D 28', 0);
        $this->assertEquals(['ML D 28' => 0], $this->names());
    }

    /**
     * A paper code: one person, one time, own room, open door.
     */
    public function test_papers(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        $sink = $this->redirectEvents();
        [$one, $two] = papers::make($this->access(), $room, 2);
        $this->assertMatchesRegularExpression('/^\d{5} \d{5}$/', $one);
        $event = $sink->get_events()[0];
        $plain = str_replace(' ', '', $one);
        $this->assertStringNotContainsString($plain, json_encode($event->get_data()) . $event->get_description());
        $this->assertStringNotContainsString($plain, json_encode($DB->get_records(papers::TABLE)));

        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $this->assertNull($this->gate()->enter($one, $now));
        $this->assertEquals(gate::PAPER, $DB->get_field(gate::TABLE, 'way', ['userid' => $this->student->id]));
        $this->assertSame(get_string('paperused', 'quizaccess_roomcode'), $this->gate($other)->enter($one, $now));
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_miss'));
        $this->assertSame(get_string('wrongcode', 'quizaccess_roomcode'), $this->gate($other)->enter('0000000000', $now));
        $this->assertSame(1, $DB->count_records('quizaccess_roomcode_miss'));

        rooms::close($room);
        $this->assertSame(get_string('doorclosed', 'quizaccess_roomcode'), $this->gate($other)->enter($two, $now));
        $count = papers::counts($this->quiz->id)[$room->id];
        $this->assertEquals([2, 1], [$count->made, $count->used]);
        papers::void($room);
        rooms::open($room, 0, 2, $now);
        $this->assertSame(get_string('wrongcode', 'quizaccess_roomcode'), $this->gate($other)->enter($two, $now));
        $this->assertFalse(papers::take(0, (int)$other->id, $now));
    }

    /**
     * A paper code of another room or another quiz.
     */
    public function test_papers_elsewhere(): void {
        $one = $this->group('HG E 7', [$this->student]);
        $two = $this->group('HG F 30');
        rooms::from_groups(rooms::all($this->quiz->id), [$one => 'x', $two => 'y']);
        $rooms = array_column(rooms::all($this->quiz->id), null, 'groupid');
        array_map(fn($room) => rooms::open($room, 0, 2, time()), $rooms);
        [$code] = papers::make($this->access(), $rooms[$two], 1);
        $this->assertSame(get_string('otherroom', 'quizaccess_roomcode', 'HG E 7'), $this->gate()->enter($code, time()));
        $quiz = $this->quiz;
        $this->quiz = $this->make_quiz();
        $this->open_door();
        $this->assertSame(get_string('wrongcode', 'quizaccess_roomcode'), $this->gate()->enter($code, time()));
        $this->quiz = $quiz;
        $this->assertEquals(0, papers::counts($quiz->id)[$rooms[$two]->id]->used);
    }

    /**
     * Who needs no code starts without one, and nobody waits for that person.
     */
    public function test_exemptions(): void {
        global $DB;
        $room = $this->open_door();
        $remote = self::getDataGenerator()->create_and_enrol($this->course);
        $group = $this->group('Zurich <online>', [$remote]);
        $sink = $this->redirectEvents();
        exemptions::add($this->access(), 0, $group, 'From home');
        exemptions::add($this->access(), 0, $group, 'From Lausanne');
        exemptions::add($this->access(), (int)$this->student->id, 0, 'Broken laptop');
        $rows = exemptions::all($this->quiz->id);
        $this->assertSame(['Broken laptop', 'From Lausanne'], array_column($rows, 'reason'));
        $this->assertFalse($this->gate($remote)->needs_code(null, time()));
        $this->assertEqualsCanonicalizing([$remote->id, $this->student->id], array_keys(exemptions::userids($this->quiz->id)));
        $this->assertSame([0, 0], people::count($this->access(), $room));
        $state = roster::state($this->access(), 0, time());
        $this->assertSame([0, 0, 2, 2], [$state['missing'], $state['in'], $state['exempt'], $state['all']]);
        $this->assertStringNotContainsString('laptop', json_encode($state));

        $events = $sink->get_events();
        $this->assertCount(3, $events);
        $this->assertStringContainsString("group with id '$group'", $events[0]->get_description());
        $this->assertEquals($this->student->id, $events[2]->relateduserid);
        foreach (array_keys($rows) as $id) {
            exemptions::remove($this->access(), $id);
        }
        $this->assertTrue($this->gate($remote)->needs_code(null, time()));
        // The id of another quiz does nothing.
        exemptions::add($this->access(), (int)$remote->id, 0, 'x');
        $id = $DB->get_field(exemptions::TABLE, 'id', []);
        $quiz = $this->make_quiz();
        exemptions::remove(new access($quiz->cmid, 'manage'), $id);
        $this->assertTrue($DB->record_exists(exemptions::TABLE, ['id' => $id]));
    }

    /**
     * The list for staff.
     */
    public function test_roster(): void {
        global $DB, $PAGE;
        $ann = self::getDataGenerator()->create_and_enrol(
            $this->course,
            'student',
            ['firstname' => 'Ann "Q"', 'lastname' => 'A & B', 'idnumber' => '27-004']
        );
        $room = $this->open_door();
        $now = time();
        $this->gate($ann)->enter($this->code($room, $now), $now, gate::SCANNED);
        $state = roster::state($this->access(), 0, $now);
        $this->assertSame([1, 1, 2, 2], [$state['missing'], $state['in'], $state['all'], $state['expected']]);
        $row = array_column($state['people'], null, 'id')[$ann->id];
        $this->assertSame(['in', '', ''], [$row['state'], $row['number'], $row['room']]);
        $this->assertStringContainsString('has not started yet', $row['text']);
        // Ten minutes later the entry is gone, so the person is missing again, on the wall as well.
        $this->assertSame(2, roster::state($this->access(), 0, $now + gate::FREE)['missing']);
        $DB->set_field(gate::TABLE, 'timeused', $now);
        $this->assertSame(1, roster::state($this->access(), 0, $now + gate::FREE)['in']);

        set_config('showuseridentity', 'idnumber');
        $PAGE->set_url('/');
        $ask = fn($key = '') => external_api::clean_returnvalue(
            get_roster::execute_returns(),
            get_roster::execute($this->quiz->cmid, 0, $key)
        );
        $answer = $ask();
        $this->assertStringContainsString('Ann &quot;Q&quot; A &amp; B', $answer['html']);
        $this->assertStringContainsString('27-004', $answer['html']);
        $this->assertSame('', $ask($answer['key'])['html']);
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        $ask();
    }

    /**
     * Staff with separate groups see their own people, and cannot change what belongs to everybody.
     */
    public function test_roster_groups(): void {
        global $DB;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $staff = self::getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $one = $this->group('HG E 7', [$this->student, $staff]);
        $two = $this->group('HG F 30', [$other]);
        rooms::from_groups(rooms::all($this->quiz->id), [$one => 'x', $two => 'y']);
        $rooms = array_column(rooms::all($this->quiz->id), null, 'groupid');
        $this->access()->require_all_groups();
        $all = roster::state($this->access(), 0, time());
        $this->assertSame(['HG E 7', 'HG F 30'], array_column($all['rooms'], 'name'));
        $this->assertEqualsCanonicalizing(['HG E 7', 'HG F 30'], array_column($all['people'], 'room'));
        $this->assertSame(1, roster::state($this->access(), (int)$rooms[$two]->id, time())['all']);

        $this->setUser($staff);
        $state = roster::state($this->access(), 0, time());
        $this->assertEquals([$this->student->id], array_column($state['people'], 'id'));
        $this->assertSame(['HG E 7'], array_column($state['rooms'], 'name'));
        try {
            get_roster::execute($this->quiz->cmid, (int)$rooms[$two]->id);
            $this->fail('The room of another group was shown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nosuchroom', $e->errorcode);
        }
        $names = array_column(page::links($this->access()->context, ['wall', 'staff', 'letin', 'rooms', 'papers']), 'name');
        $this->assertSame(['Wall', 'Who is in', 'Let somebody in'], $names);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('for people who may see all groups');
        $this->access()->require_all_groups();
    }

    /**
     * Another system reports rooms and people.
     */
    public function test_seats(): void {
        global $DB;
        $this->assertFalse(seats::available());
        $outsider = self::getDataGenerator()->create_user();
        self::$rooms = ['r1' => 'HG E 7', 'r2' => ' ML <i>D</i> 28 '];
        self::$sits = [$this->student->id => 'r2', $outsider->id => 'r1'];
        $files = ['quizaccess_roomcode' => __DIR__ . '/fixtures/hooks.php'];
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance($files));
        $this->assertTrue(seats::available());
        $this->assertSame([2, 1], seats::update($this->access()));
        $this->assertEquals(['HG E 7' => 0, 'ML D 28' => 0], $this->names());
        $rooms = array_column(rooms::all($this->quiz->id), null, 'externalid');
        array_map(fn($room) => rooms::open($room, 0, 2, time()), $rooms);
        $now = time();
        $this->assertSame(
            get_string('otherroom', 'quizaccess_roomcode', 'ML D 28'),
            $this->gate()->enter($this->code($rooms['r1'], $now), $now)
        );
        $this->assertNull($this->gate()->enter($this->code($rooms['r2'], $now), $now));

        // A room that has gone stays as long as somebody came in there; a new name keeps the code.
        array_map(fn($room) => rooms::close($room), $rooms);
        self::$rooms = ['r3' => 'HG F 30', 'r1' => 'HG E 7.1'];
        self::$sits = [];
        $this->assertSame([2, 0], seats::update($this->access()));
        $this->assertEqualsCanonicalizing(['HG E 7.1', 'ML D 28', 'HG F 30'], array_keys($this->names()));
        $this->assertSame($rooms['r1']->secret, $DB->get_field(rooms::TABLE, 'secret', ['externalid' => 'r1']));
        self::$rooms = [];
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('reported no rooms');
        seats::update($this->access());
    }
}
