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
 * Restore of the room code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_roomcode\local\exemptions;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\identity;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Reads what the backup wrote. A backup file can be edited by hand, so each value is checked as if it came from a form.
 *
 * Rooms get new secrets and closed doors. Ids that lead nowhere are never kept, as they could point to somebody else here.
 */
class restore_quizaccess_roomcode_subplugin extends restore_mod_quiz_access_subplugin {
    /** @var int A group that does not exist, for a room whose group did not come along. Nobody gets in, until staff change it. */
    private const NO_GROUP = -1;

    /** @var int[] New rooms by old id. */
    private array $rooms = [];

    /** @var int[] Old attempts by id of the new entry. */
    private array $attempts = [];

    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $paths = [];
        foreach (['settings', 'room', 'exempt', 'entry', 'seat', 'checked'] as $name) {
            $paths[] = new restore_path_element("roomcode_$name", $this->get_pathfor("/roomcode_$name"));
        }
        return $paths;
    }

    /**
     * Settings.
     *
     * @param array $data
     */
    public function process_roomcode_settings($data): void {
        global $DB;
        $quizid = $this->get_new_parentid('quiz');
        $DB->delete_records(settings::TABLE, ['quizid' => $quizid]);
        $row = ['quizid' => $quizid, 'format' => settings::FORMAT, 'timemodified' => time()];
        $DB->insert_record(settings::TABLE, settings::clean((array)$data) + $row);
    }

    /**
     * A room.
     *
     * @param array $data
     */
    public function process_roomcode_room($data): void {
        $data = (object)$data;
        $groupid = empty($data->groupid) ? 0 : ($this->group((int)$data->groupid) ?: self::NO_GROUP);
        $external = $this->text($data->externalid ?? '', 100);
        $this->rooms[(int)$data->id] = rooms::create(
            (int)$this->get_new_parentid('quiz'),
            $this->text($data->name ?? '', 100),
            $groupid,
            $external === '' ? null : $external
        );
    }

    /**
     * Somebody who needs no code.
     *
     * @param array $data
     */
    public function process_roomcode_exempt($data): void {
        global $DB;
        $data = (object)$data;
        $userid = $this->user($data->userid ?? 0);
        $groupid = $userid ? 0 : $this->group((int)($data->groupid ?? 0));
        $who = ['quizid' => $this->get_new_parentid('quiz'), 'userid' => $userid, 'groupid' => $groupid];
        if (($userid || $groupid) && !$DB->record_exists(exemptions::TABLE, $who)) {
            $DB->insert_record(exemptions::TABLE, $who + [
                'reason' => $this->text($data->reason ?? '', 255),
                'createdby' => $this->user($data->createdby ?? 0),
                'timecreated' => $this->time($data->timecreated ?? 0),
            ]);
        }
    }

    /**
     * Somebody who came in.
     *
     * @param array $data
     */
    public function process_roomcode_entry($data): void {
        global $DB;
        $data = (object)$data;
        $userid = $this->user($data->userid ?? 0);
        $way = (int)($data->way ?? 0);
        if (!$userid || !in_array($way, [gate::TYPED, gate::SCANNED, gate::PAPER, gate::BYHAND], true)) {
            return;
        }
        $created = $this->time($data->timecreated ?? 0);
        $reason = $this->text($data->reason ?? '', 255);
        $id = $DB->insert_record('quizaccess_roomcode_entry', [
            'quizid' => $this->get_new_parentid('quiz'),
            'userid' => $userid,
            'roomid' => $this->rooms[(int)($data->roomid ?? 0)] ?? 0,
            'way' => $way,
            'timecreated' => $created,
            // An entry that was still free would open the copy of the quiz, so it counts as used.
            'timeused' => $this->time($data->timeused ?? 0) ?: $created,
            'createdby' => $this->user($data->createdby ?? 0),
            'reason' => $reason === '' ? null : $reason,
        ]);
        if (!empty($data->attemptid)) {
            $this->attempts[$id] = (int)$data->attemptid;
        }
    }

    /**
     * The room another system has given to somebody.
     *
     * @param array $data
     */
    public function process_roomcode_seat($data): void {
        global $DB;
        $data = (object)$data;
        $who = ['quizid' => $this->get_new_parentid('quiz'), 'userid' => $this->user($data->userid ?? 0)];
        $roomid = $this->rooms[(int)($data->roomid ?? 0)] ?? 0;
        if ($who['userid'] && $roomid && !$DB->record_exists('quizaccess_roomcode_seat', $who)) {
            $DB->insert_record('quizaccess_roomcode_seat', $who + ['roomid' => $roomid]);
        }
    }

    /**
     * Somebody whose identity was checked.
     *
     * @param array $data
     */
    public function process_roomcode_checked($data): void {
        global $DB;
        $data = (object)$data;
        $who = ['quizid' => $this->get_new_parentid('quiz'), 'userid' => $this->user($data->userid ?? 0)];
        if ($who['userid'] && !$DB->record_exists(identity::TABLE, $who)) {
            $DB->insert_record(identity::TABLE, $who + [
                'checkedby' => $this->user($data->checkedby ?? 0),
                'timechecked' => $this->time($data->timechecked ?? 0),
            ]);
        }
    }

    /**
     * Ties entries to the new attempts. They are restored after the quiz, so this comes at the end.
     */
    public function after_restore_quiz(): void {
        global $DB;
        foreach ($this->attempts as $id => $old) {
            if ($new = (int)$this->get_mappingid('quiz_attempt', $old)) {
                $DB->set_field('quizaccess_roomcode_entry', 'attemptid', $new, ['id' => $id]);
            }
        }
    }

    /**
     * The person in this site.
     *
     * @param mixed $old
     * @return int 0 if the person did not come along
     */
    private function user($old): int {
        return $old ? (int)$this->get_mappingid('user', $old) : 0;
    }

    /**
     * The group in this course.
     *
     * A copy inside of a course has no list of groups, but the groups are the same ones.
     *
     * @param int $old
     * @return int 0 if the group did not come along
     */
    private function group(int $old): int {
        global $DB;
        $new = $old > 0 ? (int)$this->get_mappingid('group', $old) : 0;
        if (!$new && $old > 0 && $this->task->is_samesite()) {
            $new = $DB->record_exists('groups', ['id' => $old, 'courseid' => $this->task->get_courseid()]) ? $old : 0;
        }
        return $new;
    }

    /**
     * A short text without HTML.
     *
     * @param mixed $text
     * @param int $max
     * @return string
     */
    private function text($text, int $max): string {
        return \core_text::substr(trim(clean_param((string)$text, PARAM_TEXT)), 0, $max);
    }

    /**
     * A time in the past.
     *
     * @param mixed $time
     * @return int
     */
    private function time($time): int {
        return min(time(), max(0, (int)$time));
    }
}
