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
 * The list of people for staff.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Who is in, who is missing and who needs no code.
 */
class roster {
    /**
     * The list as the page shows it.
     *
     * @param access $access
     * @param int $roomid only this room, 0 for all rooms the person may see
     * @param int $now
     * @return array context of the template "roster"
     */
    public static function state(access $access, int $roomid, int $now): array {
        $cmid = (int)$access->context->instanceid;
        $rooms = $access->visible_rooms();
        $several = count($access->rooms) > 1;
        $identity = (bool)$access->settings->identity;
        $users = people::expected($access, people::name_fields($identity));
        $entries = people::entries($access, $now);
        $exempt = exemptions::userids($access->settings->quizid);
        $number = people::shows_number($access);
        $names = array_map(fn($user) => fullname($user), $users);
        \core_collator::asort($names);

        $texts = ['missing' => '', 'exempt' => get_string('needsnocode', 'quizaccess_roomcode')];
        $checked = $identity ? identity::checked($access->settings->quizid) : [];
        $pictures = $identity ? identity::pictures($users) : [];
        $people = [];
        $totals = ['missing' => 0, 'in' => 0, 'exempt' => 0, 'unchecked' => 0];
        foreach ($names as $userid => $name) {
            $entry = $entries[$userid] ?? null;
            $where = $entry ? (int)$entry->roomid : $users[$userid]->roomid;
            if ($roomid && $where !== $roomid) {
                continue;
            }
            $state = $entry ? 'in' : (isset($exempt[$userid]) ? 'exempt' : 'missing');
            $totals[$state]++;
            $unchecked = $identity && $state === 'in' && !isset($checked[$userid]);
            $totals['unchecked'] += (int)$unchecked;
            $people[] = [
                'id' => $userid,
                'name' => $name,
                'number' => $number ? $users[$userid]->idnumber : '',
                'room' => $several && !$roomid ? self::room_name($access, $where) : '',
                'state' => $state,
                'text' => $entry ? self::entry_text($entry) : $texts[$state],
                'missing' => $state === 'missing',
                'picture' => $pictures[$userid] ?? '',
                'cancheck' => $identity && $state === 'in',
                'checked' => isset($checked[$userid]),
                'unchecked' => $unchecked,
                'letin' => page::url('letin', $cmid, ['user' => $userid, 'room' => $roomid])->out(false),
            ];
        }
        return [
            'people' => $people,
            'identity' => $identity,
            'canopen' => $access->can_open(),
            'rooms' => self::doors($access, $roomid ? [$rooms[$roomid]] : $rooms, $now),
        ] + $totals + ['all' => count($people), 'expected' => $totals['missing'] + $totals['in']];
    }

    /**
     * The doors with their state.
     *
     * @param access $access
     * @param \stdClass[] $rooms
     * @param int $now
     * @return array[]
     */
    private static function doors(access $access, array $rooms, int $now): array {
        $doors = [];
        foreach ($rooms as $room) {
            $open = rooms::is_open($room, $now);
            $text = get_string((int)$room->state === rooms::WAITING ? 'doornotopen' : 'doorisclosed', 'quizaccess_roomcode');
            if ($open) {
                $time = userdate($room->timeclose, get_string('strftimetime', 'langconfig'));
                $text = $room->timeclose ? get_string('closesat', 'quizaccess_roomcode', $time)
                    : get_string('doorisopen', 'quizaccess_roomcode');
            }
            $doors[] = [
                'id' => (int)$room->id,
                'name' => count($access->rooms) > 1 ? format_string((string)$room->name) : '',
                'open' => $open,
                'text' => $text,
            ];
        }
        return $doors;
    }

    /**
     * Name of a room in the list.
     *
     * @param access $access
     * @param int $roomid
     * @return string escaped already
     */
    private static function room_name(access $access, int $roomid): string {
        $room = $access->rooms[$roomid] ?? null;
        return $room ? format_string((string)$room->name) : get_string('roomunclear', 'quizaccess_roomcode');
    }

    /**
     * When and how somebody came in.
     *
     * @param \stdClass $entry
     * @return string
     */
    private static function entry_text(\stdClass $entry): string {
        $a = [
            'time' => userdate($entry->timecreated, get_string('strftimetime', 'langconfig')),
            'way' => get_string("way$entry->way", 'quizaccess_roomcode'),
        ];
        return get_string($entry->timeused ? 'inat' : 'inatnotstarted', 'quizaccess_roomcode', $a);
    }
}
