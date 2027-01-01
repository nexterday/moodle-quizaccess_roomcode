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
 * Tests of scanning, of the waiting computer and of letting in by hand.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\external\get_status;
use quizaccess_roomcode\form\letin_form;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\arrival;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\people;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * The ways in that do not use the field of the start form.
 */
#[CoversClass(arrival::class)]
#[CoversClass(gate::class)]
#[CoversClass(get_status::class)]
#[CoversClass(letin_form::class)]
#[CoversClass(people::class)]
final class scan_test extends door_testcase {
    /**
     * The first request counts, for five minutes and for this code only.
     */
    public function test_arrival(): void {
        $this->assertSame(1000, arrival::note(1, '123456', 1000));
        $this->assertSame(1000, arrival::note(1, '123456', 1000 + arrival::LASTS));
        $this->assertSame(1301, arrival::note(1, '123456', 1001 + arrival::LASTS));
        $this->assertSame(1310, arrival::note(1, '999999', 1310));
        $this->assertSame(1320, arrival::note(1, '123456', 1320));
        arrival::forget();
        $this->assertSame(1330, arrival::note(1, '123456', 1330));
    }

    /**
     * A scanned code is judged by the moment of the scan, and the entry lasts from now on.
     */
    public function test_scan_before_login(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        $DB->set_field(rooms::TABLE, 'timeopened', $now - HOURSECS);
        $code = $this->code($room, $now - 200);
        $this->assertNotNull($this->gate()->enter($code, $now));
        $this->assertNull($this->gate()->enter($code, $now, gate::SCANNED, $now - 200));
        $entry = $DB->get_record(gate::TABLE, []);
        $this->assertEquals([gate::SCANNED, $now], [$entry->way, $entry->timecreated]);
        // A door that was closed by hand in the meantime stays closed.
        $other = self::getDataGenerator()->create_and_enrol($this->course);
        rooms::close($room);
        $this->assertNotNull($this->gate($other)->enter($code, $now, gate::SCANNED, $now - 200));
    }

    /**
     * The computer learns that its person is in, and the phone learns that a computer waits.
     */
    public function test_status(): void {
        $room = $this->open_door();
        $this->setUser($this->student);
        $ask = fn() => external_api::clean_returnvalue(
            get_status::execute_returns(),
            get_status::execute($this->quiz->cmid)
        )['in'];
        $this->assertFalse($this->gate()->waits_elsewhere());
        $this->assertFalse($ask());
        $this->assertTrue($this->gate()->waits_elsewhere());
        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $this->assertFalse($this->gate($other)->waits_elsewhere());
        $this->assertNull($this->gate($other)->enter($this->code($room, time()), time()));
        $this->assertFalse($ask());
        $this->assertNull($this->gate()->enter($this->code($room, time()), time(), gate::SCANNED));
        $this->assertTrue($ask());
        $this->setUser(self::getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        $ask();
    }

    /**
     * Staff let somebody in: no code, more time, and the reason and the name are kept.
     */
    public function test_let_in(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        for ($i = 0; $i < 5; $i++) {
            $this->gate()->enter($this->wrong_code($now), $now);
        }
        $sink = $this->redirectEvents();
        $this->gate()->let_in($room->id, 2, 'Late: train', $now);
        $this->gate()->let_in($room->id, 2, str_repeat('ü', 300), $now);
        $entry = $DB->get_record(gate::TABLE, []);
        $this->assertEquals([gate::BYHAND, 2, 255], [$entry->way, $entry->createdby, \core_text::strlen($entry->reason)]);
        $this->assertTrue($this->gate()->is_in($now + gate::FREE_BYHAND - 1));
        $this->assertFalse($this->gate()->is_in($now + gate::FREE_BYHAND));
        $event = $sink->get_events()[0];
        $this->assertInstanceOf(event\student_entered::class, $event);
        $this->assertEquals($this->student->id, $event->relateduserid);
        $this->assertStringContainsString('way: 4', $event->get_description());
        $this->assertSame(0, $DB->count_records('quizaccess_roomcode_miss'));
    }

    /**
     * After a scan a running attempt goes on in the new session.
     */
    public function test_resume_running(): void {
        global $SESSION;
        settings::save($this->quiz->id, ['askagain' => 1]);
        $room = $this->open_door();
        $this->setUser($this->student);
        $this->gate()->resume_running(time());
        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $attempt = $this->start_attempt();
        unset($SESSION->quizaccess_roomcode);
        $this->assertNull($this->gate()->enter($this->code($room, time()), time(), gate::SCANNED));
        $this->gate()->resume_running(time());
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));
    }

    /**
     * The form takes only people of the list, and asks for a note where the reason says nothing.
     */
    public function test_form(): void {
        global $DB;
        $DB->set_field('user', 'idnumber', '27-001', ['id' => $this->student->id]);
        $access = new access($this->quiz->cmid, 'exempt');
        $people = people::labels(people::expected($access, people::name_fields()), $access);
        $this->assertSame([(int)$this->student->id], array_keys($people));
        $this->assertStringNotContainsString('27-001', reset($people));
        set_config('showuseridentity', 'idnumber,email');
        $people = people::labels(people::expected($access, people::name_fields()), $access);
        $this->assertStringContainsString('27-001', reset($people));

        $form = new letin_form(null, ['people' => $people, 'rooms' => [1 => 'HG E 7'], 'room' => 1]);
        $good = ['userid' => $this->student->id, 'roomid' => 1, 'reason' => 'late', 'note' => ''];
        $this->assertSame([], $form->validation($good, []));
        $this->assertArrayHasKey('userid', $form->validation(['userid' => 2] + $good, []));
        $this->assertArrayHasKey('reason', $form->validation(['reason' => 'x'] + $good, []));
        $this->assertArrayHasKey('note', $form->validation(['reason' => 'other'] + $good, []));
        $this->assertSame('Comes late', letin_form::reason((object)$good));
        $this->assertSame('Comes late: train', letin_form::reason((object)(['note' => ' train '] + $good)));
        $this->assertSame('Broken lamp', letin_form::reason((object)(['reason' => 'other', 'note' => 'Broken lamp'] + $good)));
    }
}
