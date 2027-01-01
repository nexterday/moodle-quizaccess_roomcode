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
 * People and groups who need no code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * For instance a group that writes the exam from somewhere else.
 */
class exemptions {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_exempt';

    /**
     * Adds a person or a group. Somebody who is on the list already gets the new reason.
     *
     * @param access $access
     * @param int $userid 0 for a group
     * @param int $groupid 0 for a person
     * @param string $reason
     */
    public static function add(access $access, int $userid, int $groupid, string $reason): void {
        global $DB, $USER;
        $who = ['quizid' => $access->settings->quizid, 'userid' => $userid, 'groupid' => $groupid];
        $new = ['reason' => \core_text::substr($reason, 0, 255), 'createdby' => (int)$USER->id, 'timecreated' => time()];
        $id = gate::locked('exempt:' . implode(':', $who), function () use ($who, $new, $DB) {
            $id = $DB->get_field(self::TABLE, 'id', $who);
            if ($id) {
                $DB->update_record(self::TABLE, ['id' => $id] + $new);
                return $id;
            }
            return $DB->insert_record(self::TABLE, $who + $new);
        });
        self::event(\quizaccess_roomcode\event\exemption_added::class, $access, $id, $userid, $groupid);
    }

    /**
     * Takes somebody off the list. An attempt that runs already goes on.
     *
     * @param access $access
     * @param int $id
     */
    public static function remove(access $access, int $id): void {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $id, 'quizid' => $access->settings->quizid]);
        if ($row) {
            $DB->delete_records(self::TABLE, ['id' => $row->id]);
            self::event(\quizaccess_roomcode\event\exemption_removed::class, $access, $row->id, $row->userid, $row->groupid);
        }
    }

    /**
     * Writes the log.
     *
     * @param string $class
     * @param access $access
     * @param int $id
     * @param int $userid
     * @param int $groupid
     */
    private static function event(string $class, access $access, int $id, int $userid, int $groupid): void {
        $class::create([
            'context' => $access->context,
            'objectid' => $id,
            'relateduserid' => $userid ?: null,
            'other' => ['groupid' => $groupid],
        ])->trigger();
    }

    /**
     * All rows of a quiz, newest first.
     *
     * @param int $quizid
     * @return \stdClass[]
     */
    public static function all(int $quizid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['quizid' => $quizid], 'id DESC');
    }

    /**
     * Everybody who needs no code, alone or through a group.
     *
     * @param int $quizid
     * @return int[] user ids as keys
     */
    public static function userids(int $quizid): array {
        global $DB;
        $alone = $DB->get_records_select_menu(self::TABLE, 'quizid = ? AND userid > 0', [$quizid], '', 'userid, id');
        $groups = $DB->get_records_sql_menu(
            "SELECT DISTINCT gm.userid, 1 AS yes
               FROM {groups_members} gm
               JOIN {quizaccess_roomcode_exempt} e ON e.groupid = gm.groupid
              WHERE e.quizid = ? AND e.groupid > 0",
            [$quizid]
        );
        return $alone + $groups;
    }
}
