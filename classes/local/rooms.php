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
}
