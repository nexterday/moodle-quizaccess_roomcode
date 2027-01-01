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
 * QR codes as small drawings.
 *
 * @package    quizaccess_roomcode
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_roomcode\local;

/**
 * Turns a text into the path of an SVG drawing. The library of Moodle does the work; nothing leaves the site.
 */
class qr {
    /**
     * Draws a text.
     *
     * @param string $text
     * @return array width and height in modules, and the path of the dark ones
     */
    public static function draw(string $text): array {
        $code = (new \core_qrcode($text))->getBarcodeArray();
        $path = '';
        foreach ($code['bcode'] as $y => $row) {
            // Modules side by side become one strip: a third of the text, and no thin lines between them on the screen.
            preg_match_all('/1+/', implode('', array_map(fn($dark) => $dark ? 1 : 0, $row)), $strips, PREG_OFFSET_CAPTURE);
            foreach ($strips[0] as [$strip, $x]) {
                $path .= "M$x {$y}h" . strlen($strip) . 'v1h-' . strlen($strip) . 'z';
            }
        }
        return [(int)$code['num_cols'], $path];
    }
}
