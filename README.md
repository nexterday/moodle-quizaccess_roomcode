# Quiz room code

> [!NOTE]
> I wrote this plugin because a quiz password is passed on in seconds, and I wanted to see how far a code that changes on the
> wall gets. There is no confirmed science behind it. It is made for fun.

A Moodle quiz opens only for somebody who has the code that is on the wall of the room right now.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="A quiz password is written into the class chat once, and everybody can use it for the whole exam. The code on the wall changes every 30 seconds: 402771 does not count any more, 913058 counts now, and nobody knows the next one."></picture>

Teachers switch it on in the settings of a quiz and open one page on the projector. Students scan or type. Staff see on their phone
who is in and who is missing. It needs no other server and nothing to install for students, and it asks nobody for a location.

## What happens when ...

### ... the exam begins?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-start-dark.svg"><img src="docs/images/scene-start-light.svg" width="100%" alt="The wall shows a QR code and the digits 913058. A student scans it with the phone while the quiz waits on the laptop. The phone says: you are in. The laptop says so too, and one click starts the quiz."></picture>

Staff open the door once. Students do the rest. Who has no laptop takes the quiz on the phone.

### ... somebody sends the code to a friend at home?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-chat-dark.svg"><img src="docs/images/scene-chat-light.svg" width="100%" alt="At 10 seconds past nine the wall shows 913058. One and a half minutes later somebody at home reads it in the class chat and types it. The quiz answers that this code does not count, because the wall shows 250946 by now."></picture>

Nobody has to do anything. But read the limits below: a friend who is fast enough gets in.

### ... somebody has no phone, or the projector is broken?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-nophone-dark.svg"><img src="docs/images/scene-nophone-light.svg" width="100%" alt="Without a phone a student types the digits. Who cannot do that is let in by staff: on the list on their phone Lena is missing, and the button Let in stands beside the name. Paper codes, for example 40817 55392, count once each."></picture>

Staff decide, and the list keeps who let whom in and why.

### ... a student sits in the wrong room?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-rooms-dark.svg"><img src="docs/images/scene-rooms-light.svg" width="100%" alt="Two rooms have two walls with different codes: HG E 7 shows 913058, HG F 30 shows 660214. A student of HG E 7 types the code of HG F 30 and reads: your room is HG E 7. The student goes there, or staff let the student in."></picture>

The student moves, or staff let the student in.

### ... the network fails at the projector?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-outage-dark.svg"><img src="docs/images/scene-outage-light.svg" width="100%" alt="The computer at the projector loses the network. The wall goes on with new codes for about two minutes, and they count. After that it shows no code at the moment, and staff let people in from their phone."></picture>

For a short outage nobody has to do anything. Attempts that run already are not touched.

Names, rooms and codes in the drawings are examples.

## What it cannot do

- **It does not prove who is in the room.** A code counts for two changes, with the usual setting for 30 to
  60 seconds. Two people on the phone with each other are fast enough. The plugin makes a shared password useless, not a helper in
  the room.
- **It does not prove who sits there.** For that, look at the card. A list with picture, number and a tick can be switched on.
- **Codes can be guessed, in theory.** After five wrong ones a person waits for a minute. With six digits the chance within an hour is
  about 1 in 1,700.
- **The Moodle app cannot start such a quiz.** It asks the student to use a web browser.
- **The servers of Moodle need the right time.** The clocks of phones, laptops and projectors do not matter.

## Set it up

1. Copy the folder to `mod/quiz/accessrule/roomcode`, from Moodle 5.1 on below `public/`, and open the administration once.
2. In a quiz, under "Extra restrictions on attempts", set "Only start with the code on the wall" to "Yes".
3. On the day, open "Wall" from the page of the quiz and press "Open the door".

Try it once in the real room before an exam counts on it, above all whether the code can be read from the last row.

| You want to | Page |
|:--|:--|
| Prepare and run an exam | [For teachers](docs/TEACHERS.md) |
| Help in the room | [For staff in the room](docs/STAFF.md) |
| Rights, load, deletion, backup | [For administrators](docs/ADMINISTRATORS.md) |
| Take rooms from another system | [For developers](docs/INTEGRATION.md) |
| Repeat the tests | [Test plan](docs/TEST_PLAN.md) |

## How it was tested

Version 1.0.0, all runs on 1 January 2027, on Moodle 5.0 and 5.3.

| What | How much |
|:--|:--|
| Unit tests | 83 tests with 1,341 checks, on PostgreSQL and MariaDB |
| Browser tests | 15 scenarios with 283 steps in Chrome; the way of teacher and student also in Firefox and in WebKit, the engine of Safari |
| Three rooms | 400 simulated students started within 30 seconds, all got in; half of them waited less than a second, the longest 2.4 seconds |
| Network | wall without a network for 145 seconds: the codes went on and counted |

On a computer that was overloaded with other work, pages took 40 seconds and only 263 of the 400 got in: a typed code is too old after a
minute. So try it on your own server. Not tried yet: a real lecture hall with real phones.

## Colophon

| Version | Checks | Moodle | Licence |
|:--|:--|:--|:--|
| [1.0.0](CHANGELOG.md) | [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-quizaccess_roomcode/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_roomcode/actions/workflows/ci.yml) | 5.0 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2027 [Nexterday](https://github.com/nexterday). Use at your own risk.
