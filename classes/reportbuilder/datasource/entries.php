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
 * Source for own reports over many quizzes.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use quizaccess_roomcode\reportbuilder\local\entities\entry;

/**
 * Entries of all quizzes, for people who may build reports for the site.
 */
class entries extends datasource {
    #[\Override]
    public static function get_name(): string {
        return get_string('datasource_entries', 'quizaccess_roomcode');
    }

    #[\Override]
    protected function initialise(): void {
        $entry = new entry();
        $alias = $entry->get_table_alias('quizaccess_roomcode_entry');
        $this->set_main_table('quizaccess_roomcode_entry', $alias);
        $this->add_entity($entry);

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("JOIN {user} $useralias ON $useralias.id = $alias.userid AND $useralias.deleted = 0"));
        $course = new course();
        $coursealias = $course->get_table_alias('course');
        $this->add_entity($course->add_joins([
            "JOIN {quiz} rcquiz ON rcquiz.id = $alias.quizid",
            "JOIN {course} $coursealias ON $coursealias.id = rcquiz.course",
        ]));
        $this->add_all_from_entities();
    }

    #[\Override]
    public function get_default_columns(): array {
        return ['course:fullname', 'user:fullname', 'entry:timecreated', 'entry:room', 'entry:way'];
    }

    #[\Override]
    public function get_default_filters(): array {
        return ['course:fullname', 'user:fullname', 'entry:timecreated', 'entry:way'];
    }

    #[\Override]
    public function get_default_conditions(): array {
        return ['entry:timecreated'];
    }
}
