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
use quizaccess_roomcode\local\rooms;
use quizaccess_roomcode\local\settings;

/**
 * Looks up what the wall shows, because no feature file can know it.
 */
class behat_quizaccess_roomcode extends behat_base {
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
     * Types the code that is on the wall at this moment.
     *
     * @When I type the code of the quiz :name
     * @param string $name
     */
    public function i_type_the_code(string $name): void {
        $quiz = $this->quiz($name);
        $settings = settings::load($quiz->id);
        $rooms = rooms::all($quiz->id);
        $code = code::at(reset($rooms), code::step(time(), $settings->period), settings::length($settings, count($rooms)));
        $this->execute('behat_forms::i_set_the_field_to', [get_string('codefromwall', 'quizaccess_roomcode'), $code]);
    }
}
