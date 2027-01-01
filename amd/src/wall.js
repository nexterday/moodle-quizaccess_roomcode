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
 * Keeps the wall going: changes the code in time, counts people, and survives a short outage.
 *
 * @module     quizaccess_roomcode/wall
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {call} from 'quizaccess_roomcode/request';

/** @type {Number} Milliseconds between two requests. */
const POLL = 5000;

/** @type {Number} Milliseconds without a mouse until the buttons fade in full screen. */
const IDLE = 4000;

/** @type {Number} Length of the ring in its drawing. */
const RING = 326.7;

/** @type {Number[]} Sizes to choose from. */
const SIZES = [0.7, 0.85, 1, 1.15, 1.3];

/** @type {String} Place of the size in the browser. */
const STORE = 'quizaccess_roomcode_size';

/**
 * Starts the wall.
 */
export const init = () => {
    const wall = document.querySelector('[data-region="roomcode-wall"]');
    const region = (name) => wall.querySelector(`[data-region="${name}"]`);
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    let state = null;
    let codes = [];
    let offset = 0;
    let shown = null;
    let timer = null;
    let failures = 0;
    let round = 0;
    let problem = '';

    /**
     * Says what is wrong, or nothing.
     *
     * @param {String} kind
     */
    const note = (kind) => {
        problem = kind;
        // Without a code the large text says already that the connection is lost, and "the codes still count" would be wrong.
        const silent = !kind || (kind === 'offline' && wall.dataset.lost === '1');
        const text = silent ? '' : region('note').dataset[kind];
        if (region('note').textContent !== text) {
            region('note').textContent = text;
        }
    };

    /**
     * Shows a part anew while the old one fades out above it.
     *
     * @param {HTMLElement} part
     * @param {Function} change
     */
    const crossfade = (part, change) => {
        if (calm.matches || !part.animate || document.hidden) {
            change();
            return;
        }
        const old = part.cloneNode(true);
        old.removeAttribute('data-region');
        old.setAttribute('aria-hidden', 'true');
        old.classList.add('roomcode-old');
        part.parentElement.append(old);
        old.style.top = `${part.offsetTop}px`;
        old.style.insetInlineStart = 'auto';
        old.style.left = `${part.offsetLeft}px`;
        old.style.width = `${part.offsetWidth}px`;
        old.style.height = `${part.offsetHeight}px`;
        change();
        part.animate([{opacity: 0}, {opacity: 1}], 240);
        const fade = old.animate([{opacity: 1}, {opacity: 0}], 240);
        fade.onfinish = fade.oncancel = () => old.remove();
    };

    /**
     * Puts a code on the wall.
     *
     * @param {Object} code
     */
    const show = (code) => {
        const digits = region('digits');
        if (digits && code.digits) {
            crossfade(digits, () => {
                digits.dataset.length = code.digits.replace(' ', '').length;
                digits.replaceChildren(...code.digits.split(' ').flatMap((part) => {
                    const group = document.createElement('span');
                    group.textContent = part;
                    return [group, ' '];
                }));
            });
        }
        const qr = region('qr');
        if (qr && code.size) {
            crossfade(qr, () => {
                qr.querySelector('svg').setAttribute('viewBox', `0 0 ${code.size} ${code.size}`);
                qr.querySelector('path').setAttribute('d', code.path);
            });
        }
    };

    /**
     * Shows the code of this moment. Runs several times a second, so that the change is in time.
     */
    const tick = () => {
        const now = Date.now() / 1000 + offset;
        const code = state.open ? codes.find((item) => item.from <= now && now < item.from + state.period) : null;
        // Without a code for this moment the wall shows none. An old one would only make people fail.
        const lost = state.open && !code;
        wall.dataset.open = state.open && !lost ? 1 : 0;
        wall.dataset.lost = lost ? 1 : 0;
        region('lost').hidden = !lost;
        note(problem);
        if (!code) {
            shown = null;
            return;
        }
        // After a closed door or an outage nothing is shown, so the code of this moment has to be drawn at once.
        if (shown !== code.from + state.key) {
            show(code);
            shown = code.from + state.key;
        }
        const left = code.from + state.period - now;
        region('next').hidden = false;
        region('ring').setAttribute('stroke-dashoffset', RING * (1 - left / state.period));
        const text = wall.dataset.next.replace('%s', Math.ceil(left));
        if (region('seconds').textContent !== text) {
            region('seconds').textContent = text;
        }
    };

    /**
     * Takes over an answer of the server.
     *
     * @param {Object} answer
     * @param {Number} sent local time at which the answer was asked for, in seconds
     */
    const take = (answer, sent) => {
        if (state?.key !== answer.key || !answer.open) {
            codes = [];
        }
        const first = state === null;
        codes = [...codes.filter((item) => item.from + answer.period > answer.now), ...answer.codes];
        state = answer;
        // The clock of this computer may be wrong. Only the server counts, and half of the way there and back is a good guess.
        offset = answer.now - (sent + Date.now() / 1000) / 2;
        region('in').textContent = answer.in;
        region('of').textContent = wall.dataset.of.replace('%s', answer.all);
        region('closes').textContent = answer.closes;
        region('shut').textContent = answer.waiting ? region('shut').dataset.waiting : region('shut').dataset.closed;
        // The server has drawn the first code into the page already.
        if (first && codes.length) {
            shown = codes[0].from + state.key;
        }
        tick();
    };

    /**
     * Asks the server for the next codes, again and again.
     */
    const poll = async() => {
        clearTimeout(timer);
        const mine = ++round;
        const sent = Date.now() / 1000;
        try {
            const answer = await call('get_wall', {
                cmid: wall.dataset.cmid,
                roomid: wall.dataset.room,
                after: codes.length ? codes[codes.length - 1].from : 0,
                key: state.key,
                lang: wall.dataset.lang,
            });
            if (mine !== round) {
                return;
            }
            failures = 0;
            note('');
            take(answer, sent);
        } catch (error) {
            if (mine !== round) {
                return;
            }
            failures++;
            // One lost request is nothing to talk about. The end of a session is.
            if (failures > 1 || error.kind !== 'offline') {
                note(error.kind ?? 'offline');
            }
        }
        timer = setTimeout(poll, POLL);
    };

    /**
     * Opens or closes the door.
     *
     * @param {HTMLFormElement} form
     */
    const door = async(form) => {
        const pending = new Pending('quizaccess_roomcode/door');
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            await call('set_door', {cmid: wall.dataset.cmid, roomid: wall.dataset.room, open: form.dataset.door === '1'});
            await poll();
        } catch (error) {
            note(error.kind ?? 'offline');
        }
        button.disabled = false;
        // The pressed button is hidden now, so the focus moves to the one that took its place.
        wall.querySelector(`[data-action="door"][data-door="${state.open ? 0 : 1}"] button`)?.focus({preventScroll: true});
        pending.resolve();
    };

    /**
     * Sets the size of the code and remembers it on this computer.
     *
     * @param {Number} step
     */
    const size = (step) => {
        let index = 2;
        try {
            index = parseInt(localStorage.getItem(STORE) ?? 2);
        } catch {
            index = parseInt(wall.dataset.size ?? 2);
        }
        index = Math.min(SIZES.length - 1, Math.max(0, (isNaN(index) ? 2 : index) + step));
        wall.dataset.size = index;
        wall.style.setProperty('--rc-size', SIZES[index]);
        try {
            localStorage.setItem(STORE, index);
        } catch {
            // Without storage the size lasts as long as the page.
        }
    };

    wall.addEventListener('submit', (event) => {
        event.preventDefault();
        door(event.target);
    });
    wall.addEventListener('click', (event) => {
        const action = event.target.closest('[data-action]')?.dataset.action;
        if (action === 'smaller' || action === 'larger') {
            size(action === 'larger' ? 1 : -1);
        } else if (action === 'fullscreen') {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else {
                wall.requestFullscreen().catch(() => null);
            }
        }
    });

    // In full screen only the code is left after a moment. A mouse, a finger or a key brings the buttons back.
    let idle = null;
    const wake = () => {
        wall.classList.remove('roomcode-idle');
        clearTimeout(idle);
        idle = setTimeout(() => wall.classList.toggle('roomcode-idle', !!document.fullscreenElement
            && !region('tools').contains(document.activeElement)), IDLE);
    };
    ['mousemove', 'touchstart', 'keydown', 'fullscreenchange'].forEach((name) => document.addEventListener(name, wake));

    // A projector computer must not go to sleep in the middle of an entry.
    const stay = () => navigator.wakeLock?.request('screen').catch(() => null);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            stay();
            poll();
        }
    });
    window.addEventListener('online', poll);

    region('size').hidden = false;
    wall.querySelector('[data-action="fullscreen"]').hidden = !document.fullscreenEnabled;
    size(0);
    stay();
    // The page itself may be some seconds old already, so the first answer is fetched at once.
    take(JSON.parse(wall.dataset.state), Date.now() / 1000);
    setInterval(tick, 200);
    poll();
};
