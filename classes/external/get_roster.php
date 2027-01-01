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
 * Web service: the list of people for staff.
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
use quizaccess_roomcode\local\roster;

/**
 * Sends the list again if something has changed.
 */
class get_roster extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'roomid' => new external_value(PARAM_INT, 'Room, 0 for all'),
            'key' => new external_value(PARAM_ALPHANUM, 'Key of the list that is shown', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * The list, drawn by the server so that there is only one place that decides what a row looks like.
     *
     * @param int $cmid
     * @param int $roomid
     * @param string $key
     * @return array
     */
    public static function execute(int $cmid, int $roomid, string $key = ''): array {
        global $OUTPUT;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'roomid', 'key'));
        self::validate_context(\context_module::instance($params['cmid']));
        $access = new access($params['cmid'], 'viewreport');
        $roomid = $params['roomid'] ? (int)$access->room($params['roomid'])->id : 0;
        $state = roster::state($access, $roomid, time());
        $newkey = md5(json_encode($state));
        $html = '';
        if ($newkey !== $params['key']) {
            $html = $OUTPUT->render_from_template('quizaccess_roomcode/roster', $state + ['sesskey' => sesskey()]);
        }
        return ['key' => $newkey, 'html' => $html];
    }

    /**
     * Answer.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'key' => new external_value(PARAM_ALPHANUM, 'Key of this list'),
            'html' => new external_value(PARAM_RAW, 'The list, empty if nothing has changed'),
        ]);
    }
}
