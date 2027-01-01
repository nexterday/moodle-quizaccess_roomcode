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
 * What the wall shows.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Collects the codes of the next two minutes and the number of people, for the page and for its web service.
 */
class wall {
    /**
     * The state of the wall of a room.
     *
     * @param access $access
     * @param \stdClass $room from access::room()
     * @param float $now time of the server
     * @param int $after only codes that begin later than this, for a wall that has the others already
     * @param string $key the key the wall got last time; if it does not fit any more, all codes are sent
     * @return array see get_wall::execute_returns()
     */
    public static function state(access $access, \stdClass $room, float $now, int $after = 0, string $key = ''): array {
        $settings = $access->settings;
        $length = settings::length($settings, count($access->rooms));
        // A new length, period or secret makes every code on the wall wrong, so the wall has to forget them.
        $newkey = substr(hash('sha256', "$room->secret:$settings->period:$length:$settings->display"), 0, 12);
        $open = rooms::is_open($room, (int)$now);
        $codes = [];
        foreach ($open ? code::upcoming($room, (int)$now, $settings->period, $length) : [] as $code) {
            // The last codes before the door closes by itself are the last ones on the wall.
            if ((!$room->timeclose || $code['from'] < $room->timeclose) && ($key !== $newkey || $code['from'] > $after)) {
                $codes[] = self::code($room, $code, $settings->display);
            }
        }
        [$in, $all] = people::count($access, $room);
        $closes = $open && $room->timeclose ? userdate($room->timeclose, get_string('strftimetime', 'langconfig')) : '';
        return [
            'now' => $now,
            'open' => $open,
            'waiting' => (int)$room->state === rooms::WAITING,
            'closes' => $closes ? get_string('closesat', 'quizaccess_roomcode', $closes) : '',
            'key' => $newkey,
            'period' => $settings->period,
            'codes' => $codes,
            'in' => $in,
            'all' => $all,
        ];
    }

    /**
     * One code, ready to show.
     *
     * @param \stdClass $room
     * @param array $code from and code
     * @param int $display
     * @return array
     */
    private static function code(\stdClass $room, array $code, int $display): array {
        $size = 0;
        $path = '';
        if ($display !== settings::DIGITS) {
            $url = new \moodle_url('/mod/quiz/accessrule/roomcode/enter.php', ['r' => $room->id, 'c' => $code['code']]);
            [$size, $path] = qr::draw($url->out(false));
        }
        return [
            'from' => $code['from'],
            'digits' => $display === settings::QR ? '' : self::spaced($code['code']),
            'size' => $size,
            'path' => $path,
        ];
    }

    /**
     * Digits in groups, as people read them aloud.
     *
     * @param string $code
     * @return string
     */
    public static function spaced(string $code): string {
        return strlen($code) > 4 ? implode(' ', str_split($code, intdiv(strlen($code), 2))) : $code;
    }
}
