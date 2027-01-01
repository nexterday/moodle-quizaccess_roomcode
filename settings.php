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
 * Defaults of the site for Quiz room code.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use quizaccess_roomcode\local\admin_setting_presets;
use quizaccess_roomcode\local\settings;

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'quizaccess_roomcode/intro',
        '',
        get_string('adminintro', 'quizaccess_roomcode')
    ));
    $fields = [];
    foreach (settings::DEFAULTS as $name => $default) {
        $options = settings::options($name);
        if (!$options && !is_int($default)) {
            continue;
        }
        $texts = ["quizaccess_roomcode/$name", get_string($name, 'quizaccess_roomcode'),
            get_string($name . '_help', 'quizaccess_roomcode'), $default];
        $fields[$name] = $options
            ? new admin_setting_configselect(...[...$texts, $options])
            : new admin_setting_configtext(...[...$texts, PARAM_INT, 6]);
        // The first settings are in view in the form of the quiz, the others are behind "Show more".
        if ($name !== 'enabled') {
            $fields[$name]->set_advanced_flag_options(admin_setting_flag::ENABLED, !in_array($name, settings::IN_VIEW));
        }
        $fields[$name]->set_locked_flag_options(admin_setting_flag::ENABLED, false);
        $settings->add($fields[$name]);
    }
    $settings->add(new admin_setting_presets(
        'quizaccess_roomcode/presets',
        get_string('presets', 'quizaccess_roomcode'),
        get_string('presets_desc', 'quizaccess_roomcode'),
        '',
        PARAM_TEXT
    ));
}
