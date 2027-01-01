# For administrators

## What you need

Moodle 5.0 to 5.3, PHP 8.2 or newer, PostgreSQL or MariaDB/MySQL. No other server and no account somewhere else: the codes are
worked out by Moodle, and the picture is drawn by Moodle.

The plugin belongs into `mod/quiz/accessrule/roomcode` (from Moodle 5.1 on below `public/`). Nothing changes until a teacher
switches it on in a quiz.

## Settings

Site administration > Plugins > Activity modules > Quiz > Quiz room code. Each setting has a default for new quizzes, "Advanced"
and "Locked". "Presets of this site" adds your own lines to "Start from" in the form.

## Rights

| Right | Who has it at first | What for |
| --- | --- | --- |
| `quizaccess/roomcode:viewreport` | Teacher, non-editing teacher, manager | Wall, "Who is in", "List" |
| `quizaccess/roomcode:exempt` | Teacher, non-editing teacher, manager | Open and close the door, "Let in", "Checked" |
| `quizaccess/roomcode:manage` | Teacher, manager | Rooms, paper codes, "Without a code" |

Staff without "Access all groups" see only their own people if the quiz has separate groups. The pages for rooms, paper codes and
exceptions concern the whole quiz and stay closed to them.

## Clocks and several servers

All codes come from the clock of the web servers. Keep them in time (NTP). A difference of more than one code between two
servers makes codes fail. Nothing is kept in files on a single server.

## Load

Each wall asks for new codes every five seconds, and each open staff list every six. A computer that waits for a phone asks
every three seconds, for five minutes at most. Measured figures are in the [test plan](TEST_PLAN.md).

A typed code is judged when the server gets to it. If the server needs longer than half a minute to answer at the start of an
exam, codes are too old by then. Choose 60 seconds on a slow server, and do a trial with the real number of people.

## Deletion

The task "Delete old lists of room entries" runs each night. It deletes lists, checked identities, wrong tries and paper codes when
the quiz has been closed for the number of days set in the quiz and the row itself is that old. For a quiz without a closing date
only the age of the row counts, and single exceptions stay until somebody removes them.

A course reset that removes quiz attempts empties the lists and closes the doors. Requests for export and deletion under
"Privacy and policies" are supported.

## Backup

Settings, rooms and exceptions for groups are always in a backup; lists and exceptions for people only with user data. The
secrets behind the codes and the paper codes are never in a backup: a restored quiz has new ones, and its doors are closed.

## When something does not work

| Question | Where to look |
| --- | --- |
| All codes are refused | Clock of the servers; whether the door is open; "Who is in" |
| The picture leads to a wrong address | `$CFG->wwwroot`, and the address students use for Moodle |
| Who opened the door, who let whom in | Logs of the course, component "Quiz room code" |
| Lists are not deleted | Whether cron runs; the task in "Scheduled tasks" |
