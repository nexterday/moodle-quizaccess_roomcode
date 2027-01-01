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
 * The settings of a quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Reads, cleans and stores the settings. Every value passes clean(), whether it comes from the form, a backup or a preset.
 */
class settings {
    /** @var string Table of the settings. */
    public const TABLE = 'quizaccess_roomcode';

    /** @var string Prefix of the fields in the form and in the quiz object. */
    public const PREFIX = 'roomcode_';

    /** @var int QR code and digits. */
    public const BOTH = 0;

    /** @var int QR code only. */
    public const QR = 1;

    /** @var int Digits only. */
    public const DIGITS = 2;

    /** @var int Longest time the door can stay open by itself, in minutes. */
    public const MAX_DOOR = 600;

    /** @var int Longest time lists can be kept, in days. */
    public const MAX_KEEP = 3650;

    /** @var int Longest own text. */
    public const MAX_MESSAGE = 1000;

    /** @var int Version of the format of a row. */
    public const FORMAT = 1;

    /** @var array Values of a quiz that has chosen nothing. */
    public const DEFAULTS = [
        'enabled' => 0,
        'preset' => '',
        'period' => 30,
        'codelength' => 6,
        'display' => self::BOTH,
        'askagain' => 0,
        'doorminutes' => 0,
        'identity' => 0,
        'keepdays' => 180,
        'message' => '',
    ];

    /** @var string[] Settings in view in the form of the quiz. The others are behind "Show more", unless the site changes it. */
    public const IN_VIEW = ['display', 'period', 'doorminutes'];

    /**
     * Values of a setting that is chosen from a list.
     *
     * @param string $name
     * @return string[] text by value, empty if the setting is a number or a text
     */
    public static function options(string $name): array {
        $list = fn($key, $values) => array_combine($values, array_map(
            fn($value) => get_string($key, 'quizaccess_roomcode', $value),
            $values
        ));
        switch ($name) {
            case 'enabled':
            case 'askagain':
            case 'identity':
                return [0 => get_string('no'), 1 => get_string('yes')];
            case 'period':
                return $list('everyseconds', code::PERIODS);
            case 'display':
                $names = ['display_both', 'display_qr', 'display_digits'];
                return array_map(fn($key) => get_string($key, 'quizaccess_roomcode'), $names);
            case 'codelength':
                $options = [];
                foreach (code::LENGTHS as $length) {
                    $tries = 1 / code::guess_per_hour($length);
                    // Two digits that count are as exact as such a number can be.
                    $chance = number_format(round($tries, 1 - (int)floor(log10($tries))), 0, '', ' ');
                    $texts = ['length' => $length, 'chance' => $chance];
                    $options[$length] = get_string('lengthchance', 'quizaccess_roomcode', $texts);
                }
                return $options;
        }
        return [];
    }

    /**
     * Defaults of the site.
     *
     * @return array all settings
     */
    public static function defaults(): array {
        return self::clean(['preset' => '', 'message' => ''] + (array)get_config('quizaccess_roomcode'));
    }

    /**
     * Brings values into the allowed range. What is missing or makes no sense becomes the default.
     *
     * @param array $values by name, without prefix
     * @return array all settings, in the order of DEFAULTS
     */
    public static function clean(array $values): array {
        $pick = fn($name, array $allowed) => in_array((int)($values[$name] ?? -1), $allowed, true)
            ? (int)$values[$name] : self::DEFAULTS[$name];
        $range = fn($name, $min, $max) => is_numeric($values[$name] ?? null)
            ? min($max, max($min, (int)$values[$name])) : self::DEFAULTS[$name];
        $text = fn($name, $max) => \core_text::substr(trim(fix_utf8((string)($values[$name] ?? ''))), 0, $max);
        return [
            'enabled' => (int)!empty($values['enabled']),
            'preset' => $text('preset', 100),
            'period' => $pick('period', code::PERIODS),
            'codelength' => $pick('codelength', code::LENGTHS),
            'display' => $pick('display', [self::BOTH, self::QR, self::DIGITS]),
            'askagain' => (int)!empty($values['askagain']),
            'doorminutes' => $range('doorminutes', 0, self::MAX_DOOR),
            'identity' => (int)!empty($values['identity']),
            'keepdays' => $range('keepdays', 1, self::MAX_KEEP),
            'message' => $text('message', self::MAX_MESSAGE),
        ];
    }

    /**
     * Settings of a quiz from the database.
     *
     * @param int $quizid
     * @return \stdClass always complete; enabled is 0 if the quiz has none
     */
    public static function load(int $quizid): \stdClass {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['quizid' => $quizid]);
        return (object)(self::clean($row ? (array)$row : []) + ['quizid' => $quizid]);
    }

    /**
     * Settings of a quiz from the object the quiz has loaded already, without a query.
     *
     * @param \stdClass $quiz
     * @return \stdClass
     */
    public static function from_quiz(\stdClass $quiz): \stdClass {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $name) {
            $values[$name] = $quiz->{self::PREFIX . $name} ?? null;
        }
        return (object)(self::clean($values) + ['quizid' => (int)$quiz->id]);
    }

    /**
     * Stores settings. Names that are missing keep their present value, so a web service that changes one field of the
     * quiz does not switch the code off.
     *
     * @param int $quizid
     * @param array $values by name, without prefix
     */
    public static function save(int $quizid, array $values): void {
        global $DB;
        $values = array_intersect_key($values, self::DEFAULTS);
        $row = $DB->get_record(self::TABLE, ['quizid' => $quizid]);
        if (!$values || (!$row && empty($values['enabled']))) {
            return;
        }
        $new = self::clean(array_replace($row ? (array)$row : self::defaults(), $values));
        $new += ['quizid' => $quizid, 'format' => self::FORMAT, 'timemodified' => time()];
        if ($row) {
            $DB->update_record(self::TABLE, ['id' => $row->id] + $new);
        } else {
            $DB->insert_record(self::TABLE, $new);
        }
    }

    /**
     * The length that is really used: several rooms need at least six digits.
     *
     * @param \stdClass $settings
     * @param int $rooms number of rooms of the quiz
     * @return int
     */
    public static function length(\stdClass $settings, int $rooms): int {
        return $rooms > 1 ? max(code::SEVERAL_ROOMS, $settings->codelength) : $settings->codelength;
    }
}
