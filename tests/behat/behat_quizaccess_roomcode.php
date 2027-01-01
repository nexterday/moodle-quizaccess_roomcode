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
 * Steps for codes that change.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No MOODLE_INTERNAL check here: Behat reads this file without Moodle.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

use quizaccess_roomcode\local\code;
use quizaccess_roomcode\local\gate;
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

/**
 * Looks up what the wall shows, because no feature file can know it.
 */
class behat_quizaccess_roomcode extends behat_base {
    /** @var string Paper code seen on the sheet. */
    private string $paper = '';

    /**
     * Opens a page of the rule.
     *
     * @param string $type
     * @param string $identifier name of the quiz
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $cmid = $this->quiz($identifier)->cmid;
        switch (strtolower($type)) {
            case 'wall':
                return new moodle_url('/mod/quiz/accessrule/roomcode/wall.php', ['id' => $cmid]);
            default:
                throw new Exception("Unknown page '$type'");
        }
    }

    /**
     * A quiz by its name.
     *
     * @param string $name
     * @return stdClass with cmid
     */
    private function quiz(string $name): stdClass {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $name], '*', MUST_EXIST);
        $quiz->cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        return $quiz;
    }

    /**
     * Opens the door of every room of a quiz.
     *
     * @Given the doors of the quiz :name are open
     * @param string $name
     */
    public function the_doors_are_open(string $name): void {
        foreach (rooms::all($this->quiz($name)->id) as $room) {
            rooms::open($room, 0, 2, time());
        }
    }

    /**
     * The code of the first room at this moment.
     *
     * @param string $name name of the quiz
     * @return array room id and code
     */
    private function code(string $name): array {
        $quiz = $this->quiz($name);
        $settings = settings::load($quiz->id);
        $rooms = rooms::all($quiz->id);
        $room = reset($rooms);
        return [$room->id, code::at($room, code::step(time(), $settings->period), settings::length($settings, count($rooms)))];
    }

    /**
     * Changes the length of the code, as the form of the quiz does.
     *
     * @Given the quiz :name uses codes of :length digits
     * @param string $name
     * @param int $length
     */
    public function the_quiz_uses_codes_of(string $name, int $length): void {
        settings::save($this->quiz($name)->id, ['codelength' => $length]);
    }

    /**
     * The digits on the wall are the ones that count at this moment.
     *
     * @Then the wall should show the present code of the quiz :name
     * @param string $name
     */
    public function the_wall_shows_the_present_code(string $name): void {
        $this->spin(function () use ($name) {
            $digits = preg_replace('/\D/', '', $this->find('css', '[data-region="digits"]')->getText());
            $code = $this->code($name)[1];
            if ($digits !== $code) {
                $message = "The wall shows $digits, but $code counts";
                throw new \Behat\Mink\Exception\ExpectationException($message, $this->getSession());
            }
            return true;
        });
    }

    /**
     * Types the code that is on the wall at this moment.
     *
     * @When I type the code of the quiz :name
     * @param string $name
     */
    public function i_type_the_code(string $name): void {
        $field = get_string('codefromwall', 'quizaccess_roomcode');
        $this->execute('behat_forms::i_set_the_field_to', [$field, $this->code($name)[1]]);
    }

    /**
     * Opens the address in the QR code.
     *
     * @When I scan the code of the quiz :name
     * @param string $name
     */
    public function i_scan_the_code(string $name): void {
        [$roomid, $code] = $this->code($name);
        $url = new moodle_url('/mod/quiz/accessrule/roomcode/enter.php', ['r' => $roomid, 'c' => $code]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Somebody scans the code with another device.
     *
     * @When the student :username has scanned the code of the quiz :name
     * @param string $username
     * @param string $name
     */
    public function the_student_has_scanned(string $username, string $name): void {
        $userid = (int)core_user::get_user_by_username($username)->id;
        $quiz = mod_quiz\quiz_settings::create($this->quiz($name)->id, $userid)->get_quiz();
        $settings = settings::load($quiz->id);
        $rooms = rooms::all($quiz->id);
        $mine = rooms::for_user($rooms, $userid);
        $step = code::step(time(), $settings->period);
        $code = code::at(reset($mine), $step, settings::length($settings, count($rooms)));
        (new gate($quiz, $userid))->enter($code, time(), gate::SCANNED);
    }

    /**
     * Remembers the first code of the sheet.
     *
     * @When I keep the paper code
     */
    public function i_keep_the_paper_code(): void {
        $this->paper = $this->find('css', '.roomcode-slips strong')->getText();
    }

    /**
     * Types the remembered code.
     *
     * @When I type the paper code
     */
    public function i_type_the_paper_code(): void {
        $field = get_string('codefromwall', 'quizaccess_roomcode');
        $this->execute('behat_forms::i_set_the_field_to', [$field, $this->paper]);
    }
}
