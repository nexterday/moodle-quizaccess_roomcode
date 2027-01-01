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
 * Ready-made settings for usual situations.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * The presets of the plugin and those of the site.
 *
 * A site writes its own in the administration, one per line: "Name | period=60, display=digits". What a line does not name
 * keeps the default of the site.
 */
class presets {
    /** @var array Presets of the plugin, by the end of the key of their name. */
    private const OWN = [
        'lecturehall' => ['period' => 30, 'display' => settings::BOTH, 'doorminutes' => 0, 'identity' => 0],
        'severalrooms' => ['period' => 30, 'display' => settings::BOTH, 'doorminutes' => 15, 'identity' => 1],
        'classroom' => ['period' => 60, 'display' => settings::DIGITS, 'doorminutes' => 0, 'identity' => 0],
    ];

    /** @var array Words for the values of "display". */
    private const DISPLAY = ['both' => settings::BOTH, 'qr' => settings::QR, 'digits' => settings::DIGITS];

    /** @var string[] Settings a preset may change. */
    private const NAMES = ['period', 'codelength', 'display', 'askagain', 'doorminutes', 'identity', 'keepdays'];

    /**
     * All presets.
     *
     * @return array[] each with name and values (all settings a preset may change)
     */
    public static function all(): array {
        $base = array_intersect_key(settings::defaults(), array_flip(self::NAMES));
        $presets = [];
        foreach (self::OWN as $key => $values) {
            $presets[] = ['name' => get_string("preset_$key", 'quizaccess_roomcode'), 'values' => array_replace($base, $values)];
        }
        [$site] = self::parse((string)get_config('quizaccess_roomcode', 'presets'));
        foreach ($site as $name => $values) {
            $presets[] = ['name' => format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]),
                'values' => array_replace($base, $values)];
        }
        return $presets;
    }

    /**
     * Reads the presets of the site.
     *
     * @param string $text
     * @return array presets by name, and the lines that cannot be read
     */
    public static function parse(string $text): array {
        $presets = [];
        $wrong = [];
        foreach (array_filter(array_map('trim', explode("\n", $text)), 'strlen') as $line) {
            [$name, $pairs] = array_map('trim', explode('|', $line, 2)) + [1 => ''];
            $values = [];
            foreach (array_filter(array_map('trim', explode(',', $pairs)), 'strlen') as $pair) {
                [$key, $value] = array_map('trim', explode('=', $pair, 2)) + [1 => ''];
                $value = $key === 'display' ? (self::DISPLAY[$value] ?? null) : (ctype_digit($value) ? (int)$value : null);
                // A value the settings would change is a mistake as well: better said here than found out in an exam.
                if ($value === null || !in_array($key, self::NAMES) || settings::clean([$key => $value])[$key] !== $value) {
                    $values = [];
                    break;
                }
                $values[$key] = $value;
            }
            if ($name !== '' && $values) {
                $presets[\core_text::substr($name, 0, 100)] = $values;
            } else {
                $wrong[] = $line;
            }
        }
        return [$presets, $wrong];
    }
}
