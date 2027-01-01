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
 * The staff view: filter, search, and a list that keeps itself up to date.
 *
 * @module     quizaccess_roomcode/staff
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import Templates from 'core/templates';
import {call} from 'quizaccess_roomcode/request';

/** @type {Number} Milliseconds between two requests. */
const POLL = 6000;

/**
 * Starts the page.
 */
export const init = () => {
    const root = document.querySelector('[data-region="roomcode-staff"]');
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    let filter = 'missing';
    let key = root.dataset.key;
    let failures = 0;

    /**
     * Shows the rows that fit filter and search, and says why there are none.
     */
    const apply = () => {
        const words = region('search').value.toLocaleLowerCase().split(/\s+/).filter((word) => word);
        let visible = 0;
        root.querySelectorAll('.roomcode-people > li').forEach((row) => {
            // Somebody who is looked for by name is shown whatever the filter says.
            const text = words.length ? row.querySelector('.roomcode-person').textContent.toLocaleLowerCase() : '';
            const fits = words.length ? words.every((word) => text.includes(word))
                : filter === 'all' || row.dataset.state === filter || (filter === 'unchecked' && !!row.dataset.unchecked);
            row.hidden = !fits;
            visible += fits ? 1 : 0;
        });
        const list = region('list').dataset;
        root.querySelectorAll('[data-count]').forEach((place) => {
            place.textContent = list[place.dataset.count];
        });
        const empty = region('empty');
        empty.hidden = visible > 0;
        let reason = list.all === '0' ? 'all' : filter;
        if (words.length) {
            reason = 'search';
        }
        empty.textContent = visible ? '' : empty.dataset[reason];
    };

    /**
     * Says what is wrong, or nothing.
     *
     * @param {String} kind
     */
    const note = (kind) => {
        const text = kind ? region('note').dataset[kind] : '';
        if (region('note').textContent !== text) {
            region('note').textContent = text;
        }
    };

    /**
     * Asks for the list and puts it in place without losing the focus.
     */
    const poll = async() => {
        if (document.hidden) {
            return;
        }
        const pending = new Pending('quizaccess_roomcode/staff');
        try {
            const answer = await call('get_roster', {cmid: root.dataset.cmid, roomid: root.dataset.room, key});
            failures = 0;
            note('');
            if (answer.html) {
                const focus = document.activeElement?.dataset?.focus;
                Templates.replaceNodeContents(region('roster'), answer.html, '');
                key = answer.key;
                apply();
                if (focus) {
                    root.querySelector(`[data-focus="${focus}"]`)?.focus({preventScroll: true});
                }
            }
        } catch (error) {
            failures++;
            if (failures > 1 || error.kind !== 'offline') {
                note(error.kind ?? 'offline');
            }
        }
        pending.resolve();
    };

    /**
     * Polls without end, one request after the other.
     */
    const run = async() => {
        await poll();
        setTimeout(run, POLL);
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]');
        if (button) {
            filter = button.dataset.filter;
            root.querySelectorAll('[data-filter]').forEach((item) => {
                item.setAttribute('aria-pressed', item === button);
                item.classList.toggle('active', item === button);
            });
            region('search').value = '';
            apply();
        }
    });
    // A tick is one of hundreds, so the page does not load again for it. The button shows what the server has stored.
    root.addEventListener('submit', async(event) => {
        const form = event.target.closest('[data-action="check"]');
        if (!form) {
            return;
        }
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            await call('set_checked', {
                cmid: root.dataset.cmid,
                userid: form.elements.check.value,
                checked: form.elements.checked.value === '1',
            });
            button.disabled = false;
            button.focus({preventScroll: true});
            await poll();
        } catch (error) {
            button.disabled = false;
            note(error.kind ?? 'offline');
        }
    });
    region('search').addEventListener('input', apply);
    document.addEventListener('visibilitychange', poll);
    root.querySelector('[data-filter="missing"]').classList.add('active');
    region('filter').hidden = false;
    apply();
    setTimeout(run, POLL);
};
