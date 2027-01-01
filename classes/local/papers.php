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
 * Printed codes for one use each.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * For a projector that fails and for people without a device to scan.
 *
 * Only a hash is stored, so nobody can read the codes again, not even from the database. They are seen once, when they are
 * made. They have ten digits, more than any code on the wall, so the two are never mixed up.
 */
class papers {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_paper';

    /** @var int Digits of a code. */
    public const LENGTH = 10;

    /** @var int Most codes made at once. */
    public const MOST = 300;

    /**
     * Makes new codes.
     *
     * @param access $access
     * @param \stdClass $room
     * @param int $count
     * @return string[] codes as they are printed
     */
    public static function make(access $access, \stdClass $room, int $count): array {
        global $DB, $USER;
        $codes = $rows = [];
        while (count($codes) < min($count, self::MOST)) {
            $code = str_pad((string)random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
            $hash = self::hash($room, $code);
            if (isset($rows[$hash]) || $DB->record_exists(self::TABLE, ['quizid' => $room->quizid, 'codehash' => $hash])) {
                continue;
            }
            $codes[] = substr($code, 0, 5) . ' ' . substr($code, 5);
            $rows[$hash] = [
                'quizid' => $room->quizid,
                'roomid' => $room->id,
                'codehash' => $hash,
                'createdby' => $USER->id,
                'timecreated' => time(),
            ];
        }
        $DB->insert_records(self::TABLE, $rows);
        \quizaccess_roomcode\event\papers_printed::create([
            'context' => $access->context,
            'objectid' => $room->id,
            'other' => ['count' => count($codes)],
        ])->trigger();
        return $codes;
    }

    /**
     * Whether a text can be a printed code at all.
     *
     * @param string $input
     * @return bool
     */
    public static function looks_like(string $input): bool {
        return strlen($input) === self::LENGTH && ctype_digit($input);
    }

    /**
     * Finds the row of a code.
     *
     * @param \stdClass[] $rooms
     * @param string $input
     * @return \stdClass|null
     */
    public static function find(array $rooms, string $input): ?\stdClass {
        global $DB;
        $hashes = array_map(fn($room) => self::hash($room, $input), $rooms);
        if (!$hashes) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($hashes), SQL_PARAMS_NAMED);
        $params['quizid'] = reset($rooms)->quizid;
        foreach ($DB->get_records_select(self::TABLE, "quizid = :quizid AND codehash $insql", $params) as $row) {
            if (($hashes[$row->roomid] ?? '') === $row->codehash) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Uses a code up. Two people with the same sheet may come in the same second.
     *
     * @param int $id
     * @param int $userid
     * @param int $now
     * @return bool false if it was used before
     */
    public static function take(int $id, int $userid, int $now): bool {
        global $DB;
        return gate::locked("paper:$id", function () use ($id, $userid, $now, $DB) {
            if (!$DB->record_exists(self::TABLE, ['id' => $id, 'timeused' => 0])) {
                return false;
            }
            return $DB->update_record(self::TABLE, ['id' => $id, 'usedby' => $userid, 'timeused' => $now]);
        });
    }

    /**
     * Makes all codes of a room useless that nobody has used, for instance after a sheet was lost.
     *
     * @param \stdClass $room
     */
    public static function void(\stdClass $room): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['roomid' => $room->id, 'timeused' => 0]);
    }

    /**
     * Numbers for each room.
     *
     * @param int $quizid
     * @return \stdClass[] by room id, with the fields made and used
     */
    public static function counts(int $quizid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT roomid, COUNT(1) AS made, SUM(CASE WHEN timeused > 0 THEN 1 ELSE 0 END) AS used
               FROM {quizaccess_roomcode_paper}
              WHERE quizid = ?
           GROUP BY roomid",
            [$quizid]
        );
    }

    /**
     * The stored form. The secret of the room is part of it, so a stolen table of hashes cannot simply be tried out.
     *
     * @param \stdClass $room
     * @param string $code ten digits
     * @return string
     */
    private static function hash(\stdClass $room, string $code): string {
        return hash_hmac('sha256', "paper:$room->id:$code", $room->secret);
    }
}
