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
 * Web service: the next codes of a room.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\wall;

/**
 * Keeps the wall going. Only for staff of the room: whoever can call this can read the codes.
 */
class get_wall extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'roomid' => new external_value(PARAM_INT, 'Room'),
            'after' => new external_value(PARAM_INT, 'Send only codes that begin later than this', VALUE_DEFAULT, 0),
            'key' => new external_value(PARAM_ALPHANUM, 'Key of the last answer', VALUE_DEFAULT, ''),
            'lang' => new external_value(PARAM_LANG, 'Language of the wall; empty for that of the person', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * The state of the wall.
     *
     * @param int $cmid
     * @param int $roomid
     * @param int $after
     * @param string $key
     * @param string $lang
     * @return array
     */
    public static function execute(int $cmid, int $roomid, int $after = 0, string $key = '', string $lang = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'roomid', 'after', 'key', 'lang'));
        self::validate_context(\context_module::instance($params['cmid']));
        $access = new access($params['cmid'], 'viewreport');
        $room = $access->room($params['roomid']);
        $before = $params['lang'] ? force_current_language($params['lang']) : '';
        try {
            return wall::state($access, $room, microtime(true), $params['after'], $params['key']);
        } finally {
            if ($params['lang']) {
                force_current_language($before);
            }
        }
    }

    /**
     * Answer.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'now' => new external_value(PARAM_FLOAT, 'Time of the server'),
            'open' => new external_value(PARAM_BOOL, 'Whether the door is open'),
            'waiting' => new external_value(PARAM_BOOL, 'Whether the door was never opened'),
            'closes' => new external_value(PARAM_TEXT, 'When the door closes by itself, as a text'),
            'key' => new external_value(PARAM_ALPHANUM, 'Changes when earlier codes do not count any more'),
            'period' => new external_value(PARAM_INT, 'Seconds a code is shown'),
            'codes' => new external_multiple_structure(new external_single_structure([
                'from' => new external_value(PARAM_INT, 'When the code begins'),
                'digits' => new external_value(PARAM_TEXT, 'The code, empty if only the QR code is shown'),
                'size' => new external_value(PARAM_INT, 'Modules in a row of the QR code, 0 if there is none'),
                'path' => new external_value(PARAM_RAW, 'Path of the drawing of the QR code'),
            ])),
            'in' => new external_value(PARAM_INT, 'People who are in'),
            'all' => new external_value(PARAM_INT, 'People who belong here'),
        ]);
    }
}
