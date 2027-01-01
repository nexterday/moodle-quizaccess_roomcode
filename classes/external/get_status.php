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
 * Web service: whether I am in.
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
use mod_quiz\quiz_settings;
use quizaccess_roomcode\local\gate;

/**
 * Asked by the computer on which a student waits for the own phone. Answers about the person who asks, and nobody else.
 */
class get_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['cmid' => new external_value(PARAM_INT, 'Course module of the quiz')]);
    }

    /**
     * Whether an entry is free, and a note that this person waits.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        global $USER;
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), compact('cmid'));
        $context = \context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);
        $gate = new gate(quiz_settings::create_for_cmid($cmid, (int)$USER->id)->get_quiz(), (int)$USER->id);
        if (!$gate->settings->enabled) {
            throw new \moodle_exception('notenabled', 'quizaccess_roomcode');
        }
        $gate->wait_here();
        return ['in' => $gate->is_in(time())];
    }

    /**
     * Answer.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['in' => new external_value(PARAM_BOOL, 'Whether the quiz can be started now')]);
    }
}
