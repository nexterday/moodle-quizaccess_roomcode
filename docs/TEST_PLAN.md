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

| Measured, version 0.1.0, 1 January 2027 | Moodle 5.3, PostgreSQL | Moodle 5.0, MariaDB |
| :--- | :--- | :--- |
| Students let in | 400 of 400 | 400 of 400 |
| From the click to the first question, half of them | 0.24 s | 0.18 s |
| 95 % | 0.32 s | 0.61 s |
| Longest | 0.43 s | 0.91 s |

One computer with ten processor cores ran the web server, the database and the 400 browsers together.

## Tracing a fault

- Turn on the debugging mode of Moodle and look into the log of the web server.
- Table `quizaccess_roomcode_entry`: who came in, when, how, and which attempt took the entry. An entry with `timeused` 0 is free.
- Table `quizaccess_roomcode_room`: `state` 1 is an open door, `timeclose` is the time at which it closes by itself.
- Table `quizaccess_roomcode_miss`: wrong codes and the end of the wait.
- A right code that is refused: compare the clocks of all web servers. They may differ by less than one change of the code.
- A report needs the version of Moodle and of the plugin, the time, the room, and the text the student saw.
