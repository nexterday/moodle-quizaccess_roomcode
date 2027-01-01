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
 * Reacts to changes of the course.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode;

use quizaccess_roomcode\local\exemptions;
use quizaccess_roomcode\local\retention;

/**
 * Keeps lists true when a course is reset or a group goes.
 */
class observer {
    /**
     * A course was emptied for the next year.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        $options = $event->other['reset_options'];
        $attempts = !empty($options['reset_quiz_attempts']);
        $exceptions = !empty($options['reset_quiz_user_overrides']);
        if (!$attempts && !$exceptions) {
            return;
        }
        $quizids = $DB->get_fieldset_sql(
            'SELECT s.quizid FROM {quizaccess_roomcode} s JOIN {quiz} q ON q.id = s.quizid WHERE q.course = ?',
            [$event->courseid]
        );
        foreach ($quizids as $quizid) {
            $attempts && retention::reset((int)$quizid);
            $exceptions && $DB->delete_records_select(exemptions::TABLE, 'quizid = ? AND userid > 0', [$quizid]);
        }
    }

    /**
     * A group was deleted. Its exception goes. Its room stays and is marked in the list, as people may have come in there.
     *
     * @param \core\event\group_deleted $event
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        global $DB;
        $DB->delete_records(exemptions::TABLE, ['groupid' => $event->objectid]);
    }
}
