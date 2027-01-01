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
 * English texts of Quiz room code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['browserfirst'] = 'This quiz needs the code that is shown in the room. Please start it in a web browser.';
$string['busy'] = 'The server is busy at the moment. Please try again.';
$string['codefromwall'] = 'Code on the wall';
$string['description'] = 'To start, you need the code that is shown in the room.';
$string['doorclosed'] = 'The door is closed at the moment, so no code counts. Please speak to the staff in the room.';
$string['enabled'] = 'Only start with the code on the wall';
$string['enabled_help'] = 'Students can start an attempt only with a short code that is shown in the room and changes every few seconds. A code that is sent to somebody outside is out of date when it arrives.

Before the quiz starts, a member of staff has to open the wall and the door. Without that, nobody can start.';
$string['entercode'] = 'Please type the code that is shown in the room.';
$string['noroom'] = 'No room is set for you in this quiz. Please speak to the staff.';
$string['otherroom'] = 'This is the code of another room. Your room is: {$a}.';
$string['otherroomplain'] = 'This is the code of another room. Please speak to the staff.';
$string['pleasewait'] = 'Too many wrong codes. Please wait {$a} seconds, then type the code you see at that time.';
$string['pluginname'] = 'Quiz room code';
$string['privacy:metadata:attemptid'] = 'The attempt that was started';
$string['privacy:metadata:checked'] = 'People whose identity was checked';
$string['privacy:metadata:checkedby'] = 'The member of staff who checked the identity';
$string['privacy:metadata:createdby'] = 'The member of staff';
$string['privacy:metadata:entry'] = 'When a person came in, in which room and how';
$string['privacy:metadata:exempt'] = 'People who need no code';
$string['privacy:metadata:miss'] = 'Wrong codes of a person, for the wait after too many of them';
$string['privacy:metadata:misses'] = 'The number of wrong codes';
$string['privacy:metadata:openedby'] = 'The member of staff who opened the door';
$string['privacy:metadata:paper'] = 'Printed codes and who used them';
$string['privacy:metadata:reason'] = 'The reason given by staff';
$string['privacy:metadata:room'] = 'Rooms, and who opened the door';
$string['privacy:metadata:roomid'] = 'The room';
$string['privacy:metadata:seat'] = 'The room another system has given to a person';
$string['privacy:metadata:timechecked'] = 'The time of the check';
$string['privacy:metadata:timecreated'] = 'The time';
$string['privacy:metadata:timeopened'] = 'The time the door was opened';
$string['privacy:metadata:timeused'] = 'The time of use';
$string['privacy:metadata:usedby'] = 'The person who used the code';
$string['privacy:metadata:userid'] = 'The person';
$string['privacy:metadata:waituntil'] = 'The end of the wait';
$string['privacy:metadata:way'] = 'How the person came in';
$string['roomcode'] = 'Code of the room';
$string['roomcode:exempt'] = 'Open and close the door, and let people in without a code';
$string['roomcode:manage'] = 'Manage rooms, paper codes and people who need no code';
$string['roomcode:viewreport'] = 'Show the code on the wall and see who is in the room';
$string['way1'] = 'Typed';
$string['way2'] = 'Scanned';
$string['way3'] = 'Paper code';
$string['way4'] = 'Let in by staff';
$string['wrongcode'] = 'This code does not count. It changes every few seconds, so please type the one you see now.';
