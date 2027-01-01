# Test plan

What to try, with which people and data, and what has to happen. Copy the file and tick the boxes in the copy.

Tester: ______  Date: ______  Version: ______  Browser: ______  Site: ______

## Set-up

- Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB, and the plugin in `mod/quiz/accessrule/roomcode` (in Moodle 5.1 and
  later below `public/`).
- A test site only. The scripts below create people with a known password and switch web services on.
- Course, people, rooms and quiz come from one command, run in the folder of the Moodle site:

  ```
  php public/mod/quiz/accessrule/roomcode/tests/trial/seed.php
  ```

  It prints the address of the quiz and the numbers used in the other commands.

| What | How much |
| :--- | :--- |
| Course | Mechanics I: statics & strength |
| Quiz | Midterm: beams and trusses, 5 questions, separate groups, any number of attempts |
| Students | 405, in three groups of 135, `s1-<course>` to `s405-<course>` |
| Staff | `lecturer-<course>` (sees all groups), `staff1-<course>` to `staff3-<course>` (one group each) |
| Rooms | HG E 7, HG F 30 and ML D 28, one per group, doors open |
| Password | in `seed.php` |

## Automatic tests

```
vendor/bin/phpunit --testsuite quizaccess_roomcode_testsuite
```

Browser tests: `vendor/bin/behat --tags=@quizaccess_roomcode`.

A pass ends with `OK` and names no skipped test. One file alone: `vendor/bin/phpunit <path>/tests/gate_test.php`.

## Starting with a code

- [ ] **TP-01** Right code. Student, door open. Open the quiz, click "Attempt quiz", type the code of the own room. The first
  question appears. *Automatic: gate_test, rule_test.*
- [ ] **TP-02** Code with a space in the middle, and the code that was shown just before the present one. Both count.
  *Automatic: gate_test.*
- [ ] **TP-03** A code that is two changes old. Refused with a hint to type the one shown now. *Automatic: code_test.*
- [ ] **TP-04** Empty field. The form asks for the code, and it does not count as a wrong try. *Automatic: gate_test.*
- [ ] **TP-05** Five wrong codes. The fifth answer asks to wait for 60 seconds, the right code is refused during this time and
  counts afterwards. Another student is not held up. *Automatic: gate_test.*
- [ ] **TP-06** Ten wrong codes at once from ten browsers of the same person. Exactly six answers ask to wait: parallel requests
  give no extra tries. `php .../tests/trial/load.php --quiz=<id> --guess`
- [ ] **TP-07** Door closed, never opened, or closed by itself after its time. No code counts, and the text says so.
  *Automatic: gate_test.*
- [ ] **TP-08** Code of another room. Refused, and the text names the own room. It costs no try. *Automatic: gate_test.*
- [ ] **TP-09** Second attempt. It asks for a new code. *Automatic: gate_test.*
- [ ] **TP-10** Reload the page during a running attempt, close the browser and come back. No code is asked. With "ask again"
  switched on, a new session asks for a code once. *Automatic: gate_test.*
- [ ] **TP-11** Time is over while the student is away, and the quiz has a grace period. Handing in needs no code, also with "ask
  again". *Automatic: gate_test, webservice_test.*
- [ ] **TP-12** Quiz whose attempts are prepared before the opening. The prepared attempt does not begin without a code.
  *Automatic: rule_test.*
- [ ] **TP-13** Preview by a teacher. No code is asked. *Automatic: rule_test.*

## The wall

- [ ] **TP-50** Lecturer, door not opened yet. "Wall" on the quiz page, choose HG E 7, "Open the door". QR code, digits,
  the ring and "0 of 135 are in" appear. "Close the door" takes the code away. *Automatic: wall.feature, wall_test.*
- [ ] **TP-51** Watch one change. The code fades over softly, the new one counts at once, the old one for one change longer. With
  "reduce motion" in the system settings it changes without fading.
- [ ] **TP-52** Scan the code with a phone from the last row of the room, in light and in dark colours.
- [ ] **TP-53** Wall at 390, 768, 1366 and 1920 pixels, and with the sizes A- and A+. Nothing is cut off, and the bar "Next" of
  Moodle 5.3 does not cover it.
- [ ] **TP-54** Full screen. After four seconds without the mouse only the code is left; a movement brings the buttons back.
- [ ] **TP-55** Clock of the projector computer ten minutes wrong. The code is still the right one: only the server counts.
- [ ] **TP-56** Wall without JavaScript. The door can be opened, and the page loads itself again every ten seconds.
  *Automatic in part: wall.feature.*
- [ ] **TP-57** Student opens the address of the wall or calls its web service. "No permission" on both. *Automatic: wall_test.*
- [ ] **TP-58** Staff of group 1 with separate groups. Only HG E 7 is offered; the number of another room in the address is
  refused. Staff in no group get a text that says why there is no room. *Automatic: wall_test.*
- [ ] **TP-59** Two languages installed. The wall in German, while the other pages of the lecturer stay English, also after the wall
  was open for a while. *Automatic in part: wall_test.*
- [ ] **TP-63** Wall and code field in a language that is read from the right, such as Arabic. The digits keep their order: compare
  them with the wall in English, and start with what is shown.
- [ ] **TP-64** Open the door, close it, open it again. The wall shows the code of that moment, not the one from before.
  *Automatic: wall.feature.*
- [ ] **TP-65** From start to end in Firefox, in Safari on an iPhone and in Chrome: wall, wrong code, right code, scan for a laptop.

## Scan

- [ ] **TP-70** Scan with the phone, not logged in, and take a minute for the login. The code of the moment of the scan counts.
  Press "Take the quiz on this device": the quiz opens. *Automatic: scan.feature, scan_test.*
- [ ] **TP-71** Laptop: "Attempt quiz", "Use my phone to scan". Scan with the phone. The phone offers "Open the quiz on my
  computer" first. Within three seconds the laptop says "You are in"; one click starts the quiz. *Automatic: scan.feature.*
- [ ] **TP-72** Scan twice, or scan again after "You are in". The second scan does no harm and uses nothing up.
- [ ] **TP-73** Send the address behind the QR code in a chat. The preview of the chat lets nobody in: it takes one tap.
- [ ] **TP-74** Open yesterday's address. "Please scan the code on the wall once more." *Automatic in part: scan_test.*
- [ ] **TP-75** Laptop waits for the phone; take it off the network for a minute, then back. It says so and goes on by itself. End
  the session in another tab: it asks to reload the page.
- [ ] **TP-76** Shared phone: "Not you?" logs the other person out.

## Help by staff

- [ ] **TP-80** "Let somebody in" for somebody without a camera. The student starts without a code within 30 minutes.
  *Automatic: scan.feature.*
- [ ] **TP-81** "Something else" without a note is refused. *Automatic: scan.feature.*
- [ ] **TP-82** Staff of group 1 with separate groups find only the students of group 1. Without the right "exempt" the page says
  "no permission".
- [ ] **TP-83** Student with five wrong codes who has to wait: letting in by hand ends the wait. *Automatic: scan_test.*

## Several rooms

- [ ] **TP-90** "Rooms", "Make a room for each group". Each group has its room, and the single room of the beginning is gone.
  *Automatic: rooms.feature.*
- [ ] **TP-91** Two walls side by side, HG E 7 and HG F 30. Each shows its own code. A student of HG E 7 types the code of HG F 30:
  the text names the right room, and it costs no try. *Automatic: gate_test.*
- [ ] **TP-92** Delete a room in which somebody came in, one with an open door, one with unused paper codes, and the last one. Each
  stays, with the reason. *Automatic: rooms_test.*
- [ ] **TP-93** Connect a room system (see `tests/fixtures/hooks.php`) and take over its rooms twice. Nobody is there twice, and
  a renamed room keeps its code. *Automatic: rooms_test.*

## Staff view

- [ ] **TP-100** Phone, "Who is in". Filters, search and door buttons can be used with one thumb. *Automatic in part: rooms.feature.*
- [ ] **TP-101** A student enters while the list is open. The name moves from "Missing" to "In" within six seconds, and the focus
  stays where it was.
- [ ] **TP-102** A student shows a code and does not start for ten minutes. The name is under "Missing" again.
  *Automatic: rooms_test.*
- [ ] **TP-103** Everybody is in: "Nobody is missing." A course without students says so.
- [ ] **TP-104** Staff of group 1 with separate groups see group 1 only and get no page for rooms and paper codes.
  *Automatic: rooms_test.*
- [ ] **TP-105** Take the phone off the network. The page says that the list may be old, and goes on when the network is back.

## Without a code, and on paper

- [ ] **TP-110** Free the group "Zurich" from the code. Its members start at home without one, and the wall does not count them as
  missing. *Automatic: rooms_test.*
- [ ] **TP-111** Make 20 paper codes, print them and cut one out. One student comes in with it, the next one with the same code is
  refused. *Automatic: rooms.feature, rooms_test.*
- [ ] **TP-112** Paper code while the door is closed, and in the wrong room. Both are refused, and the code can still be used.
  *Automatic: rooms_test.*
- [ ] **TP-113** "Make unused codes useless" after a sheet was lost. *Automatic: rooms_test.*

## List and identity check

- [ ] **TP-130** "List" after the exam: one row for each entry with room, way, time, reason and staff. Download it as a table and
  compare the number of rows. *Automatic: lists_test.*
- [ ] **TP-131** Staff with separate groups find only their own people in the list and in the download. *Automatic: lists_test.*
- [ ] **TP-132** Write `=1+1` as a reason and open the download in a program for tables. It stays text. *Automatic: lists_test.*
- [ ] **TP-133** Switch the identity check on. Picture, name and number stand beside the button "Checked", also at 390 pixels. Tick
  30 people with the filter "Not checked". *Automatic in part: lists.feature.*
- [ ] **TP-134** Two members of staff tick the same person at once. There is one tick and one line in the log. *Automatic in part:
  lists_test.*
- [ ] **TP-135** Build a report for the site from "Entries into quiz rooms". *Automatic: entries_test.*

## Backup, deletion, next year

- [ ] **TP-140** Back up the course with user data and restore it on another site. Settings, rooms, exceptions and lists are there,
  doors are closed, and an old paper code is refused. *Automatic: backup_test.*
- [ ] **TP-141** Look into `quiz.xml` of the backup. There is no secret of a room and no paper code. *Automatic: backup_test.*
- [ ] **TP-142** Duplicate the quiz in its course. Rooms and exceptions of groups are kept. *Automatic: backup_test.*
- [ ] **TP-143** Restore into a course without the groups. The room of a missing group says "Group was deleted", and nobody gets in
  until staff choose another group. *Automatic in part: backup_test.*
- [ ] **TP-144** Set 1 day, close the quiz two days ago and run the task. Lists are empty, attempts and grades are there.
  *Automatic: retention_test.*
- [ ] **TP-145** Reset the course with quiz attempts. Nobody is in, and doors are closed. *Automatic: retention_test.*
- [ ] **TP-146** Delete a group that has a room and an exception. The staff pages still open. *Automatic in part: retention_test.*

## Outage

- [ ] **TP-120** Take the wall off the network for two minutes. It goes on changing the code, the codes count, and it says that
  there is no connection. After that it goes on by itself.
- [ ] **TP-121** The same for five minutes. After about two minutes the wall shows no code any more and says what to do.
  When the network is back, the code on the wall is the one that counts.

## Settings

- [ ] **TP-60** Each preset once: choose it, change one value, save, open the wall. *Automatic in part: wall.feature.*
- [ ] **TP-61** Administration: set a default, lock it, put one behind "Show more", and add a preset for the site. A line that
  cannot be read is refused with the line in the message. *Automatic in part: presets_test.*
- [ ] **TP-62** Change the length while the wall is open. The wall shows a code of the new length within five seconds.
  *Automatic in part: wall_test.*

## Without the page

- [ ] **TP-20** Start through the web service of the app: refused with and without the right code, with the text "start it in a web
  browser". After an entry it starts, and handing in works. `php .../tests/trial/webservice.php --quiz=<id>`.
  *Automatic in part: webservice_test.*

## Personal data

- [ ] **TP-30** Export and deletion for a student, for a member of staff and for the whole quiz. *Automatic: provider_test.*

## Real test

- [ ] **TP-40** 400 students in three rooms start within 30 seconds, each with the code of the own room. All of them see the first
  question, and every attempt has exactly one entry. Limit for a pass: nobody is refused, and nobody waits longer than three
  seconds. `php .../tests/trial/load.php --quiz=<id>`

| Measured, version 1.0.0, 1 January 2027 | Moodle 5.3, PostgreSQL | Moodle 5.0, MariaDB |
| :--- | :--- | :--- |
| Students let in | 400 of 400 | 400 of 400 |
| From the click to the first question, half of them | 0.72 s | 0.34 s |
| 95 % | 1.65 s | 1.03 s |
| Longest | 2.44 s | 1.74 s |

One computer with ten processor cores ran the web server, the database and the 400 browsers together, beside other work. An earlier
run on 5.3, with the computer overloaded, let in only 263 of 400: pages took 40 seconds, longer than many codes count.

- [ ] **TP-41** The same with ten people and real devices, which is enough for most changes: lecturer at the projector, one member of
  staff with a phone, eight students. Three type the code, three scan for their laptop, one takes the quiz on the phone, one is let in
  by hand. At the end the list has eight rows, with the right way in each.

## Tracing a fault

- Turn on the debugging mode of Moodle and look into the log of the web server.
- Table `quizaccess_roomcode_entry`: who came in, when, how, and which attempt took the entry. An entry with `timeused` 0 is free.
- Table `quizaccess_roomcode_room`: `state` 1 is an open door, `timeclose` is the time at which it closes by itself.
- Table `quizaccess_roomcode_miss`: wrong codes and the end of the wait.
- A right code that is refused: compare the clocks of all web servers. They may differ by less than one change of the code.
- A report needs the version of Moodle and of the plugin, the time, the room, and the text the student saw.
