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
 * List of everybody who came in.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core_reportbuilder\system_report_factory;
use quizaccess_roomcode\local\access;
use quizaccess_roomcode\local\page;
use quizaccess_roomcode\reportbuilder\local\systemreports\entries;

$cmid = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = new access($cmid, 'viewreport');
if ($access->groupids === []) {
    throw new moodle_exception('nogroup', 'quizaccess_roomcode', $access->quizobj->view_url());
}
page::prepare('entries', $access);

$report = system_report_factory::create(entries::class, $access->context);
echo page::header('entries', $access);
echo html_writer::tag('p', get_string('entrylist_how', 'quizaccess_roomcode', (int)$access->settings->keepdays));
echo $report->output();
echo $OUTPUT->footer();
