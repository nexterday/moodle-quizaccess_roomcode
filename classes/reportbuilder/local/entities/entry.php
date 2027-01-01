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
 * Report entity: an entry into a room.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use quizaccess_roomcode\local\gate;

/**
 * When somebody came in, where and how.
 */
class entry extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['quizaccess_roomcode_entry', 'quizaccess_roomcode_room', 'quizaccess_roomcode_checked'];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entry', 'quizaccess_roomcode');
    }

    #[\Override]
    public function initialise(): base {
        foreach ($this->columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Join to the room.
     *
     * @return string
     */
    private function room_join(): string {
        $entry = $this->get_table_alias('quizaccess_roomcode_entry');
        $room = $this->get_table_alias('quizaccess_roomcode_room');
        return "LEFT JOIN {quizaccess_roomcode_room} $room ON $room.id = $entry.roomid";
    }

    /**
     * Join to the identity check.
     *
     * @return string
     */
    private function checked_join(): string {
        $entry = $this->get_table_alias('quizaccess_roomcode_entry');
        $checked = $this->get_table_alias('quizaccess_roomcode_checked');
        return "LEFT JOIN {quizaccess_roomcode_checked} $checked ON $checked.quizid = $entry.quizid " .
            "AND $checked.userid = $entry.userid";
    }

    /**
     * A column of this entity.
     *
     * @param string $name
     * @param string $text key of the title
     * @param int $type
     * @param string $field
     * @return column
     */
    private function column(string $name, string $text, int $type, string $field): column {
        return (new column($name, new lang_string($text, 'quizaccess_roomcode'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type($type)
            ->add_field($field, $name)
            ->set_is_sortable(true);
    }

    /**
     * All columns.
     *
     * @return column[]
     */
    private function columns(): array {
        $entry = $this->get_table_alias('quizaccess_roomcode_entry');
        $room = $this->get_table_alias('quizaccess_roomcode_room');
        $checked = $this->get_table_alias('quizaccess_roomcode_checked');
        $time = [format::class, 'userdate'];
        $short = get_string('strftimedatetimeshort', 'langconfig');
        return [
            $this->column('timecreated', 'timein', column::TYPE_TIMESTAMP, "$entry.timecreated")->add_callback($time, $short),
            $this->column('room', 'room', column::TYPE_TEXT, "$room.name")
                ->add_join($this->room_join())
                ->add_callback(static fn(?string $name): string => format_string((string)$name)),
            // The number stands for a word, so a sum or an average would mean nothing.
            $this->column('way', 'way', column::TYPE_INTEGER, "$entry.way")
                ->set_disabled_aggregation(['avg', 'max', 'min', 'sum'])
                ->add_callback(static fn(?int $way): string => self::ways()[$way] ?? ''),
            $this->column('reason', 'reason', column::TYPE_TEXT, "$entry.reason")
                ->add_callback(static fn(?string $reason): string => s((string)$reason)),
            // An entry that no attempt took has no time here.
            $this->column('timeused', 'timestarted', column::TYPE_TIMESTAMP, "NULLIF($entry.timeused, 0)")
                ->add_callback($time, $short),
            $this->column('timechecked', 'identitychecked', column::TYPE_TIMESTAMP, "$checked.timechecked")
                ->add_join($this->checked_join())
                ->add_callback($time, $short),
        ];
    }

    /**
     * All filters.
     *
     * @return filter[]
     */
    private function filters(): array {
        $entry = $this->get_table_alias('quizaccess_roomcode_entry');
        $room = $this->get_table_alias('quizaccess_roomcode_room');
        $checked = $this->get_table_alias('quizaccess_roomcode_checked');
        $filters = [
            [date::class, 'timecreated', 'timein', "$entry.timecreated", ''],
            [text::class, 'room', 'room', "$room.name", $this->room_join()],
            [select::class, 'way', 'way', "$entry.way", ''],
            [boolean_select::class, 'started', 'hasstarted', "CASE WHEN $entry.timeused > 0 THEN 1 ELSE 0 END", ''],
            [
                boolean_select::class,
                'checked',
                'identitychecked',
                "CASE WHEN $checked.id IS NULL THEN 0 ELSE 1 END",
                $this->checked_join(),
            ],
        ];
        return array_map(function (array $row): filter {
            [$class, $name, $text, $field, $join] = $row;
            $filter = new filter($class, $name, new lang_string($text, 'quizaccess_roomcode'), $this->get_entity_name(), $field);
            $filter->add_joins($this->get_joins());
            if ($join !== '') {
                $filter->add_join($join);
            }
            return $name === 'way' ? $filter->set_options_callback(static fn(): array => self::ways()) : $filter;
        }, $filters);
    }

    /**
     * Names of the ways in.
     *
     * @return string[]
     */
    private static function ways(): array {
        $names = [];
        foreach ([gate::TYPED, gate::SCANNED, gate::PAPER, gate::BYHAND] as $way) {
            $names[$way] = get_string("way$way", 'quizaccess_roomcode');
        }
        return $names;
    }
}
