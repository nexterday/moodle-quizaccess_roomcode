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
 * Buttons above the settings of a quiz that fill in a usual situation.
 *
 * @module     quizaccess_roomcode/presets
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Draws the buttons.
 *
 * Each value can still be changed afterwards. Locked settings are not touched.
 */
export const init = () => {
    const box = document.querySelector('[data-region="roomcode-presets"]');
    const note = box.querySelector('[role="status"]');
    JSON.parse(box.dataset.presets).forEach((preset) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary btn-sm';
        button.textContent = preset.name;
        button.addEventListener('click', () => {
            Object.entries(preset.values).forEach(([name, value]) => {
                const field = document.querySelector(`[name="roomcode_${name}"]:not([type="hidden"])`);
                if (field && !field.disabled) {
                    field.value = value;
                    field.dispatchEvent(new Event('change', {bubbles: true}));
                }
            });
            const chosen = document.querySelector('[name="roomcode_preset"]');
            if (chosen) {
                chosen.value = preset.name;
            }
            note.textContent = box.dataset.done.replace('%s', preset.name);
        });
        box.querySelector('[data-region="buttons"]').append(button);
    });
    box.hidden = false;
};
