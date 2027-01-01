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
 * What a member of staff may see and do in one quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

use mod_quiz\quiz_settings;

/**
 * The checks that every page and every web service for staff needs: the rule is on, the person has the right, and the room
 * belongs to this quiz and to the groups of the person.
 */
class access {
    /** @var quiz_settings Quiz. */
    public readonly quiz_settings $quizobj;

    /** @var \context_module Context of the quiz. */
    public readonly \context_module $context;

    /** @var \stdClass Settings of the rule. */
    public readonly \stdClass $settings;

    /** @var int[]|null Groups the person may see, null for everybody. An empty list means nobody. */
    public readonly ?array $groupids;

    /** @var \stdClass[] Rooms of the quiz, by id. */
    public readonly array $rooms;

    /**
     * Checks the right. Callers have checked the login before.
     *
     * @param int $cmid
     * @param string $capability without the name of the plugin
     */
    public function __construct(int $cmid, string $capability) {
        global $USER;
        $this->quizobj = quiz_settings::create_for_cmid($cmid, (int)$USER->id);
        $this->context = $this->quizobj->get_context();
        require_capability("quizaccess/roomcode:$capability", $this->context);
        $this->settings = settings::from_quiz($this->quizobj->get_quiz());
        if (!$this->settings->enabled) {
            throw new \moodle_exception('notenabled', 'quizaccess_roomcode', $this->quizobj->view_url());
        }
        $this->groupids = self::visible_groups($this->quizobj->get_cm(), $this->context);
        $this->rooms = rooms::all($this->settings->quizid);
    }

    /**
     * The groups whose people the current user may see.
     *
     * @param \stdClass|\cm_info $cm
     * @param \context_module $context
     * @return int[]|null null for everybody
     */
    public static function visible_groups($cm, \context_module $context): ?array {
        global $USER;
        $separate = groups_get_activity_groupmode($cm) == SEPARATEGROUPS;
        if (!$separate || has_capability('moodle/site:accessallgroups', $context)) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_all_groups($cm->course, $USER->id, $cm->groupingid)));
    }

    /**
     * Rooms the person may see: those of the own groups and those for everybody.
     *
     * @return \stdClass[] by id
     */
    public function visible_rooms(): array {
        if ($this->groupids === null) {
            return $this->rooms;
        }
        if (!$this->groupids) {
            return [];
        }
        return array_filter($this->rooms, fn($room) => !$room->groupid || in_array((int)$room->groupid, $this->groupids, true));
    }

    /**
     * One room, if it belongs to this quiz and the person may see it.
     *
     * @param int $roomid
     * @return \stdClass
     */
    public function room(int $roomid): \stdClass {
        return $this->visible_rooms()[$roomid] ?? throw new \moodle_exception('nosuchroom', 'quizaccess_roomcode');
    }

    /**
     * Stops people who see only some groups. Rooms, exemptions and paper codes belong to the whole quiz.
     */
    public function require_all_groups(): void {
        if ($this->groupids !== null) {
            throw new \moodle_exception('needallgroups', 'quizaccess_roomcode', $this->quizobj->view_url());
        }
    }

    /**
     * Whether the person may open doors and let people in.
     *
     * @return bool
     */
    public function can_open(): bool {
        return has_capability('quizaccess/roomcode:exempt', $this->context);
    }

    /**
     * Opens or closes the door of a room.
     *
     * @param \stdClass $room from room()
     * @param bool $open
     * @return \stdClass the room as it is now
     */
    public function set_door(\stdClass $room, bool $open): \stdClass {
        global $USER;
        require_capability('quizaccess/roomcode:exempt', $this->context);
        $before = rooms::is_open($room, time());
        $room = $open ? rooms::open($room, $this->settings->doorminutes, (int)$USER->id, time()) : rooms::close($room);
        if ($before !== $open) {
            $class = $open ? \quizaccess_roomcode\event\room_opened::class : \quizaccess_roomcode\event\room_closed::class;
            $class::create(['context' => $this->context, 'objectid' => $room->id])->trigger();
        }
        return $room;
    }
}
