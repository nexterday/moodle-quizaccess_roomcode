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

$string['adminintro'] = 'Defaults for new quizzes. "Advanced" puts a setting behind "Show more" in the form of the quiz, "Locked" keeps teachers from changing it.';
$string['askagain'] = 'Ask again after an interruption';
$string['askagain_help'] = 'With "Yes", a student who logs in again during the attempt needs the code once more, for example after a change of the computer. The attempt and its time go on.';
$string['askforopening'] = 'Somebody with the right to let people in has to open it.';
$string['backtoquiz'] = 'Back to the quiz';
$string['browserfirst'] = 'This quiz needs the code that is shown in the room. Please start it in a web browser.';
$string['busy'] = 'The server is busy at the moment. Please try again.';
$string['cachedef_waiting'] = 'Computers on which a student waits for the own phone';
$string['choosestudent'] = 'Choose a student';
$string['choosewall'] = 'Which room is this wall for?';
$string['closedoor'] = 'Close the door';
$string['closesat'] = 'The door closes at {$a}.';
$string['codefromwall'] = 'Code on the wall';
$string['codelength'] = 'Length of the code';
$string['codelength_help'] = 'More digits are harder to guess. After five wrong codes a person has to wait for a minute; the chance in the list takes this into account.

A quiz with several rooms uses at least six digits.';
$string['description'] = 'To start, you need the code that is shown in the room.';
$string['description_staff'] = 'Students need the code that is shown in the room.';
$string['display'] = 'On the wall';
$string['display_both'] = 'QR code and digits';
$string['display_digits'] = 'Only the digits';
$string['display_help'] = 'A QR code is quick for students with a phone. Digits work without a phone, and for people who cannot scan. Keep both unless you have a reason.';
$string['display_qr'] = 'Only the QR code';
$string['doorclosed'] = 'The door is closed at the moment, so no code counts. Please speak to the staff in the room.';
$string['doorisclosed'] = 'The door is closed';
$string['doorminutes'] = 'Door closes after (minutes)';
$string['doorminutes_help'] = 'The door closes by itself this many minutes after it was opened. With 0 it stays open until somebody closes it. Staff can let people in by hand at any time.';
$string['doornotopen'] = 'The door is not open yet';
$string['enabled'] = 'Only start with the code on the wall';
$string['enabled_help'] = 'Students can start an attempt only with a short code that is shown in the room and changes every few seconds. A code that is sent to somebody outside is out of date when it arrives.

Before the quiz starts, a member of staff has to open the wall and the door. Without that, nobody can start.';
$string['entercode'] = 'Please type the code that is shown in the room.';
$string['event_room_closed'] = 'Door of a room closed';
$string['event_room_opened'] = 'Door of a room opened';
$string['event_student_entered'] = 'Student came in';
$string['everyseconds'] = 'Every {$a} seconds';
$string['fullscreen'] = 'Full screen';
$string['goontocomputer'] = 'Go to your computer and start the quiz there within {$a} minutes.';
$string['how_both'] = 'Scan the picture with your phone, or open the quiz and type the digits.';
$string['how_digits'] = 'Open the quiz and type the digits.';
$string['how_qr'] = 'Scan the picture with your phone.';
$string['identity'] = 'Identity check';
$string['identity_help'] = 'Shows picture and student number beside each name in the staff view, with a tick for "checked". It changes nothing for students.';
$string['isin'] = '{$a} is in and can start now.';
$string['keepdays'] = 'Keep the lists for (days)';
$string['keepdays_help'] = 'After this time the lists of who came in when and where are deleted. Attempts and grades are not touched.';
$string['larger'] = 'Larger';
$string['lengthchance'] = '{$a->length} digits (guessed within an hour: 1 in {$a->chance})';
$string['letin'] = 'Let in';
$string['letin_how'] = 'The student needs no code and can start within {$a} minutes. Your name and the reason are stored.';
$string['letsomebodyin'] = 'Let somebody in';
$string['message'] = 'Text for students';
$string['message_help'] = 'Is shown above the field for the code, for example: "The code is on the screen at the front. If you cannot see it, raise your hand."';
$string['newcodein'] = 'New code in {$a} s';
$string['nogroup'] = 'You are in no group of this quiz, so there is no room for you to look after. Please ask the person who runs the course to add you to a group.';
$string['noroom'] = 'No room is set for you in this quiz. Please speak to the staff.';
$string['nostudents'] = 'There are no students here whom you may see.';
$string['nosuchroom'] = 'This room does not exist in this quiz, or it belongs to another group.';
$string['note_login'] = 'You are logged out. Please reload this page and log in again.';
$string['note_offline'] = 'No connection to the server. The codes you see still count; the wall goes on by itself for about two minutes.';
$string['note_refused'] = 'The server does not show this wall any more. Please reload the page.';
$string['notenabled'] = 'This quiz does not ask for a room code.';
$string['notyou'] = 'Not you?';
$string['ofarein'] = 'of {$a} are in';
$string['opendoor'] = 'Open the door';
$string['openmycomputer'] = 'Open the quiz on my computer';
$string['opensat'] = 'The quiz opens on {$a}. You do not need another code until then.';
$string['openwall'] = 'Open the wall';
$string['otherroom'] = 'This is the code of another room. Your room is: {$a}.';
$string['otherroomplain'] = 'This is the code of another room. Please speak to the staff.';
$string['period'] = 'New code';
$string['period_help'] = 'The shorter the time, the harder it is to send the code to somebody outside. The code before the present one still counts, so nobody has to hurry.

A short time makes passing on harder. It does not prevent it: a friend in the room can always send a picture.';
$string['pleasewait'] = 'Too many wrong codes. Please wait {$a} seconds, then type the code you see at that time.';
$string['pluginname'] = 'Quiz room code';
$string['preset_classroom'] = 'Classroom';
$string['preset_lecturehall'] = 'Lecture hall';
$string['preset_severalrooms'] = 'Exam in several rooms';
$string['presetdone'] = 'Settings of "{$a}" filled in. You can change each of them.';
$string['presets'] = 'Presets of this site';
$string['presets_desc'] = 'One per line, for example: <code>Lab course | period=15, display=digits, doorminutes=10</code>. Possible names: period (15, 30, 60), codelength (4, 6, 8), display (both, qr, digits), askagain (0, 1), doorminutes, identity (0, 1), keepdays. What a line does not name keeps the default above.';
$string['presetswrong'] = 'This line cannot be read: {$a}';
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
$string['qrlabel'] = 'QR code that opens the quiz';
$string['reason'] = 'Reason';
$string['reason_late'] = 'Comes late';
$string['reason_nocamera'] = 'Cannot scan or type the code';
$string['reason_other'] = 'Something else (please write a note)';
$string['reason_otherroom'] = 'Sits in another room';
$string['reasonneeded'] = 'Please write a short reason.';
$string['reasonnote'] = 'Note';
$string['room'] = 'Room';
$string['roomcode'] = 'Code of the room';
$string['roomcode:exempt'] = 'Open and close the door, and let people in without a code';
$string['roomcode:manage'] = 'Manage rooms, paper codes and people who need no code';
$string['roomcode:viewreport'] = 'Show the code on the wall and see who is in the room';
$string['running'] = 'Students in the middle of this quiz: {$a}. Changes here hold for those who start later. A new length or a new time changes the code on the wall at once.';
$string['scanagain'] = 'Please scan the code on the wall once more.';
$string['scanonly'] = 'The wall shows a QR code. Scan it with your phone. If that is not possible, please speak to the staff.';
$string['size'] = 'Size';
$string['smaller'] = 'Smaller';
$string['staffneednocode'] = 'Staff need no code. You can preview the quiz here.';
$string['startfrom'] = 'Start from';
$string['startnow'] = 'You can start now.';
$string['student'] = 'Student';
$string['takehere'] = 'Take the quiz on this device';
$string['takehereinstead'] = 'Take the quiz on this device after all';
$string['takethere'] = 'I take the quiz on another device';
$string['typeinstead'] = 'Type the code instead';
$string['usephone'] = 'Use my phone to scan';
$string['waitedlong'] = 'Nothing came from your phone. You can try again or type the code.';
$string['waitingforphone'] = 'Scan the code on the wall with your phone. This page notices it by itself.';
$string['waitlogin'] = 'This page is too old. Please reload it.';
$string['waitoffline'] = 'No connection at the moment. Trying again.';
$string['walllost'] = 'No code at the moment';
$string['walllost_how'] = 'The connection to the server is lost. Please wait, or let the staff check you in from their list.';
$string['wallof'] = 'Wall: {$a}';
$string['way1'] = 'Typed';
$string['way2'] = 'Scanned';
$string['way3'] = 'Paper code';
$string['way4'] = 'Let in by staff';
$string['wrongcode'] = 'This code does not count. It changes every few seconds, so please use the one you see now.';
$string['youare'] = 'You are <strong>{$a}</strong>.';
$string['youarein'] = 'You are in.';
