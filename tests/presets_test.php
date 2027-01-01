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
 * Tests of the presets.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_roomcode\local\admin_setting_presets;
use quizaccess_roomcode\local\presets;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Presets of the plugin and of the site.
 */
#[CoversClass(presets::class)]
#[CoversClass(admin_setting_presets::class)]
#[CoversClass(settings::class)]
final class presets_test extends \advanced_testcase {
    /**
     * Each preset holds only values that the settings accept.
     */
    public function test_all(): void {
        $this->resetAfterTest();
        set_config('presets', "Lab <b>A & B</b> | period=15, display=digits\nNothing\n", 'quizaccess_roomcode');
        set_config('keepdays', 30, 'quizaccess_roomcode');
        $presets = presets::all();
        $this->assertSame(['Lecture hall', 'Exam in several rooms', 'Classroom', 'Lab A & B'], array_column($presets, 'name'));
        foreach ($presets as $preset) {
            $this->assertSame($preset['values'], array_intersect_key(settings::clean($preset['values']), $preset['values']));
            $this->assertSame(30, $preset['values']['keepdays']);
        }
        $this->assertSame([15, settings::DIGITS], [$presets[3]['values']['period'], $presets[3]['values']['display']]);
    }

    /**
     * Lines that cannot be read are refused in the administration.
     */
    public function test_wrong_lines(): void {
        $this->resetAfterTest();
        $field = new admin_setting_presets('quizaccess_roomcode/presets', '', '', '');
        $this->assertTrue($field->validate(''));
        $this->assertTrue($field->validate("Lab | period=15\n\nHall|display=both,askagain=1"));
        $wrong = ['Lab', 'Lab | period=7', 'Lab | colour=1', '| period=15', 'Lab | period', 'Lab | display=3', 'A | message=1'];
        foreach ($wrong as $line) {
            $this->assertStringContainsString(s($line), $field->validate("Good | period=15\n$line"), $line);
        }
    }

    /**
     * New quizzes take the defaults of the site.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $this->assertSame(settings::DEFAULTS, settings::defaults());
        set_config('period', 60, 'quizaccess_roomcode');
        set_config('codelength', 5, 'quizaccess_roomcode');
        $this->assertSame([60, 6], [settings::defaults()['period'], settings::defaults()['codelength']]);
        settings::save(77, ['enabled' => 1]);
        $this->assertSame(60, settings::load(77)->period);
        foreach (array_keys(settings::DEFAULTS) as $name) {
            $this->assertIsArray(settings::options($name));
        }
        $this->assertStringContainsString('1 in 17)', settings::options('codelength')[4]);
    }
}
