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
 * Web services of Quiz room code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_roomcode_get_roster' => [
        'classname' => \quizaccess_roomcode\external\get_roster::class,
        'description' => 'Who is in and who is missing, for staff',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'quizaccess/roomcode:viewreport',
    ],
    'quizaccess_roomcode_get_status' => [
        'classname' => \quizaccess_roomcode\external\get_status::class,
        'description' => 'Whether the person who asks can start the quiz now',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_roomcode_get_wall' => [
        'classname' => \quizaccess_roomcode\external\get_wall::class,
        'description' => 'The next codes of a room, for the wall',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'quizaccess/roomcode:viewreport',
    ],
    'quizaccess_roomcode_set_checked' => [
        'classname' => \quizaccess_roomcode\external\set_checked::class,
        'description' => 'Ticks that the identity of a student was checked',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/roomcode:exempt',
    ],
    'quizaccess_roomcode_set_door' => [
        'classname' => \quizaccess_roomcode\external\set_door::class,
        'description' => 'Opens or closes the door of a room',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/roomcode:exempt',
    ],
];
