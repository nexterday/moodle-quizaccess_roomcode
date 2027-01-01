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
 * Tests of the way through the door.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\misses;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * Who gets in, with which code, and for how long.
 */
#[CoversClass(gate::class)]
#[CoversClass(misses::class)]
#[CoversClass(rooms::class)]
#[CoversClass(hook_callbacks::class)]
final class gate_test extends door_testcase {
    /**
     * A right code lets in, also with spaces, and the previous one still counts.
     */
    public function test_right_code(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        $this->assertTrue($this->gate()->needs_code(null, $now));
        $code = $this->code($room, $now);
        $this->assertNull($this->gate()->enter(' ' . substr($code, 0, 3) . ' ' . substr($code, 3) . "\n", $now));
        $this->assertFalse($this->gate()->needs_code(null, $now));
        $entry = $DB->get_record(gate::TABLE, []);
        $this->assertEquals([$this->student->id, $room->id, gate::TYPED, 0], [$entry->userid, $entry->roomid, $entry->way,
            $entry->timeused]);

        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $this->assertTrue($this->gate($other)->needs_code(null, $now));
        $this->assertNull($this->gate($other)->enter($this->code($room, $now - 30), $now));
    }

    /**
     * A second code while the first entry is free does not make a second entry.
     */
    public function test_enter_twice(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        $this->assertNull($this->gate()->enter($this->code($room, $now), $now));
        $this->assertNull($this->gate()->enter('', $now));
        $this->assertSame(1, $DB->count_records(gate::TABLE));
    }

    /**
     * No code counts at a closed door, whether it was never opened, was closed by hand or closed by itself.
     */
    public function test_closed_door(): void {
        $now = time();
        $rooms = rooms::all($this->quiz->id);
        $room = reset($rooms);
        $closed = get_string('doorclosed', 'quizaccess_roomcode');
        $this->assertSame($closed, $this->gate()->enter($this->code($room, $now), $now));

        $room = $this->open_door(10);
        $later = $now + 11 * MINSECS;
        $this->assertSame($closed, $this->gate()->enter($this->code($room, $later), $later));
        // Opening again sets a new closing time, opening an open door does not.
        $room = rooms::open($room, 10, 2, $later);
        $this->assertEquals($later + 10 * MINSECS, rooms::open($room, 10, 2, $later + 60)->timeclose);
        $this->assertNull($this->gate()->enter($this->code($room, $later), $later));

        $other = self::getDataGenerator()->create_and_enrol($this->course);
        rooms::close($room);
        $this->assertSame($closed, $this->gate($other)->enter($this->code($room, $later), $later));
    }

    /**
     * After five wrong codes even the right one has to wait, and the wait ends by itself.
     */
    public function test_wait_after_wrong_codes(): void {
        $room = $this->open_door();
        $now = time();
        $wrong = get_string('wrongcode', 'quizaccess_roomcode');
        for ($try = 1; $try < misses::LIMIT; $try++) {
            $this->assertSame($wrong, $this->gate()->enter($this->wrong_code($now), $now));
        }
        $this->assertSame(get_string('entercode', 'quizaccess_roomcode'), $this->gate()->enter('', $now));
        $this->assertSame(
            get_string('pleasewait', 'quizaccess_roomcode', misses::WAIT),
            $this->gate()->enter($this->wrong_code($now), $now)
        );
        $this->assertSame(
            get_string('pleasewait', 'quizaccess_roomcode', 50),
            $this->gate()->enter($this->code($room, $now), $now + 10)
        );
        // Others are not held up.
        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $this->assertNull($this->gate($other)->enter($this->code($room, $now), $now));

        $later = $now + misses::WAIT;
        $this->assertNull($this->gate()->enter($this->code($room, $later), $later));
        $this->assertSame(0, misses::wait($this->quiz->id, $this->student->id, $later));
    }

    /**
     * Strange input is a wrong code and nothing worse.
     */
    public function test_strange_input(): void {
        $this->open_door();
        $wrong = get_string('wrongcode', 'quizaccess_roomcode');
        $this->assertSame($wrong, $this->gate()->enter(str_repeat('9', 100000), time()));
        $this->assertSame($wrong, $this->gate()->enter("<b>1</b>' OR 1=1", time()));
        $this->assertSame($wrong, $this->gate()->enter("\xff\xfe12", time()));
    }

    /**
     * An entry is free for ten minutes, or from the opening of the quiz on if that comes later.
     */
    public function test_entry_runs_out(): void {
        global $DB;
        $room = $this->open_door();
        $now = time();
        $this->assertNull($this->gate()->enter($this->code($room, $now), $now));
        $this->assertFalse($this->gate()->needs_code(null, $now + gate::FREE - 1));
        $this->assertTrue($this->gate()->needs_code(null, $now + gate::FREE));
        $DB->set_field('quiz', 'timeopen', $now + HOURSECS, ['id' => $this->quiz->id]);
        $this->assertFalse($this->gate()->needs_code(null, $now + HOURSECS + gate::FREE - 1));
        $this->assertTrue($this->gate()->needs_code(null, $now + HOURSECS + gate::FREE));
    }

    /**
     * Each attempt needs an entry of its own, and the entry stays when the attempt is deleted.
     */
    public function test_attempt_takes_entry(): void {
        global $DB;
        $room = $this->open_door();
        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $this->setUser($this->student);
        $attempt = $this->start_attempt();
        $entry = $DB->get_record(gate::TABLE, []);
        $this->assertEquals($attempt->id, $entry->attemptid);
        $this->assertNotEquals(0, $entry->timeused);
        $this->assertTrue($this->gate()->needs_code(null, time()));
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));

        $this->setAdminUser();
        quiz_delete_attempt($attempt->id, $this->quiz);
        $after = $DB->get_record(gate::TABLE, []);
        $this->assertEquals([0, $entry->timeused], [$after->attemptid, $after->timeused]);
        $this->assertTrue($this->gate()->needs_code(null, time()));
    }

    /**
     * With "ask again", a new session of a running attempt needs a new code; handing in late does not.
     */
    public function test_ask_again(): void {
        global $DB, $SESSION;
        settings::save($this->quiz->id, ['askagain' => 1]);
        $room = $this->open_door();
        $this->setUser($this->student);
        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $attempt = $this->start_attempt();
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));

        unset($SESSION->quizaccess_roomcode);
        $this->assertTrue($this->gate()->needs_code($attempt->id, time()));
        $DB->set_field('quiz_attempts', 'state', 'overdue', ['id' => $attempt->id]);
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));
        $DB->set_field('quiz_attempts', 'state', 'inprogress', ['id' => $attempt->id]);

        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        $this->gate()->resume($attempt->id, time());
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));
        $this->assertSame(2, $DB->count_records(gate::TABLE, ['attemptid' => $attempt->id]));
        $this->expectException(\moodle_exception::class);
        $this->gate()->resume($attempt->id, time());
    }

    /**
     * An attempt from the time before the rule was switched on is left alone.
     */
    public function test_ask_again_old_attempt(): void {
        $this->setUser($this->student);
        $attempt = $this->start_attempt();
        settings::save($this->quiz->id, ['askagain' => 1]);
        $this->assertFalse($this->gate()->needs_code($attempt->id, time()));
    }

    /**
     * People and groups who need no code.
     */
    public function test_exempt(): void {
        global $DB;
        $row = ['quizid' => $this->quiz->id, 'reason' => 'Takes the exam at home', 'createdby' => 2, 'timecreated' => time()];
        $other = self::getDataGenerator()->create_and_enrol($this->course);
        $group = self::getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $DB->insert_record('quizaccess_roomcode_exempt', $row + ['groupid' => $group->id]);
        $this->assertTrue($this->gate()->needs_code(null, time()));
        groups_add_member($group, $this->student);
        $this->assertFalse($this->gate()->needs_code(null, time()));
        $this->assertTrue($this->gate($other)->needs_code(null, time()));
        $DB->insert_record('quizaccess_roomcode_exempt', $row + ['userid' => $other->id]);
        $this->assertFalse($this->gate($other)->needs_code(null, time()));
    }

    /**
     * Rooms: own group, everybody, a seat from another system, and the code of a wrong room.
     */
    public function test_rooms(): void {
        global $DB;
        $now = time();
        $first = self::getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $second = self::getDataGenerator()->create_group(['courseid' => $this->course->id]);
        rooms::create($this->quiz->id, 'HG <E 7>', $first->id);
        rooms::create($this->quiz->id, 'HG F 30', $second->id);
        rooms::create($this->quiz->id, 'Spare room');
        [$one, $two, $spare] = array_map(
            fn($room) => rooms::open($room, 0, 2, $now),
            array_values(rooms::all($this->quiz->id))
        );
        groups_add_member($first, $this->student);

        $error = $this->gate()->enter($this->code($two, $now), $now);
        $this->assertStringContainsString('Your room is: HG', $error);
        $this->assertStringNotContainsString('<E', $error);
        $this->assertSame(0, $DB->count_records(misses::TABLE));
        $this->assertStringContainsString('another room', $this->gate()->enter($this->code($spare, $now), $now));
        $this->assertNull($this->gate()->enter($this->code($one, $now), $now));

        // Without a group only the room for everybody is left.
        $free = self::getDataGenerator()->create_and_enrol($this->course);
        $this->assertStringContainsString('Spare room', $this->gate($free)->enter($this->code($one, $now), $now));
        $this->assertNull($this->gate($free)->enter($this->code($spare, $now), $now));

        // A seat wins over groups.
        $seated = self::getDataGenerator()->create_and_enrol($this->course);
        groups_add_member($first, $seated);
        $seat = ['quizid' => $this->quiz->id, 'roomid' => $two->id, 'userid' => $seated->id];
        $DB->insert_record('quizaccess_roomcode_seat', $seat);
        $this->assertStringContainsString('HG F 30', $this->gate($seated)->enter($this->code($one, $now), $now));
        $this->assertNull($this->gate($seated)->enter($this->code($two, $now), $now));
    }

    /**
     * If all rooms belong to groups, somebody without a group is sent to the staff.
     */
    public function test_no_room(): void {
        global $DB;
        $group = self::getDataGenerator()->create_group(['courseid' => $this->course->id]);
        rooms::create($this->quiz->id, 'HG E 7', $group->id);
        $room = $this->open_door();
        $this->assertSame(
            get_string('noroom', 'quizaccess_roomcode'),
            $this->gate()->enter($this->code($room, time()), time())
        );
        $this->assertSame(0, $DB->count_records(misses::TABLE));
    }
}
