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
use quizaccess_roomcode\local\presets;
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
        $links = [];
        $pages = ['wall.php' => ['viewreport', 'openwall'], 'letin.php' => ['exempt', 'letsomebodyin']];
        foreach ($pages as $page => [$right, $text]) {
            if (has_capability("quizaccess/roomcode:$right", $this->quizobj->get_context())) {
                $url = new moodle_url("/mod/quiz/accessrule/roomcode/$page", ['id' => $this->quizobj->get_cmid()]);
                $class = ['class' => 'btn btn-outline-primary btn-sm'];
                $links[] = html_writer::link($url, get_string($text, 'quizaccess_roomcode'), $class);
            }
        }
        return $links ? get_string('description_staff', 'quizaccess_roomcode') . ' ' . implode(' ', $links)
            : get_string('description', 'quizaccess_roomcode');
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
        $settings = $this->gate()->settings;
        $mform->addElement('header', 'roomcode_header', get_string('roomcode', 'quizaccess_roomcode'));
        if ($settings->message !== '') {
            $text = format_text($settings->message, FORMAT_MOODLE, ['context' => $this->quizobj->get_context()]);
            $mform->addElement('html', html_writer::div($text, 'roomcode roomcode-message'));
        }
        if ($this->gate()->free_entry(time())) {
            $mform->addElement('html', html_writer::div(
                get_string('youarein', 'quizaccess_roomcode') . ' ' . get_string('startnow', 'quizaccess_roomcode'),
                'roomcode roomcode-in'
            ));
            return;
        }
        // A wrong code is an ordinary thing here, so the browser should neither store nor correct what is typed.
        $mform->addElement('text', 'roomcode_code', get_string('codefromwall', 'quizaccess_roomcode'), [
            'size' => 12,
            'maxlength' => 40,
            'autocomplete' => 'off',
            'inputmode' => 'numeric',
            'class' => 'roomcode-field',
        ]);
        $mform->setType('roomcode_code', PARAM_RAW_TRIMMED);
        if ($settings->display === settings::QR) {
            $mform->addElement('static', 'roomcode_hint', '', get_string('scanonly', 'quizaccess_roomcode'));
        }
        if ($settings->display !== settings::DIGITS) {
            global $OUTPUT, $PAGE;
            $context = ['cmid' => $this->quizobj->get_cmid()];
            $mform->addElement('html', $OUTPUT->render_from_template('quizaccess_roomcode/phone', $context));
            $PAGE->requires->js_call_amd('quizaccess_roomcode/phone', 'init');
        }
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
        global $PAGE;
        self::add_setting($mform, 'enabled');
        $presets = json_encode(presets::all(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $box = [
            'data-region' => 'roomcode-presets',
            'data-presets' => $presets,
            'data-done' => get_string('presetdone', 'quizaccess_roomcode', '%s'),
            'hidden' => 'hidden',
        ];
        $buttons = html_writer::div('', 'd-flex flex-wrap gap-2', ['data-region' => 'buttons'])
            . html_writer::div('', 'small mt-1', ['role' => 'status']);
        $mform->addElement('static', 'roomcode_presets', get_string('startfrom', 'quizaccess_roomcode'), html_writer::div(
            $buttons,
            '',
            $box
        ));
        $mform->hideIf('roomcode_presets', 'roomcode_enabled', 'eq', 0);
        $mform->addElement('hidden', 'roomcode_preset', '');
        $mform->setType('roomcode_preset', PARAM_TEXT);
        $PAGE->requires->js_call_amd('quizaccess_roomcode/presets', 'init');
        foreach (array_keys(settings::DEFAULTS) as $name) {
            if (!in_array($name, ['enabled', 'preset'])) {
                self::add_setting($mform, $name);
                $mform->hideIf("roomcode_$name", 'roomcode_enabled', 'eq', 0);
            }
        }
        $running = self::running((int)$quizform->get_instance());
        if ($running) {
            $text = html_writer::div(get_string('running', 'quizaccess_roomcode', $running), 'alert alert-info mb-0');
            $mform->addElement('static', 'roomcode_running', '', $text);
        }
    }

    /**
     * Adds one setting with the default, the place and the lock the site has chosen.
     *
     * @param MoodleQuickForm $mform
     * @param string $name
     */
    private static function add_setting(MoodleQuickForm $mform, string $name): void {
        $config = get_config('quizaccess_roomcode');
        $field = "roomcode_$name";
        $label = get_string($name, 'quizaccess_roomcode');
        $options = settings::options($name);
        if ($options) {
            $mform->addElement('select', $field, $label, $options);
            $mform->setType($field, PARAM_INT);
        } else if ($name === 'message') {
            $mform->addElement('textarea', $field, $label, ['rows' => 2, 'cols' => 50, 'maxlength' => settings::MAX_MESSAGE]);
            $mform->setType($field, PARAM_TEXT);
        } else {
            $mform->addElement('text', $field, $label, ['size' => 5, 'inputmode' => 'numeric']);
            $mform->setType($field, PARAM_INT);
        }
        $mform->addHelpButton($field, $name, 'quizaccess_roomcode');
        $mform->setDefault($field, settings::defaults()[$name]);
        if ($config->{$name . '_adv'} ?? !in_array($name, ['enabled', ...settings::IN_VIEW])) {
            $mform->setAdvanced($field);
        }
        if (!empty($config->{$name . '_locked'})) {
            $mform->setConstant($field, settings::defaults()[$name]);
            $mform->freeze($field);
        }
    }

    /**
     * How many students are in the middle of this quiz.
     *
     * @param int $quizid
     * @return int
     */
    private static function running(int $quizid): int {
        global $DB;
        return $quizid ? $DB->count_records('quiz_attempts', ['quiz' => $quizid, 'state' => 'inprogress', 'preview' => 0]) : 0;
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
