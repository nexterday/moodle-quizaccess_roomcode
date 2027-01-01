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
 * The students who are expected, and where.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Puts the students of a quiz into its rooms.
 */
class people {
    /**
     * Students the person may see, with the room each belongs to.
     *
     * @param access $access
     * @param string $fields fields of the user table, with the prefix "u."
     * @return \stdClass[] by user id; roomid is 0 if several rooms are possible or none
     */
    public static function expected(access $access, string $fields = 'u.id'): array {
        // An empty list of groups would mean "no limit" in the core function.
        if ($access->groupids === []) {
            return [];
        }
        $users = get_enrolled_users(
            $access->context,
            'mod/quiz:attempt',
            $access->groupids ?? 0,
            $fields,
            '',
            0,
            0,
            true
        );
        // Who cannot even see the quiz because of its conditions is not missing.
        $users = (new \core_availability\info_module($access->quizobj->get_cm()))->filter_user_list($users);
        foreach (self::rooms_of(array_keys($users), $access->rooms) as $userid => $roomid) {
            $users[$userid]->roomid = $roomid;
        }
        return $users;
    }

    /**
     * Fields needed to show names and student numbers.
     *
     * @param bool $picture also what a picture needs
     * @return string for expected()
     */
    public static function name_fields(bool $picture = false): string {
        $fields = $picture ? \core_user\fields::for_userpic() : \core_user\fields::for_name();
        return 'u.id, u.idnumber' . $fields->excluding('id')->get_sql('u')->selects;
    }

    /**
     * Names for a list to choose from, sorted, with the student number if the person may see it.
     *
     * @param \stdClass[] $users from expected() with name_fields()
     * @param access $access
     * @return string[] by user id, not escaped
     */
    public static function labels(array $users, access $access): array {
        $number = self::shows_number($access);
        $labels = array_map(
            fn($user) => fullname($user) . ($number && $user->idnumber !== '' ? " ($user->idnumber)" : ''),
            $users
        );
        \core_collator::asort($labels);
        return $labels;
    }

    /**
     * Whether the site shows student numbers to this person.
     *
     * @param access $access
     * @return bool
     */
    public static function shows_number(access $access): bool {
        return in_array('idnumber', \core_user\fields::get_identity_fields($access->context, false));
    }

    /**
     * The room of each person, by the same order as rooms::for_user(), for many people at once.
     *
     * @param int[] $userids
     * @param \stdClass[] $rooms
     * @return int[] room id by user id, 0 if it is not clear
     */
    private static function rooms_of(array $userids, array $rooms): array {
        global $DB;
        $first = reset($rooms);
        $open = array_filter($rooms, fn($room) => !$room->groupid);
        $result = array_fill_keys($userids, count($open) === 1 ? (int)reset($open)->id : 0);
        if (!$first || !$userids) {
            return $result;
        }
        $bygroup = [];
        foreach ($rooms as $room) {
            if ($room->groupid) {
                $bygroup[$room->groupid] ??= (int)$room->id;
            }
        }
        if ($bygroup) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($bygroup));
            $members = $DB->get_recordset_select('groups_members', "groupid $insql", $params, 'id DESC', 'id, userid, groupid');
            foreach ($members as $member) {
                if (isset($result[$member->userid])) {
                    $result[$member->userid] = $bygroup[$member->groupid];
                }
            }
            $members->close();
        }
        $seats = count($rooms) > 1
            ? $DB->get_records_menu('quizaccess_roomcode_seat', ['quizid' => $first->quizid], '', 'userid, roomid') : [];
        foreach (array_intersect_key($seats, $result) as $userid => $roomid) {
            if (isset($rooms[$roomid])) {
                $result[$userid] = (int)$roomid;
            }
        }
        return $result;
    }

    /**
     * The last entry of each person that led into the quiz or still can.
     *
     * Somebody who showed a code and did not start in time has to show one again, and so is missing.
     *
     * @param access $access
     * @param int $now
     * @return \stdClass[] by user id
     */
    public static function entries(access $access, int $now): array {
        global $DB;
        $timeopen = (int)$access->quizobj->get_quiz()->timeopen;
        $fields = 'id, userid, roomid, way, timecreated, timeused';
        $entries = [];
        foreach ($DB->get_records(gate::TABLE, ['quizid' => $access->settings->quizid], 'id', $fields) as $entry) {
            if ($entry->timeused || gate::free_until($entry, $timeopen) > $now) {
                $entries[$entry->userid] = $entry;
            }
        }
        return $entries;
    }

    /**
     * How many people are in a room, and how many belong there. Who needs no code is not waited for.
     *
     * @param access $access
     * @param \stdClass $room
     * @return int[] in, all
     */
    public static function count(access $access, \stdClass $room): array {
        $users = self::expected($access);
        $entries = array_intersect_key(self::entries($access, time()), $users);
        $in = array_filter($entries, fn($entry) => (int)$entry->roomid === (int)$room->id);
        $missing = array_diff_key($users, $entries, exemptions::userids($access->settings->quizid));
        $missing = array_filter($missing, fn($user) => $user->roomid === (int)$room->id);
        return [count($in), count($in) + count($missing)];
    }
}
