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
 * Tests of the changing codes.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_roomcode\local\code;

/**
 * Codes: form, change with time, and the distance between rooms and quizzes.
 */
#[CoversClass(code::class)]
final class code_test extends \basic_testcase {
    /**
     * A room with a fixed key.
     *
     * @param int $id
     * @param int $quizid
     * @return \stdClass
     */
    private function room(int $id = 1, int $quizid = 7): \stdClass {
        return (object)['id' => $id, 'quizid' => $quizid, 'secret' => str_repeat('a1', 32)];
    }

    /**
     * The code never changes its form, and it does not change between versions of the plugin: a wall that was loaded before
     * an update has to go on showing codes that count.
     */
    public function test_known_values(): void {
        $expected = [];
        foreach ([4, 6, 8] as $length) {
            $number = unpack('N', substr(
                $hash = hash_hmac('sha256', "1:7:1:$length:59000000", str_repeat('a1', 32), true),
                ord($hash[31]) & 15,
                4
            ))[1] & 0x7fffffff;
            $expected[$length] = str_pad((string)($number % 10 ** $length), $length, '0', STR_PAD_LEFT);
            $this->assertSame($expected[$length], code::at($this->room(), 59000000, $length));
            $this->assertMatchesRegularExpression("/^[0-9]{{$length}}\$/", $expected[$length]);
        }
        $this->assertStringEndsNotWith($expected[4], $expected[6]);
    }

    /**
     * Lengths and periods in all combinations.
     *
     * @return array
     */
    public static function combinations(): array {
        $cases = [];
        foreach (code::LENGTHS as $length) {
            foreach (code::PERIODS as $period) {
                $cases["$length digits, $period seconds"] = [$length, $period];
            }
        }
        return $cases;
    }

    /**
     * The present code and the one before count, the next one and older ones do not.
     *
     * @param int $length
     * @param int $period
     */
    #[DataProvider('combinations')]
    public function test_age(int $length, int $period): void {
        $room = $this->room();
        // A step whose neighbours all differ, so that no chance match disturbs the test.
        $step = 1000000;
        do {
            $step++;
            $codes = array_map(fn($i) => code::at($room, $step + $i, $length), [-2, -1, 0, 1]);
        } while (count(array_unique($codes)) < 4);
        foreach ([$step * $period, ($step + 1) * $period - 1] as $time) {
            $this->assertNull(code::age($room, $codes[0], $time, $period, $length));
            $this->assertSame(1, code::age($room, $codes[1], $time, $period, $length));
            $this->assertSame(0, code::age($room, $codes[2], $time, $period, $length));
            $this->assertNull(code::age($room, $codes[3], $time, $period, $length));
            $this->assertNull(code::age($room, '', $time, $period, $length));
            $this->assertNull(code::age($room, $codes[2] . '0', $time, $period, $length));
        }
    }

    /**
     * Rooms, quizzes and keys do not share codes, and the digits are spread evenly.
     */
    public function test_spread(): void {
        $same = ['room' => 0, 'quiz' => 0, 'key' => 0];
        $digits = array_fill(0, 10, 0);
        $other = $this->room();
        $other->secret = str_repeat('b2', 32);
        for ($step = 1; $step <= 2000; $step++) {
            $code = code::at($this->room(), $step, 6);
            $same['room'] += $code === code::at($this->room(2), $step, 6);
            $same['quiz'] += $code === code::at($this->room(1, 8), $step, 6);
            $same['key'] += $code === code::at($other, $step, 6);
            foreach (str_split($code) as $digit) {
                $digits[$digit]++;
            }
        }
        $this->assertLessThan(3, max($same));
        // 12000 digits: 1200 of each, and five standard deviations are about 165.
        $this->assertGreaterThan(1035, min($digits));
        $this->assertLessThan(1365, max($digits));
    }

    /**
     * The wall gets every code of the next two minutes.
     */
    public function test_upcoming(): void {
        $codes = code::upcoming($this->room(), 1799999995, 30, 6);
        $this->assertCount(5, $codes);
        $this->assertSame(1799999970, $codes[0]['from']);
        $this->assertSame(0, code::age($this->room(), $codes[4]['code'], 1799999995 + code::AHEAD, 30, 6));
    }

    /**
     * Keys are long and new each time.
     */
    public function test_new_secret(): void {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', code::new_secret());
        $this->assertNotSame(code::new_secret(), code::new_secret());
    }

    /**
     * The chance that is named in the guide.
     */
    public function test_guess_per_hour(): void {
        $this->assertEqualsWithDelta(0.0006, code::guess_per_hour(6), 0.0001);
        $this->assertEqualsWithDelta(0.058, code::guess_per_hour(4), 0.002);
        $this->assertGreaterThan(code::guess_per_hour(6), code::guess_per_hour(6, 5));
    }
}
