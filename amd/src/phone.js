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
 * The start form waits until the phone of the same person has scanned the code.
 *
 * @module     quizaccess_roomcode/phone
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {call} from 'quizaccess_roomcode/request';

/** @type {Number} Milliseconds between two questions to the server. */
const POLL = 3000;

/** @type {Number} Milliseconds until the form stops asking. */
const LONGEST = 5 * 60 * 1000;

/** @type {Boolean} The quiz may draw the form twice on a page, the listener is needed once. */
let ready = false;

/**
 * Waits for the phone.
 *
 * @param {HTMLElement} box
 */
const wait = async(box) => {
    const button = box.querySelector('[data-action="phone"]');
    const status = box.querySelector('[data-region="phone-status"]');
    const form = box.closest('form');
    const end = Date.now() + LONGEST;
    const say = (key) => {
        if (status.textContent !== box.dataset[key]) {
            status.textContent = box.dataset[key];
        }
    };
    button.hidden = true;
    say('waiting');
    while (Date.now() < end && box.isConnected) {
        const pending = new Pending('quizaccess_roomcode/phone');
        try {
            const answer = await call('get_status', {cmid: box.dataset.cmid});
            if (answer.in) {
                say('in');
                box.classList.add('roomcode-ready');
                // The time of the attempt begins with the click, so the click stays with the student.
                const field = form.querySelector('[name="roomcode_code"]');
                const row = field?.closest('.fitem');
                if (row) {
                    row.hidden = true;
                    row.classList.add('d-none');
                }
                form.querySelector('[name="submitbutton"]')?.focus();
                return;
            }
            say('waiting');
        } catch (error) {
            say(error.kind ?? 'offline');
            if (error.kind !== 'offline') {
                break;
            }
        } finally {
            pending.resolve();
        }
        await new Promise((resolve) => setTimeout(resolve, POLL));
    }
    if (Date.now() >= end) {
        say('over');
    }
    button.hidden = false;
};

/**
 * Shows the button and listens to it.
 */
export const init = () => {
    document.querySelectorAll('[data-region="roomcode-phone"]').forEach((box) => {
        box.hidden = false;
    });
    if (ready) {
        return;
    }
    ready = true;
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-region="roomcode-phone"] [data-action="phone"]');
        if (button) {
            wait(button.closest('[data-region="roomcode-phone"]'));
        }
    });
};
