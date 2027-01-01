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
 * Tests of the settings.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/door_testcase.php');

/**
 * Settings are cleaned, stored and read.
 */
#[CoversClass(settings::class)]
#[CoversClass(\quizaccess_roomcode::class)]
final class settings_test extends door_testcase {
    /**
     * Values out of range become the default or the nearest limit.
     */
    public function test_clean(): void {
        $this->assertSame(settings::DEFAULTS, settings::clean([]));
        $clean = settings::clean([
            'enabled' => 'yes', 'period' => 1, 'codelength' => '8', 'display' => 9, 'doorminutes' => -5,
            'keepdays' => 99999, 'message' => '  ' . str_repeat('é', 2000), 'preset' => "Lecture\xff hall", 'unknown' => 1,
        ]);
        $this->assertSame([1, 30, 8, 0, 0, settings::MAX_KEEP], [$clean['enabled'], $clean['period'], $clean['codelength'],
            $clean['display'], $clean['doorminutes'], $clean['keepdays']]);
        $this->assertSame(settings::MAX_MESSAGE, \core_text::strlen($clean['message']));
        $this->assertSame('Lecture hall', $clean['preset']);
        $this->assertArrayNotHasKey('unknown', $clean);
    }

    /**
     * Saving the quiz keeps what the form did not send.
     */
    public function test_save_and_load(): void {
        global $DB;
        settings::save($this->quiz->id, ['period' => 15, 'message' => 'Bring your card & a pen']);
        $settings = settings::load($this->quiz->id);
        $this->assertSame([1, 15, 'Bring your card & a pen'], [$settings->enabled, $settings->period, $settings->message]);
        $this->assertEquals($settings, settings::from_quiz(quiz_settings::create($this->quiz->id)->get_quiz()));

        settings::save($this->quiz->id, []);
        \quizaccess_roomcode::save_settings((object)['id' => $this->quiz->id, 'name' => 'x']);
        $this->assertEquals($settings, settings::load($this->quiz->id));
        $this->assertSame(1, $DB->count_records(settings::TABLE));
    }

    /**
     * A quiz without the rule gets no row and no rule.
     */
    public function test_not_enabled(): void {
        global $DB;
        $quiz = $this->make_quiz(['roomcode_enabled' => 0]);
        $this->assertFalse($DB->record_exists(settings::TABLE, ['quizid' => $quiz->id]));
        $this->assertSame(0, settings::load($quiz->id)->enabled);
        $quizobj = quiz_settings::create($quiz->id);
        $this->assertNull(\quizaccess_roomcode::make($quizobj, time(), false));
    }

    /**
     * Two rooms with four digits would show the same code too often.
     */
    public function test_length(): void {
        $settings = (object)['codelength' => 4];
        $this->assertSame([4, 6], [settings::length($settings, 1), settings::length($settings, 2)]);
        $settings->codelength = 8;
        $this->assertSame(8, settings::length($settings, 3));
    }

    /**
     * Deleting the quiz leaves nothing behind.
     */
    public function test_delete(): void {
        global $DB;
        $room = $this->open_door();
        $this->assertNull($this->gate()->enter($this->code($room, time()), time()));
        quiz_delete_instance($this->quiz->id);
        foreach ([settings::TABLE, 'quizaccess_roomcode_room', 'quizaccess_roomcode_entry'] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
    }
}
