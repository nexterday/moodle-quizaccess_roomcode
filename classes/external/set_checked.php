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
 * Web service: tick for a checked identity.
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
use quizaccess_roomcode\local\identity;

/**
 * Sets or takes away the tick beside a name.
 */
class set_checked extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'userid' => new external_value(PARAM_INT, 'Student'),
            'checked' => new external_value(PARAM_BOOL, 'Set or take away'),
        ]);
    }

    /**
     * Sets or takes away the tick.
     *
     * @param int $cmid
     * @param int $userid
     * @param bool $checked
     * @return array
     */
    public static function execute(int $cmid, int $userid, bool $checked): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid', 'checked'));
        self::validate_context(\context_module::instance($params['cmid']));
        identity::set(new access($params['cmid'], 'viewreport'), $params['userid'], $params['checked']);
        return ['checked' => $params['checked']];
    }

    /**
     * Answer.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['checked' => new external_value(PARAM_BOOL, 'Whether the tick is set now')]);
    }
}
