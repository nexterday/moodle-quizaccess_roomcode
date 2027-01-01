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
 * The identity check of staff.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * A tick beside a name: somebody of the staff has compared face and card. It opens and stops nothing.
 */
class identity {
    /** @var string Table. */
    public const TABLE = 'quizaccess_roomcode_checked';

    /**
     * Sets or takes away the tick.
     *
     * @param access $access
     * @param int $userid
     * @param bool $checked
     */
    public static function set(access $access, int $userid, bool $checked): void {
        global $DB, $USER;
        require_capability('quizaccess/roomcode:exempt', $access->context);
        if (!$access->settings->identity || !isset(people::expected($access)[$userid])) {
            throw new \moodle_exception('choosestudent', 'quizaccess_roomcode');
        }
        $who = ['quizid' => $access->settings->quizid, 'userid' => $userid];
        $changed = gate::locked('checked:' . implode(':', $who), function () use ($who, $checked, $DB, $USER) {
            if ($DB->record_exists(self::TABLE, $who) === $checked) {
                return false;
            }
            if ($checked) {
                $DB->insert_record(self::TABLE, $who + ['checkedby' => $USER->id, 'timechecked' => time()]);
            } else {
                $DB->delete_records(self::TABLE, $who);
            }
            return true;
        });
        if ($changed) {
            \quizaccess_roomcode\event\identity_checked::create([
                'context' => $access->context,
                'relateduserid' => $userid,
                'other' => ['checked' => (int)$checked],
            ])->trigger();
        }
    }

    /**
     * Who was checked.
     *
     * @param int $quizid
     * @return int[] time by user id
     */
    public static function checked(int $quizid): array {
        global $DB;
        return $DB->get_records_menu(self::TABLE, ['quizid' => $quizid], '', 'userid, timechecked');
    }

    /**
     * Addresses of the pictures of many people.
     *
     * @param \stdClass[] $users with the fields of a user picture
     * @return string[] by user id
     */
    public static function pictures(array $users): array {
        global $DB, $PAGE;
        if (!$users) {
            return [];
        }
        // One question for all contexts. Without this each picture would ask for its own.
        [$insql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED);
        $fields = \context_helper::get_preload_record_columns_sql('ctx');
        $contexts = $DB->get_records_sql(
            "SELECT $fields FROM {context} ctx WHERE ctx.contextlevel = :level AND ctx.instanceid $insql",
            $params + ['level' => CONTEXT_USER]
        );
        array_map(fn($context) => \context_helper::preload_from_record($context), $contexts);
        return array_map(function ($user) use ($PAGE) {
            $picture = new \user_picture($user);
            $picture->size = 100;
            return $picture->get_url($PAGE)->out(false);
        }, $users);
    }
}
