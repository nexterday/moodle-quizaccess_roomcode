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
 * Rooms and people from another system.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

use quizaccess_roomcode\hook\collect_rooms;

/**
 * Takes over what other plugins report through the hook.
 */
class seats {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_seat';

    /**
     * Whether another plugin can report rooms.
     *
     * @return bool
     */
    public static function available(): bool {
        return (bool)\core\di::get(\core\hook\manager::class)->get_callbacks_for_hook(collect_rooms::class);
    }

    /**
     * Asks the other system and takes over its rooms and people.
     *
     * Rooms made by hand stay. A room that has vanished in the other system goes only if nobody has come in there.
     *
     * @param access $access
     * @return int[] number of rooms and of people
     */
    public static function update(access $access): array {
        $quizid = (int)$access->settings->quizid;
        $hook = new collect_rooms($quizid, $access->context);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $reported = $hook->get_rooms();
        if (!$reported) {
            // An empty answer is more likely a fault than an exam without rooms.
            throw new \moodle_exception('noroomsreported', 'quizaccess_roomcode');
        }
        $students = get_enrolled_users($access->context, 'mod/quiz:attempt', 0, 'u.id');
        $seats = array_intersect_key($hook->get_people(), $students);
        return gate::locked("rooms:$quizid", fn() => self::store($quizid, $reported, $seats));
    }

    /**
     * Writes rooms and seats.
     *
     * @param int $quizid
     * @param string[] $reported names by external id
     * @param string[] $seats external id by user id
     * @return int[] number of rooms and of people
     */
    private static function store(int $quizid, array $reported, array $seats): array {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $ids = [];
        foreach ($DB->get_records(rooms::TABLE, ['quizid' => $quizid]) as $room) {
            $external = (string)$room->externalid;
            if ($external !== '' && isset($reported[$external])) {
                $ids[$external] = (int)$room->id;
                $DB->set_field(rooms::TABLE, 'name', $reported[$external], ['id' => $room->id]);
            } else if (($external !== '' || (string)$room->name === '') && !rooms::why_kept($room)) {
                rooms::remove($room);
            }
        }
        foreach (array_diff_key($reported, $ids) as $external => $name) {
            $ids[$external] = rooms::create($quizid, $name, 0, (string)$external);
        }
        $DB->delete_records(self::TABLE, ['quizid' => $quizid]);
        $rows = [];
        foreach ($seats as $userid => $external) {
            $rows[] = ['quizid' => $quizid, 'roomid' => $ids[$external], 'userid' => $userid];
        }
        $DB->insert_records(self::TABLE, $rows);
        $transaction->allow_commit();
        return [count($reported), count($rows)];
    }
}
