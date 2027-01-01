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
 * A scanned code on its way through the login.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Remembers when a scanned code reached the server.
 *
 * Somebody who scans may have to log in first, and by then the code on the wall has changed. So the time of the first
 * request is kept in the session, and the code is judged by that moment. The code itself is kept as well: nobody can come
 * early and bring the code later.
 */
class arrival {
    /** @var int Seconds a login may take. */
    public const LASTS = 300;

    /**
     * Notes the arrival, or finds the earlier one with the same code.
     *
     * @param int $roomid
     * @param string $code
     * @param int $now
     * @return int time of the arrival
     */
    public static function note(int $roomid, string $code, int $now): int {
        global $SESSION;
        $key = "$roomid:$code";
        $known = $SESSION->quizaccess_roomcode_arrival ?? null;
        if (!is_array($known) || $known['key'] !== $key || $known['time'] < $now - self::LASTS) {
            $known = ['key' => $key, 'time' => $now];
            $SESSION->quizaccess_roomcode_arrival = $known;
        }
        return $known['time'];
    }

    /**
     * Forgets it, once it was used.
     */
    public static function forget(): void {
        global $SESSION;
        unset($SESSION->quizaccess_roomcode_arrival);
    }
}
