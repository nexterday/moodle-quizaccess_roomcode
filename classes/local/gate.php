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
 * Decides whether a student may start.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

use mod_quiz\quiz_attempt;

/**
 * The way of one person into one quiz.
 *
 * A right code makes an entry. The entry is free until an attempt takes it, and it lasts for some minutes only. So it
 * does not matter on which device the code was entered, and one code never opens two attempts.
 */
class gate {
    /** @var string Table of the entries. */
    public const TABLE = 'quizaccess_roomcode_entry';

    /** @var int The code was typed. */
    public const TYPED = 1;

    /** @var int The QR code was scanned. */
    public const SCANNED = 2;

    /** @var int A printed code was used. */
    public const PAPER = 3;

    /** @var int Staff let the person in. */
    public const BYHAND = 4;

    /** @var int Seconds an entry stays free. */
    public const FREE = 600;

    /** @var int The same for an entry made by staff, who often act before the person is back at the desk. */
    public const FREE_BYHAND = 1800;

    /** @var int Longest text that is looked at as a code. */
    private const MAX_INPUT = 40;

    /** @var \stdClass Settings of the quiz. */
    public readonly \stdClass $settings;

    /**
     * Constructor.
     *
     * @param \stdClass $quiz quiz with its settings, including overrides of the person
     * @param int $userid
     */
    public function __construct(
        /** @var \stdClass Quiz with its settings. */
        private readonly \stdClass $quiz,
        /** @var int Person at the door. */
        private readonly int $userid,
    ) {
        $this->settings = settings::from_quiz($quiz);
    }

    /**
     * Runs something while nobody else holds the same name.
     *
     * @param string $name
     * @param callable $work
     * @return mixed what the work returns
     */
    public static function locked(string $name, callable $work) {
        $lock = \core\lock\lock_config::get_lock_factory('quizaccess_roomcode')->get_lock($name, 10);
        if (!$lock) {
            throw new \moodle_exception('busy', 'quizaccess_roomcode');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether the person has to show a code before this attempt goes on.
     *
     * @param int|null $attemptid present attempt, null if there is none
     * @param int $now
     * @return bool
     */
    public function needs_code(?int $attemptid, int $now): bool {
        global $DB, $SESSION;
        $state = $attemptid ? $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]) : null;
        if (!$state || $state === quiz_attempt::NOT_STARTED) {
            return !$this->is_exempt() && !$this->free_entry($now);
        }
        // Somebody who only has to hand in is never stopped: the door of the room may be closed by then.
        if (!$this->settings->askagain || $state !== quiz_attempt::IN_PROGRESS) {
            return false;
        }
        // Only attempts that came in with a code are asked again. Who began before the rule was switched on is left alone.
        return empty($SESSION->quizaccess_roomcode[$attemptid])
            && $DB->record_exists(self::TABLE, ['attemptid' => $attemptid])
            && !$this->is_exempt();
    }

    /**
     * The answer to somebody who comes without the start form, through a web service.
     *
     * @param int $now
     * @return string|null text, or null if the way is free
     */
    public function refuse_without_form(int $now): ?string {
        global $DB;
        // Somebody whose time is over has to be able to hand in, so this state counts as a present attempt as well.
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            "quiz = :quizid AND userid = :userid AND preview = 0 AND state IN ('notstarted', 'inprogress', 'overdue')",
            ['quizid' => $this->quiz->id, 'userid' => $this->userid],
            'attempt DESC',
            'id',
            0,
            1
        );
        return $this->needs_code(array_key_first($attempts), $now) ? get_string('browserfirst', 'quizaccess_roomcode') : null;
    }

    /**
     * Whether the person needs no code, alone or through a group.
     *
     * @return bool
     */
    public function is_exempt(): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {quizaccess_roomcode_exempt} e
              WHERE e.quizid = :quizid
                    AND (e.userid = :userid OR EXISTS (
                        SELECT 1 FROM {groups_members} gm WHERE gm.groupid = e.groupid AND gm.userid = :member))",
            ['quizid' => $this->quiz->id, 'userid' => $this->userid, 'member' => $this->userid]
        );
    }

    /**
     * The entry of the person that no attempt has taken yet.
     *
     * @param int $now
     * @return \stdClass|null
     */
    public function free_entry(int $now): ?\stdClass {
        global $DB;
        $entries = $DB->get_records_select(
            self::TABLE,
            'quizid = :quizid AND userid = :userid AND timeused = 0',
            ['quizid' => $this->quiz->id, 'userid' => $this->userid],
            'id DESC',
            '*',
            0,
            1
        );
        $entry = reset($entries);
        return $entry && self::free_until($entry, (int)($this->quiz->timeopen ?? 0)) > $now ? $entry : null;
    }

    /**
     * Until when an entry can be used. Time before the quiz opens does not count.
     *
     * @param \stdClass $entry
     * @param int $timeopen when the quiz opens, 0 if it is open
     * @return int
     */
    public static function free_until(\stdClass $entry, int $timeopen): int {
        $length = (int)$entry->way === self::BYHAND ? self::FREE_BYHAND : self::FREE;
        return max((int)$entry->timecreated, $timeopen) + $length;
    }

    /**
     * Looks at a code and lets the person in if it is right.
     *
     * @param string $input what was typed
     * @param int $now
     * @param int $way TYPED or SCANNED
     * @param int|null $codetime moment by which the code is judged, if that is not now
     * @return string|null text for the person if the code does not count, null if the person is in
     */
    public function enter(string $input, int $now, int $way = self::TYPED, ?int $codetime = null): ?string {
        $input = preg_replace('/[\s\-.]+/u', '', \core_text::substr(fix_utf8($input), 0, self::MAX_INPUT)) ?? '';
        return self::locked("entry:{$this->quiz->id}:{$this->userid}", function () use ($input, $now, $way, $codetime) {
            if ($this->free_entry($now)) {
                return null;
            }
            if ($input === '') {
                return get_string('entercode', 'quizaccess_roomcode');
            }
            if ($wait = misses::wait($this->quiz->id, $this->userid, $now)) {
                return get_string('pleasewait', 'quizaccess_roomcode', $wait);
            }
            $paper = papers::looks_like($input) ? papers::find(rooms::all($this->quiz->id), $input) : null;
            $error = $paper ? $this->try_paper($paper, $now) : $this->try_digits($input, $now, $way, $codetime ?? $now);
            if ($error === null) {
                misses::clear($this->quiz->id, $this->userid);
            }
            return $error;
        });
    }

    /**
     * Uses a printed code. It is right in any case here, so a refusal is no guess and costs no try.
     *
     * @param \stdClass $paper
     * @param int $now
     * @return string|null text if it does not open this door now
     */
    private function try_paper(\stdClass $paper, int $now): ?string {
        $rooms = rooms::all($this->quiz->id);
        $mine = rooms::for_user($rooms, $this->userid);
        if (!isset($mine[$paper->roomid])) {
            return $mine ? self::other_room($mine) : get_string('noroom', 'quizaccess_roomcode');
        }
        if (!rooms::is_open($rooms[$paper->roomid], $now)) {
            return get_string('doorclosed', 'quizaccess_roomcode');
        }
        if (!papers::take((int)$paper->id, $this->userid, $now)) {
            return get_string('paperused', 'quizaccess_roomcode');
        }
        $this->add_entry(self::PAPER, (int)$paper->roomid, $now);
        return null;
    }

    /**
     * Sends somebody to the right room.
     *
     * @param \stdClass[] $mine
     * @return string
     */
    private static function other_room(array $mine): string {
        $names = self::names($mine);
        return $names === '' ? get_string('otherroomplain', 'quizaccess_roomcode')
            : get_string('otherroom', 'quizaccess_roomcode', $names);
    }

    /**
     * Compares digits with the codes of the rooms.
     *
     * @param string $input
     * @param int $now
     * @param int $way
     * @param int $codetime
     * @return string|null text if nothing fits
     */
    private function try_digits(string $input, int $now, int $way, int $codetime): ?string {
        $rooms = rooms::all($this->quiz->id);
        $open = array_filter($rooms, fn($room) => rooms::is_open($room, $codetime));
        $mine = rooms::for_user($rooms, $this->userid);
        if (!$mine) {
            return get_string('noroom', 'quizaccess_roomcode');
        }
        $length = settings::length($this->settings, count($rooms));
        // The own room first, so that a chance match with another room can never send somebody away.
        $found = $this->match(array_intersect_key($open, $mine), $input, $codetime, $length);
        if ($found) {
            $this->add_entry($way, $found->id, $now);
            return null;
        }
        // A right code of a wrong room is no guess and costs no try.
        if ($this->match(array_diff_key($open, $mine), $input, $codetime, $length)) {
            return self::other_room($mine);
        }
        $left = misses::add($this->quiz->id, $this->userid, $now);
        if (!$left) {
            return get_string('pleasewait', 'quizaccess_roomcode', misses::WAIT);
        }
        // A closed door is named: nobody can type a right code then, and it is no secret to somebody in the room.
        $key = array_intersect_key($open, $mine) ? 'wrongcode' : 'doorclosed';
        return get_string($key, 'quizaccess_roomcode');
    }

    /**
     * The room a code belongs to, the freshest code first.
     *
     * @param \stdClass[] $rooms
     * @param string $input
     * @param int $now
     * @param int $length
     * @return \stdClass|null
     */
    private function match(array $rooms, string $input, int $now, int $length): ?\stdClass {
        $best = null;
        $bestage = 2;
        foreach ($rooms as $room) {
            $age = code::age($room, $input, $now, $this->settings->period, $length);
            if ($age !== null && $age < $bestage) {
                [$best, $bestage] = [$room, $age];
            }
        }
        return $best;
    }

    /**
     * Names of rooms for a sentence.
     *
     * @param \stdClass[] $rooms
     * @return string
     */
    private static function names(array $rooms): string {
        return implode(', ', array_filter(array_map(fn($room) => format_string((string)$room->name), $rooms), 'strlen'));
    }

    /**
     * Writes an entry.
     *
     * @param int $way
     * @param int $roomid
     * @param int $now
     * @param int $createdby member of staff, if the person was let in by hand
     * @param string|null $reason
     * @return \stdClass
     */
    private function add_entry(int $way, int $roomid, int $now, int $createdby = 0, ?string $reason = null): \stdClass {
        global $DB;
        $entry = (object)[
            'quizid' => $this->quiz->id,
            'userid' => $this->userid,
            'roomid' => $roomid,
            'way' => $way,
            'attemptid' => 0,
            'timecreated' => $now,
            'timeused' => 0,
            'createdby' => $createdby,
            'reason' => $reason,
        ];
        $entry->id = $DB->insert_record(self::TABLE, $entry);
        \quizaccess_roomcode\event\student_entered::create([
            'context' => \context_module::instance($this->quiz->cmid),
            'objectid' => $entry->id,
            'relateduserid' => $this->userid,
            'other' => ['roomid' => $roomid, 'way' => $way],
        ])->trigger();
        return $entry;
    }

    /**
     * Lets the person in without a code.
     *
     * @param int $roomid
     * @param int $staffid
     * @param string $reason
     * @param int $now
     */
    public function let_in(int $roomid, int $staffid, string $reason, int $now): void {
        global $DB;
        self::locked("entry:{$this->quiz->id}:{$this->userid}", function () use ($roomid, $staffid, $reason, $now, $DB) {
            // Two members of staff may help the same person. One entry is enough, with the longer time and the later reason.
            $free = $this->free_entry($now);
            if ($free) {
                $DB->delete_records(self::TABLE, ['id' => $free->id, 'timeused' => 0]);
            }
            $this->add_entry(self::BYHAND, $roomid, $now, $staffid, \core_text::substr($reason, 0, 255));
            misses::clear($this->quiz->id, $this->userid);
        });
    }

    /**
     * Whether the person could start now: with a free entry, or because no code is needed.
     *
     * @param int $now
     * @return bool
     */
    public function is_in(int $now): bool {
        return $this->free_entry($now) || $this->is_exempt();
    }

    /**
     * Notes that the person has the start form open on this computer and waits for the phone.
     */
    public function wait_here(): void {
        \cache::make('quizaccess_roomcode', 'waiting')->set("{$this->quiz->id}_{$this->userid}", time());
    }

    /**
     * Whether another computer of the person waits. Only a hint for the order of two buttons.
     *
     * @return bool
     */
    public function waits_elsewhere(): bool {
        return (bool)\cache::make('quizaccess_roomcode', 'waiting')->get("{$this->quiz->id}_{$this->userid}");
    }

    /**
     * Lets a running attempt of the person go on in this session, if it was asked for a code again.
     *
     * @param int $now
     */
    public function resume_running(int $now): void {
        global $DB;
        $conditions = ['quiz' => $this->quiz->id, 'userid' => $this->userid, 'state' => quiz_attempt::IN_PROGRESS, 'preview' => 0];
        $attemptid = (int)$DB->get_field('quiz_attempts', 'id', $conditions);
        if ($attemptid && $this->needs_code($attemptid, $now)) {
            $this->resume($attemptid, $now);
        }
    }

    /**
     * An attempt goes on after an interruption: it takes the free entry.
     *
     * @param int $attemptid
     * @param int $now
     */
    public function resume(int $attemptid, int $now): void {
        $entry = $this->free_entry($now);
        if (!$entry) {
            throw new \moodle_exception('entercode', 'quizaccess_roomcode');
        }
        self::take($entry, $attemptid, $now);
    }

    /**
     * A new attempt has begun: it takes the free entry of the person, if there is one.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $attemptid
     */
    public static function attempt_started(int $quizid, int $userid, int $attemptid): void {
        global $DB;
        $entries = $DB->get_records(
            self::TABLE,
            ['quizid' => $quizid, 'userid' => $userid, 'timeused' => 0],
            'id DESC',
            '*',
            0,
            1
        );
        if ($entries) {
            self::take(reset($entries), $attemptid, time());
        }
    }

    /**
     * Ties an entry to an attempt and remembers it in the session of the person.
     *
     * @param \stdClass $entry
     * @param int $attemptid
     * @param int $now
     */
    private static function take(\stdClass $entry, int $attemptid, int $now): void {
        global $DB, $SESSION, $USER;
        $DB->update_record(self::TABLE, ['id' => $entry->id, 'attemptid' => $attemptid, 'timeused' => $now]);
        if ((int)$entry->userid === (int)$USER->id) {
            $SESSION->quizaccess_roomcode[$attemptid] = true;
        }
    }

    /**
     * An attempt was deleted. The person was there all the same, so the entry stays, but it cannot be used again.
     *
     * @param int $attemptid
     */
    public static function attempt_deleted(int $attemptid): void {
        global $DB;
        $DB->set_field(self::TABLE, 'attemptid', 0, ['attemptid' => $attemptid]);
    }
}
