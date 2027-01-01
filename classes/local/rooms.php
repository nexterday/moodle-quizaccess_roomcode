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
 * The rooms of a quiz and their doors.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Creates rooms, opens and closes their doors, and says which room belongs to whom.
 */
class rooms {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_room';

    /** @var int The door was never opened. */
    public const WAITING = 0;

    /** @var int The door is open, codes count. */
    public const OPEN = 1;

    /** @var int The door was closed. */
    public const CLOSED = 2;

    /**
     * All rooms of a quiz, oldest first. A quiz without rooms gets its single one here.
     *
     * @param int $quizid
     * @return \stdClass[] by id
     */
    public static function all(int $quizid): array {
        global $DB;
        $rooms = $DB->get_records(self::TABLE, ['quizid' => $quizid], 'id');
        if ($rooms) {
            return $rooms;
        }
        // A whole class can come first. The lock and the second look keep it from making several rooms.
        return gate::locked("rooms:$quizid", function () use ($quizid, $DB) {
            if (!$DB->record_exists(self::TABLE, ['quizid' => $quizid])) {
                self::create($quizid, '');
            }
            return $DB->get_records(self::TABLE, ['quizid' => $quizid], 'id');
        });
    }

    /**
     * Adds a room. Its door is closed until staff open it.
     *
     * @param int $quizid
     * @param string $name
     * @param int $groupid
     * @param string|null $externalid
     * @return int id
     */
    public static function create(int $quizid, string $name, int $groupid = 0, ?string $externalid = null): int {
        global $DB;
        return (int)$DB->insert_record(self::TABLE, [
            'quizid' => $quizid,
            'name' => $name,
            'secret' => code::new_secret(),
            'groupid' => $groupid,
            'externalid' => $externalid,
            'state' => self::WAITING,
        ]);
    }

    /**
     * Whether codes of this room count now.
     *
     * The door closes by itself through this comparison, so it does not depend on cron.
     *
     * @param \stdClass $room
     * @param int $now
     * @return bool
     */
    public static function is_open(\stdClass $room, int $now): bool {
        return (int)$room->state === self::OPEN && (!$room->timeclose || $room->timeclose > $now);
    }

    /**
     * Opens a door. Opening an open door changes nothing, so a repeated request does not move the closing time.
     *
     * @param \stdClass $room
     * @param int $minutes the door closes by itself after this time, 0 never
     * @param int $userid
     * @param int $now
     * @return \stdClass the room as it is now
     */
    public static function open(\stdClass $room, int $minutes, int $userid, int $now): \stdClass {
        global $DB;
        if (!self::is_open($room, $now)) {
            $room->state = self::OPEN;
            $room->openedby = $userid;
            $room->timeopened = $now;
            $room->timeclose = $minutes ? $now + $minutes * MINSECS : 0;
            $fields = ['id', 'state', 'openedby', 'timeopened', 'timeclose'];
            $DB->update_record(self::TABLE, array_intersect_key((array)$room, array_flip($fields)));
        }
        return $room;
    }

    /**
     * Closes a door.
     *
     * @param \stdClass $room
     * @return \stdClass the room as it is now
     */
    public static function close(\stdClass $room): \stdClass {
        global $DB;
        if ((int)$room->state !== self::CLOSED) {
            $room->state = self::CLOSED;
            $DB->set_field(self::TABLE, 'state', self::CLOSED, ['id' => $room->id]);
        }
        return $room;
    }

    /**
     * The rooms a person may enter.
     *
     * A seat given by another system comes first, then rooms of the groups of the person, then rooms for everybody. Who
     * has a room of the own group does not get in through the others; staff can still let the person in by hand.
     *
     * @param \stdClass[] $rooms all rooms of the quiz
     * @param int $userid
     * @return \stdClass[] by id
     */
    public static function for_user(array $rooms, int $userid): array {
        global $DB;
        $first = reset($rooms);
        if (!$first) {
            return [];
        }
        if (count($rooms) > 1) {
            $seat = (int)$DB->get_field('quizaccess_roomcode_seat', 'roomid', ['quizid' => $first->quizid, 'userid' => $userid]);
            if ($seat && isset($rooms[$seat])) {
                return [$seat => $rooms[$seat]];
            }
        }
        $own = array_filter($rooms, fn($room) => $room->groupid && groups_is_member($room->groupid, $userid));
        return $own ?: array_filter($rooms, fn($room) => !$room->groupid);
    }

    /**
     * Adds a room by hand.
     *
     * The single room without a name that each quiz begins with goes if nobody has used it. Else it gets a name.
     *
     * @param \stdClass[] $rooms all rooms of the quiz
     * @param string $name
     * @param int $groupid
     */
    public static function add(array $rooms, string $name, int $groupid): void {
        $quizid = (int)reset($rooms)->quizid;
        gate::locked("rooms:$quizid", function () use ($rooms, $quizid, $name, $groupid) {
            self::create($quizid, $name, $groupid);
            self::settle_nameless($rooms);
        });
    }

    /**
     * Makes a room for each group that has none.
     *
     * @param \stdClass[] $rooms all rooms of the quiz
     * @param string[] $groups names by id
     * @return int number of new rooms
     */
    public static function from_groups(array $rooms, array $groups): int {
        $quizid = (int)reset($rooms)->quizid;
        $missing = array_diff_key($groups, array_flip(array_column($rooms, 'groupid')));
        return gate::locked("rooms:$quizid", function () use ($rooms, $quizid, $missing) {
            foreach (array_keys($missing) as $groupid) {
                // The stored name of the group, not the one that is ready for the page.
                $name = \core_text::substr((string)groups_get_group_name($groupid), 0, 100);
                self::create($quizid, trim(clean_param($name, PARAM_TEXT)) ?: (string)$groupid, $groupid);
            }
            $missing && self::settle_nameless($rooms);
            return count($missing);
        });
    }

    /**
     * Gives the first room a name or removes it, once there are others.
     *
     * @param \stdClass[] $rooms
     */
    private static function settle_nameless(array $rooms): void {
        global $DB;
        foreach ($rooms as $room) {
            if ((string)$room->name !== '') {
                continue;
            }
            if (self::why_kept($room) === null) {
                self::remove($room);
            } else {
                $DB->set_field(self::TABLE, 'name', get_string('firstroom', 'quizaccess_roomcode'), ['id' => $room->id]);
            }
        }
    }

    /**
     * Changes name and group.
     *
     * @param \stdClass $room
     * @param string $name
     * @param int $groupid
     */
    public static function change(\stdClass $room, string $name, int $groupid): void {
        global $DB;
        $DB->update_record(self::TABLE, ['id' => $room->id, 'name' => $name, 'groupid' => $groupid]);
    }

    /**
     * Why a room cannot go.
     *
     * @param \stdClass $room
     * @return string|null text, or null if it can
     */
    public static function why_kept(\stdClass $room): ?string {
        global $DB;
        if (self::is_open($room, time())) {
            return get_string('roomisopen', 'quizaccess_roomcode');
        }
        if ($DB->record_exists(gate::TABLE, ['roomid' => $room->id])) {
            return get_string('roomhasentries', 'quizaccess_roomcode');
        }
        // Printed sheets may be on their way to the room already.
        $papers = $DB->record_exists(papers::TABLE, ['roomid' => $room->id, 'timeused' => 0]);
        return $papers ? get_string('roomhaspapers', 'quizaccess_roomcode') : null;
    }

    /**
     * Deletes a room, unless it is needed.
     *
     * @param \stdClass $room
     * @return string|null text with the reason if it stays
     */
    public static function delete(\stdClass $room): ?string {
        return gate::locked("rooms:$room->quizid", function () use ($room) {
            global $DB;
            if ($DB->count_records(self::TABLE, ['quizid' => $room->quizid]) < 2) {
                return get_string('lastroom', 'quizaccess_roomcode');
            }
            $why = self::why_kept($room);
            if ($why === null) {
                self::remove($room);
            }
            return $why;
        });
    }

    /**
     * Removes a room with all that belongs to it.
     *
     * @param \stdClass $room
     */
    public static function remove(\stdClass $room): void {
        global $DB;
        $DB->delete_records(papers::TABLE, ['roomid' => $room->id]);
        $DB->delete_records(seats::TABLE, ['roomid' => $room->id]);
        $DB->delete_records(self::TABLE, ['id' => $room->id]);
    }
}
