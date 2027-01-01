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
 * What the pages for staff have in common.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Head and menu of the pages for staff. Each page checks login and right itself.
 */
class page {
    /** @var string[][] Pages in the order of the menu: file, needed right, name. */
    private const PAGES = [
        ['wall', 'viewreport', 'wall'],
        ['staff', 'viewreport', 'whoisin'],
        ['letin', 'exempt', 'letsomebodyin'],
        ['entries', 'viewreport', 'entrylist'],
        ['rooms', 'manage', 'rooms'],
        ['exempt', 'manage', 'withoutcode'],
        ['papers', 'manage', 'papers'],
    ];

    /**
     * Address of a page.
     *
     * @param string $page name of the file
     * @param int $cmid
     * @param array $params
     * @return \moodle_url
     */
    public static function url(string $page, int $cmid, array $params = []): \moodle_url {
        return new \moodle_url("/mod/quiz/accessrule/roomcode/$page.php", ['id' => $cmid] + $params);
    }

    /**
     * Prepares a page after the rights were checked.
     *
     * @param string $page
     * @param access $access
     * @param array $params
     * @return \moodle_url address of the page
     */
    public static function prepare(string $page, access $access, array $params = []): \moodle_url {
        global $PAGE;
        $url = self::url($page, (int)$access->context->instanceid, $params);
        $PAGE->set_url($url);
        $PAGE->set_pagelayout('incourse');
        $name = get_string(array_column(self::PAGES, 2, 0)[$page], 'quizaccess_roomcode');
        $PAGE->set_title($name . ': ' . format_string($access->quizobj->get_quiz_name()));
        $PAGE->set_heading(format_string($access->quizobj->get_course()->fullname));
        $PAGE->activityheader->disable();
        if (method_exists($PAGE, 'set_show_navigation_footer')) {
            $PAGE->set_show_navigation_footer(false);
        }
        return $url;
    }

    /**
     * Header, menu and title.
     *
     * @param string $current
     * @param access $access
     * @return string
     */
    public static function header(string $current, access $access): string {
        global $OUTPUT;
        return $OUTPUT->header() . $OUTPUT->render_from_template('quizaccess_roomcode/menu', [
            'pages' => self::links($access->context, array_column(self::PAGES, 0), $current),
            'title' => get_string(array_column(self::PAGES, 2, 0)[$current], 'quizaccess_roomcode'),
        ]);
    }

    /**
     * Links to the pages the person may open.
     *
     * @param \context_module $context
     * @param string[] $wanted files
     * @param string $current
     * @return array[] with name, url and current
     */
    public static function links(\context_module $context, array $wanted, string $current = ''): array {
        $links = [];
        foreach (self::PAGES as [$page, $right, $name]) {
            if (in_array($page, $wanted, true) && has_capability("quizaccess/roomcode:$right", $context)) {
                $links[] = [
                    'name' => get_string($name, 'quizaccess_roomcode'),
                    'url' => self::url($page, $context->instanceid)->out(false),
                    'current' => $page === $current,
                ];
            }
        }
        return $links;
    }
}
