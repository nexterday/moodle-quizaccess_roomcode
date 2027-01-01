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
 * Deletes what is not needed any more.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

use mod_quiz\quiz_attempt;

/**
 * Lists with names go after the time the quiz has set. Attempts and grades are never touched.
 */
class retention {
    /**
     * Deletes everything that is due.
     *
     * Two dates count: the quiz has closed that long ago, and the row itself is that old. So somebody who wrote later than the
     * others is not forgotten too early, and a quiz that never closes still forgets.
     *
     * @param int $now
     * @return int number of deleted rows
     */
    public static function run(int $now): int {
        global $DB;
        $days = $DB->get_fieldset_sql('SELECT DISTINCT keepdays FROM {quizaccess_roomcode}');
        $count = 0;
        foreach ($days as $keepdays) {
            $limit = $now - max(1, (int)$keepdays) * DAYSECS;
            $params = ['keepdays' => $keepdays, 'limit' => $limit, 'limit2' => $limit];
            $due = "quizid IN (SELECT q.id FROM {quiz} q JOIN {quizaccess_roomcode} s ON s.quizid = q.id
                                WHERE s.keepdays = :keepdays AND q.timeclose < :limit)";
            foreach (self::conditions() as [$table, $condition]) {
                $select = "$due AND $condition";
                $rows = $DB->count_records_select("quizaccess_roomcode_$table", $select, $params);
                $rows && $DB->delete_records_select("quizaccess_roomcode_$table", $select, $params);
                $count += $rows;
            }
            $DB->set_field_select(rooms::TABLE, 'openedby', 0, "$due AND openedby > 0 AND timeopened < :limit2", $params);
        }
        return $count;
    }

    /**
     * What makes a row of each table old enough.
     *
     * @return string[][] table and condition
     */
    private static function conditions(): array {
        // An attempt that still runs needs its entry, or the student would have to come in again.
        $running = "NOT EXISTS (SELECT 1 FROM {quiz_attempts} a WHERE a.id = {quizaccess_roomcode_entry}.attemptid
                                   AND a.state IN ('" . quiz_attempt::IN_PROGRESS . "', '" . quiz_attempt::OVERDUE . "'))";
        // Without a closing date nobody knows when a seat or an exception is over, so these stay until staff remove them.
        $closed = 'quizid IN (SELECT id FROM {quiz} WHERE timeclose > 0)';
        return [
            ['entry', "timecreated < :limit2 AND $running"],
            ['checked', 'timechecked < :limit2'],
            ['miss', 'timemodified < :limit2'],
            ['paper', 'timecreated < :limit2'],
            ['exempt', "timecreated < :limit2 AND userid > 0 AND $closed"],
            ['seat', "quizid > 0 AND $closed"],
        ];
    }

    /**
     * Empties a quiz for the next year: nobody has come in, all doors are closed, and printed codes are useless.
     *
     * @param int $quizid
     */
    public static function reset(int $quizid): void {
        global $DB;
        foreach (['entry', 'checked', 'miss', 'paper', 'seat'] as $table) {
            $DB->delete_records("quizaccess_roomcode_$table", ['quizid' => $quizid]);
        }
        foreach (['state' => rooms::WAITING, 'openedby' => 0, 'timeopened' => 0, 'timeclose' => 0] as $field => $value) {
            $DB->set_field(rooms::TABLE, $field, $value, ['quizid' => $quizid]);
        }
    }
}
