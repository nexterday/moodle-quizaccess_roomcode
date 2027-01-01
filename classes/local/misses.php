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
 * Wrong codes, and the wait after too many.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Counts wrong codes of a person in a quiz.
 *
 * The count belongs to the person, not to the session or the browser, so several windows or computers do not give more
 * tries. Callers hold the lock of gate::locked(); without it parallel requests would pass the check together.
 */
class misses {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_miss';

    /** @var int Wrong codes until the person has to wait. */
    public const LIMIT = 5;

    /** @var int Seconds to wait. */
    public const WAIT = 60;

    /**
     * Seconds the person still has to wait.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $now
     * @return int 0 if there is no wait
     */
    public static function wait(int $quizid, int $userid, int $now): int {
        global $DB;
        $until = (int)$DB->get_field(self::TABLE, 'waituntil', ['quizid' => $quizid, 'userid' => $userid]);
        return max(0, $until - $now);
    }

    /**
     * Notes a wrong code.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $now
     * @return int tries that are left before the wait; 0 means that the wait has begun
     */
    public static function add(int $quizid, int $userid, int $now): int {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['quizid' => $quizid, 'userid' => $userid]);
        // Old mistakes do not count against somebody who comes back later.
        $misses = $row && $row->timemodified > $now - HOURSECS ? $row->misses + 1 : 1;
        $full = $misses >= self::LIMIT;
        $values = [
            'misses' => $full ? 0 : $misses,
            'waituntil' => $full ? $now + self::WAIT : 0,
            'timemodified' => $now,
        ];
        if ($row) {
            $DB->update_record(self::TABLE, ['id' => $row->id] + $values);
        } else {
            $DB->insert_record(self::TABLE, ['quizid' => $quizid, 'userid' => $userid] + $values);
        }
        return $full ? 0 : self::LIMIT - $misses;
    }

    /**
     * Forgets the wrong codes of a person who has come in.
     *
     * @param int $quizid
     * @param int $userid
     */
    public static function clear(int $quizid, int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['quizid' => $quizid, 'userid' => $userid]);
    }
}
