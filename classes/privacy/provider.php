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
 * What the rule stores about people.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Names, exports and deletes personal data.
 *
 * Rows about a person are deleted. Where a person only acted, as staff or as the user of a printed code, the row belongs to
 * somebody else or still has to count as used, so only the name is taken out.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array Tables with rows about a person, and the fields that are exported. */
    private const ABOUT = [
        'entry' => ['roomid', 'way', 'attemptid', 'timecreated', 'timeused', 'reason'],
        'miss' => ['misses', 'waituntil'],
        'seat' => ['roomid'],
        'checked' => ['timechecked'],
        'exempt' => ['reason', 'timecreated'],
    ];

    /** @var array Fields that only name who did something: table, field, field with the time. */
    private const ACTED = [
        ['entry', 'createdby', 'timecreated'],
        ['paper', 'usedby', 'timeused'],
        ['paper', 'createdby', 'timecreated'],
        ['checked', 'checkedby', 'timechecked'],
        ['exempt', 'createdby', 'timecreated'],
        ['room', 'openedby', 'timeopened'],
    ];

    /** @var string[] Fields that hold a time. */
    private const TIMES = ['timecreated', 'timeused', 'timechecked', 'waituntil'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $tables = [];
        foreach (self::ABOUT as $table => $fields) {
            $tables[$table] = array_merge(['userid'], $fields);
        }
        foreach (self::ACTED as [$table, $field, $time]) {
            $tables[$table] = array_merge($tables[$table] ?? [], [$field, $time]);
        }
        foreach ($tables as $table => $fields) {
            $texts = [];
            foreach ($fields as $field) {
                $texts[$field] = "privacy:metadata:$field";
            }
            $collection->add_database_table("quizaccess_roomcode_$table", $texts, "privacy:metadata:$table");
        }
        return $collection;
    }

    /**
     * All fields that name a person.
     *
     * @return array[] each with table and field
     */
    private static function person_fields(): array {
        $fields = array_map(fn($table) => [$table, 'userid'], array_keys(self::ABOUT));
        foreach (self::ACTED as [$table, $field]) {
            $fields[] = [$table, $field];
        }
        return $fields;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::person_fields() as [$table, $field]) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                   JOIN {quizaccess_roomcode_" . $table . "} t ON t.quizid = cm.instance
                  WHERE t.$field = :userid",
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::quizid($userlist->get_context());
        if (!$quizid) {
            return;
        }
        foreach (self::person_fields() as [$table, $field]) {
            $sql = "SELECT $field AS userid FROM {quizaccess_roomcode_" . $table . "} WHERE quizid = :quizid AND $field > 0";
            $userlist->add_from_sql('userid', $sql, ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quizid($context);
            $data = $quizid ? array_filter(self::about($quizid, $userid) + ['actions' => self::acted($quizid, $userid)]) : [];
            if ($data) {
                writer::with_context($context)->export_data([get_string('pluginname', 'quizaccess_roomcode')], (object)$data);
            }
        }
    }

    /**
     * Rows about a person, ready to read.
     *
     * @param int $quizid
     * @param int $userid
     * @return array[] by table
     */
    private static function about(int $quizid, int $userid): array {
        global $DB;
        $rooms = $DB->get_records_menu('quizaccess_roomcode_room', ['quizid' => $quizid], '', 'id, name');
        $data = [];
        foreach (self::ABOUT as $table => $fields) {
            $data[$table] = [];
            $rows = $DB->get_records("quizaccess_roomcode_$table", ['quizid' => $quizid, 'userid' => $userid], 'id');
            foreach ($rows as $row) {
                $values = [];
                foreach ($fields as $field) {
                    $values[$field] = match (true) {
                        in_array($field, self::TIMES) => $row->$field ? transform::datetime($row->$field) : null,
                        $field === 'way' => get_string('way' . $row->way, 'quizaccess_roomcode'),
                        $field === 'roomid' => $rooms[$row->roomid] ?? null,
                        default => $row->$field,
                    };
                }
                $data[$table][] = (object)$values;
            }
        }
        return $data;
    }

    /**
     * What a person did, without naming the people it was done to.
     *
     * @param int $quizid
     * @param int $userid
     * @return \stdClass[]
     */
    private static function acted(int $quizid, int $userid): array {
        global $DB;
        $data = [];
        foreach (self::ACTED as [$table, $field, $time]) {
            $rows = $DB->get_records("quizaccess_roomcode_$table", ['quizid' => $quizid, $field => $userid], 'id', "id, $time");
            foreach ($rows as $row) {
                $data[] = (object)[
                    'action' => get_string("privacy:metadata:$field", 'quizaccess_roomcode'),
                    'list' => get_string("privacy:metadata:$table", 'quizaccess_roomcode'),
                    'time' => transform::datetime($row->$time),
                ];
            }
        }
        return $data;
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $quizid = self::quizid($context);
        if (!$quizid) {
            return;
        }
        // Without the names nothing is left of these lists. People and groups without a code are a setting, like the rooms,
        // but a setting that names people, so single people go and groups stay.
        foreach (['entry', 'miss', 'seat', 'checked'] as $table) {
            $DB->delete_records("quizaccess_roomcode_$table", ['quizid' => $quizid]);
        }
        $DB->delete_records_select('quizaccess_roomcode_exempt', 'quizid = :quizid AND userid > 0', ['quizid' => $quizid]);
        foreach (self::ACTED as [$table, $field]) {
            $DB->set_field("quizaccess_roomcode_$table", $field, 0, ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($quizid = self::quizid($context)) {
                self::delete($quizid, [(int)$contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        $quizid = self::quizid($userlist->get_context());
        if ($quizid && $userlist->get_userids()) {
            self::delete($quizid, $userlist->get_userids());
        }
    }

    /**
     * Deletes or blanks the data of people in a quiz.
     *
     * @param int $quizid
     * @param int[] $userids
     */
    private static function delete(int $quizid, array $userids): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        foreach (array_keys(self::ABOUT) as $table) {
            $DB->delete_records_select("quizaccess_roomcode_$table", "quizid = :quizid AND userid $insql", $params);
        }
        foreach (self::ACTED as [$table, $field]) {
            $DB->set_field_select("quizaccess_roomcode_$table", $field, 0, "quizid = :quizid AND $field $insql", $params);
        }
    }

    /**
     * The quiz of a context.
     *
     * @param \context $context
     * @return int 0 if the context does not belong to a quiz
     */
    private static function quizid(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('quiz', $context->instanceid) : null;
        return $cm ? (int)$cm->instance : 0;
    }
}
