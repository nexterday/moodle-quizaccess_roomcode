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
 * Web service: open or close a door.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\rooms;

/**
 * Opens or closes the door of a room.
 */
class set_door extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'roomid' => new external_value(PARAM_INT, 'Room'),
            'open' => new external_value(PARAM_BOOL, 'Open or close'),
        ]);
    }

    /**
     * Opens or closes the door.
     *
     * @param int $cmid
     * @param int $roomid
     * @param bool $open
     * @return array
     */
    public static function execute(int $cmid, int $roomid, bool $open): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'roomid', 'open'));
        self::validate_context(\context_module::instance($params['cmid']));
        $access = new access($params['cmid'], 'exempt');
        $room = $access->set_door($access->room($params['roomid']), $params['open']);
        return ['open' => rooms::is_open($room, time())];
    }

    /**
     * Answer.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['open' => new external_value(PARAM_BOOL, 'Whether the door is open now')]);
    }
}
