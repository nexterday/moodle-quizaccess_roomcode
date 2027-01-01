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
 * Answers to hooks of the quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use mod_quiz\hook\attempt_state_changed;
use mod_quiz\quiz_attempt;
use quizaccess_roomcode\local\gate;

/**
 * Ties entries to attempts.
 *
 * The hook runs inside the transaction in which the quiz starts an attempt, so it does no more than one search and one
 * change, and it never refuses anything: the decision was made before, in the start form.
 */
class hook_callbacks {
    /**
     * An attempt began, changed or was deleted.
     *
     * @param attempt_state_changed $hook
     */
    public static function attempt_state_changed(attempt_state_changed $hook): void {
        $before = $hook->get_original_attempt();
        $after = $hook->get_updated_attempt();
        if ($after === null) {
            gate::attempt_deleted((int)$before->id);
            return;
        }
        // Attempts prepared before the opening are created as "not started" and begin later; only the beginning counts.
        $begins = $before === null || $before->state === quiz_attempt::NOT_STARTED;
        if ($begins && $after->state === quiz_attempt::IN_PROGRESS && !$after->preview) {
            gate::attempt_started((int)$after->quiz, (int)$after->userid, (int)$after->id);
        }
    }
}
