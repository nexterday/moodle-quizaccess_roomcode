# For developers: rooms from another system

A plugin of yours can hand over rooms and seats, for instance from the room booking or the exam office. It listens to the hook
`quizaccess_roomcode\hook\collect_rooms`, which is sent when somebody with the right to manage rooms presses "Take over rooms from
the room system".

`db/hooks.php` of your plugin:

```php
$callbacks = [
    [
        'hook' => \quizaccess_roomcode\hook\collect_rooms::class,
        'callback' => [\local_ourrooms\rooms::class, 'collect'],
    ],
];
```

The callback:

```php
public static function collect(\quizaccess_roomcode\hook\collect_rooms $hook): void {
    foreach (self::rooms_of_exam($hook->quizid) as $room) {
        $hook->add_room($room->number, $room->name);
        foreach ($room->userids as $userid) {
            $hook->add_person($room->number, $userid);
        }
    }
}
```

- The first value is your own id of the room. It is how the room is found again, so names can change later.
- Somebody with a seat can only enter the room of the seat. Everybody else uses the rooms of the groups or the open ones.
- Taking over again changes names and seats. Codes stay the same, and no room is deleted.

## Web services

| Function | What it does | Right |
| --- | --- | --- |
| `quizaccess_roomcode_get_wall` | Present and coming codes of a room | `viewreport` |
| `quizaccess_roomcode_get_roster` | Who is in and who is missing | `viewreport` |
| `quizaccess_roomcode_set_door` | Open or close a door | `exempt` |
| `quizaccess_roomcode_set_checked` | Tick for a checked identity | `exempt` |
| `quizaccess_roomcode_get_status` | Whether the own phone has scanned the code | own account |

They follow the groups of the quiz in the same way as the pages.

An attempt started through `mod_quiz_start_attempt` needs the code as preflight data with the name `roomcode_code`. If it is
missing, the answer says that the quiz needs the code of the room.

## Reports

The report source "Entries into quiz rooms" is available in the report builder of the site.
