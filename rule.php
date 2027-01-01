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
 * The rule that asks for the code of the room.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\form\preflight_check_form;
use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

/**
 * Connects the quiz with the gate. The decisions are made in quizaccess_roomcode\local\gate.
 */
class quizaccess_roomcode extends access_rule_base {
    /** @var gate|null The door for the current person. */
    private ?gate $gate = null;

    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        return empty($quizobj->get_quiz()->roomcode_enabled) ? null : new self($quizobj, $timenow);
    }

    /**
     * The door for the current person.
     *
     * @return gate
     */
    private function gate(): gate {
        global $USER;
        return $this->gate ??= new gate($this->quiz, (int)$USER->id);
    }

    #[\Override]
    public function description() {
        return get_string('description', 'quizaccess_roomcode');
    }

    #[\Override]
    public function prevent_access() {
        // Scripts and the app start attempts through web services, where nobody can look at a wall. The text of a refusal
        // in the start form would arrive there as an unknown error code, so this is the place to explain it.
        if (!WS_SERVER || $this->quizobj->is_preview_user()) {
            return false;
        }
        return $this->gate()->refuse_without_form(time()) ?? false;
    }

    #[\Override]
    public function is_preflight_check_required($attemptid) {
        return !$this->quizobj->is_preview_user() && $this->gate()->needs_code($attemptid ? (int)$attemptid : null, time());
    }

    #[\Override]
    public function add_preflight_check_form_fields(preflight_check_form $quizform, MoodleQuickForm $mform, $attemptid) {
        $mform->addElement('header', 'roomcode_header', get_string('roomcode', 'quizaccess_roomcode'));
        $mform->addElement('text', 'roomcode_code', get_string('codefromwall', 'quizaccess_roomcode'), [
            'size' => 12,
            'maxlength' => 40,
            'autocomplete' => 'off',
            'inputmode' => 'numeric',
        ]);
        $mform->setType('roomcode_code', PARAM_RAW_TRIMMED);
    }

    #[\Override]
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        $input = $data['roomcode_code'] ?? '';
        $error = $this->gate()->enter(is_string($input) ? $input : '', time());
        if ($error !== null) {
            $errors['roomcode_code'] = $error;
        }
        return $errors;
    }

    #[\Override]
    public function notify_preflight_check_passed($attemptid) {
        // New attempts take their entry when they begin, see hook_callbacks. Here only running ones are left.
        if ($attemptid && $this->is_preflight_check_required($attemptid)) {
            global $DB;
            if ($DB->record_exists('quiz_attempts', ['id' => $attemptid, 'state' => 'inprogress'])) {
                $this->gate()->resume((int)$attemptid, time());
            }
        }
    }

    #[\Override]
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        $mform->addElement('selectyesno', 'roomcode_enabled', get_string('enabled', 'quizaccess_roomcode'));
        $mform->addHelpButton('roomcode_enabled', 'enabled', 'quizaccess_roomcode');
        $mform->setDefault('roomcode_enabled', 0);
    }

    #[\Override]
    public static function save_settings($quiz) {
        $values = [];
        foreach (array_keys(settings::DEFAULTS) as $name) {
            if (isset($quiz->{settings::PREFIX . $name})) {
                $values[$name] = $quiz->{settings::PREFIX . $name};
            }
        }
        settings::save((int)$quiz->id, $values);
    }

    #[\Override]
    public static function delete_settings($quiz) {
        global $DB;
        foreach (['', '_room', '_seat', '_entry', '_miss', '_paper', '_checked', '_exempt'] as $end) {
            $DB->delete_records('quizaccess_roomcode' . $end, ['quizid' => $quiz->id]);
        }
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        $fields = array_map(fn($name) => "roomcode.$name AS " . settings::PREFIX . $name, array_keys(settings::DEFAULTS));
        return [implode(', ', $fields), 'LEFT JOIN {quizaccess_roomcode} roomcode ON roomcode.quizid = quiz.id', []];
    }
}
