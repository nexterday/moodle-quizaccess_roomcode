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
 * Hook: another plugin reports rooms and who sits there.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\hook;

use core\attribute\label;
use core\attribute\tags;

/**
 * Sent when somebody presses "Take over rooms" on the page of the rooms.
 */
#[label('Collects the rooms of a quiz and the people in them from another system')]
#[tags('quiz')]
final class collect_rooms {
    /** @var string[] Names by external id. */
    private array $rooms = [];

    /** @var string[] External id of the room by user id. */
    private array $people = [];

    /**
     * Constructor.
     *
     * @param int $quizid
     * @param \context_module $context
     */
    public function __construct(
        /** @var int Quiz. */
        public readonly int $quizid,
        /** @var \context_module Context of the quiz. */
        public readonly \context_module $context,
    ) {
    }

    /**
     * Reports a room.
     *
     * @param string $externalid id in the other system, at most 100 characters
     * @param string $name as it appears on the wall
     */
    public function add_room(string $externalid, string $name): void {
        $name = trim(\core_text::substr(clean_param($name, PARAM_TEXT), 0, 100));
        if ($externalid === '' || \core_text::strlen($externalid) > 100 || $name === '') {
            throw new \coding_exception('A room needs an id of at most 100 characters and a name.');
        }
        $this->rooms[$externalid] = $name;
    }

    /**
     * Puts somebody into a room that was reported before. The last room counts.
     *
     * @param string $externalid
     * @param int $userid
     */
    public function add_person(string $externalid, int $userid): void {
        if (!isset($this->rooms[$externalid])) {
            throw new \coding_exception('Report the room before its people.');
        }
        $this->people[$userid] = $externalid;
    }

    /**
     * Rooms reported so far.
     *
     * @return string[] names by external id
     */
    public function get_rooms(): array {
        return $this->rooms;
    }

    /**
     * People reported so far.
     *
     * @return string[] external id by user id
     */
    public function get_people(): array {
        return $this->people;
    }
}
