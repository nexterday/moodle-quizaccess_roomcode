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
 * The codes that change every few seconds.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Works out the code of a room for a moment.
 *
 * A code is a keyed hash over quiz, room and time step, cut to a few digits, as in the one-time passwords of RFC 4226. It
 * depends on the clock of the server only. Nothing here reads the database or knows about people.
 */
class code {
    /** @var int[] Seconds a code may last. */
    public const PERIODS = [15, 30, 60];

    /** @var int[] Lengths to choose from. */
    public const LENGTHS = [4, 6, 8];

    /** @var int Shortest code once a quiz has several rooms: with four digits two rooms would often show the same one. */
    public const SEVERAL_ROOMS = 6;

    /** @var int Seconds for which the wall gets codes in advance, so that it survives a short outage. */
    public const AHEAD = 120;

    /**
     * A new key for a room.
     *
     * @return string 64 hexadecimal characters
     */
    public static function new_secret(): string {
        return bin2hex(random_bytes(32));
    }

    /**
     * The time step a moment belongs to.
     *
     * @param int $time
     * @param int $period seconds
     * @return int
     */
    public static function step(int $time, int $period): int {
        return intdiv($time, $period);
    }

    /**
     * The code of a room in a time step.
     *
     * The length goes into the hash as well. Otherwise a code of four digits would be the end of the one with six.
     *
     * @param \stdClass $room row of quizaccess_roomcode_room
     * @param int $step
     * @param int $length
     * @return string digits only, with leading zeros
     */
    public static function at(\stdClass $room, int $step, int $length): string {
        $hash = hash_hmac('sha256', "1:{$room->quizid}:{$room->id}:$length:$step", (string)$room->secret, true);
        $offset = ord($hash[31]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 10 ** $length), $length, '0', STR_PAD_LEFT);
    }

    /**
     * How fresh a typed code is.
     *
     * The code before the present one still counts, for those who began to type just before the change.
     *
     * @param \stdClass $room
     * @param string $typed
     * @param int $time
     * @param int $period
     * @param int $length
     * @return int|null 0 for the present code, 1 for the one before, null if it is neither
     */
    public static function age(\stdClass $room, string $typed, int $time, int $period, int $length): ?int {
        $step = self::step($time, $period);
        $found = null;
        foreach ([1, 0] as $age) {
            if (hash_equals(self::at($room, $step - $age, $length), $typed)) {
                $found = $age;
            }
        }
        return $found;
    }

    /**
     * The codes from now on.
     *
     * @param \stdClass $room
     * @param int $time
     * @param int $period
     * @param int $length
     * @return array[] each with from (time) and code
     */
    public static function upcoming(\stdClass $room, int $time, int $period, int $length): array {
        $codes = [];
        $last = self::step($time + self::AHEAD, $period);
        for ($step = self::step($time, $period); $step <= $last; $step++) {
            $codes[] = ['from' => $step * $period, 'code' => self::at($room, $step, $length)];
        }
        return $codes;
    }

    /**
     * Chance to guess a code within an hour, for the form and the guide.
     *
     * Each wait is followed by a few new tries, and two codes per room count at any moment.
     *
     * @param int $length
     * @param int $rooms rooms whose codes the person could hit
     * @return float between 0 and 1
     */
    public static function guess_per_hour(int $length, int $rooms = 1): float {
        $tries = misses::LIMIT * HOURSECS / misses::WAIT;
        return 1 - (1 - min(1, 2 * $rooms / 10 ** $length)) ** $tries;
    }
}
