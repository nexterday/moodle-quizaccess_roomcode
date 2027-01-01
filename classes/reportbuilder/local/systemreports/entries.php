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
 * The list of entries of one quiz.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use lang_string;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\reportbuilder\local\entities\entry;

/**
 * Everybody who came in, by room and time, to read or to download.
 */
class entries extends system_report {
    #[\Override]
    protected function initialise(): void {
        $entry = new entry();
        $alias = $entry->get_table_alias('quizaccess_roomcode_entry');
        $this->set_main_table('quizaccess_roomcode_entry', $alias);
        $this->add_entity($entry);

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("JOIN {user} $useralias ON $useralias.id = $alias.userid AND $useralias.deleted = 0"));
        $staff = (new user())->set_entity_name('staff')->set_entity_title(new lang_string('letinby', 'quizaccess_roomcode'));
        $staffalias = $staff->get_table_alias('user');
        $this->add_entity($staff->add_join("LEFT JOIN {user} $staffalias ON $staffalias.id = $alias.createdby"));

        $this->restrict($alias);

        $this->add_column_from_entity('entry:timecreated');
        $this->add_column_from_entity('user:fullname');
        foreach ($user->get_identity_columns($this->get_context()) as $column) {
            $this->add_column($column);
        }
        $this->add_columns_from_entities(['entry:room', 'entry:way', 'entry:timeused', 'entry:timechecked', 'entry:reason']);
        $this->add_column_from_entity('staff:fullname')->set_title(new lang_string('letinby', 'quizaccess_roomcode'));
        $this->add_filters_from_entities([
            'user:fullname', 'entry:room', 'entry:way', 'entry:timecreated', 'entry:started', 'entry:checked',
        ]);
        $this->set_initial_sort_column('entry:timecreated', SORT_ASC);
        $this->set_downloadable(true, get_string('entrylist', 'quizaccess_roomcode'));
    }

    /**
     * Only this quiz, and only people whom the reader may see.
     *
     * @param string $alias of the entries
     */
    private function restrict(string $alias): void {
        global $DB;
        $cm = get_coursemodule_from_id('quiz', $this->get_context()->instanceid, 0, false, MUST_EXIST);
        $quizid = database::generate_param_name();
        $this->add_base_condition_sql("$alias.quizid = :$quizid", [$quizid => $cm->instance]);
        $groupids = access::visible_groups($cm, $this->get_context());
        if ($groupids === null) {
            return;
        }
        // Nobody is in the group with the id -1, so a reader without groups gets an empty list.
        $prefix = database::generate_param_name('_');
        [$insql, $params] = $DB->get_in_or_equal($groupids ?: [-1], SQL_PARAMS_NAMED, $prefix);
        $members = database::generate_alias();
        $this->add_base_condition_sql(
            "EXISTS (SELECT 1 FROM {groups_members} $members WHERE $members.userid = $alias.userid AND $members.groupid $insql)",
            $params
        );
    }

    #[\Override]
    protected function can_view(): bool {
        return $this->get_context() instanceof \context_module
            && has_capability('quizaccess/roomcode:viewreport', $this->get_context());
    }
}
