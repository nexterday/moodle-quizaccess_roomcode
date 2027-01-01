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
 * Calls a web service and always comes back: with the answer, or with the reason why there is none.
 *
 * The module of Moodle waits without end for a server that hangs, and it shows a window over the page. On a wall neither is
 * any use.
 *
 * @module     quizaccess_roomcode/request
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/** @type {Number} Milliseconds until a request counts as lost. */
const TIMEOUT = 8000;

/** @type {String[]} Answers that mean: log in again. */
const LOGIN = ['servicerequireslogin', 'requireloginerror', 'invalidsesskey', 'sessionerroruser'];

/**
 * An error with its kind: "offline" (try again), "login" (the session has ended) or "refused" (the server says no).
 *
 * @param {String} kind
 * @param {String} message
 * @return {Error}
 */
const failure = (kind, message) => Object.assign(new Error(message), {kind});

/**
 * Calls a web service.
 *
 * @param {String} name without the name of the plugin
 * @param {Object} args
 * @param {AbortSignal} [signal] to give up earlier
 * @return {Promise<Object>}
 */
export const call = async(name, args, signal = null) => {
    const methodname = 'quizaccess_roomcode_' + name;
    const control = new AbortController();
    const timer = setTimeout(() => control.abort(), TIMEOUT);
    signal?.addEventListener('abort', () => control.abort());
    let answer;
    try {
        const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
        const response = await fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: control.signal,
        });
        if (!response.ok) {
            throw failure('offline', `HTTP ${response.status}`);
        }
        // A proxy or a page for guests of a network may answer with something else than JSON.
        answer = await response.json();
    } catch (error) {
        throw error.kind ? error : failure('offline', error.message);
    } finally {
        clearTimeout(timer);
    }
    const result = Array.isArray(answer) ? answer[0] : answer;
    if (result && result.error === false) {
        return result.data;
    }
    const exception = result?.exception ?? result ?? {};
    throw failure(LOGIN.includes(exception.errorcode) ? 'login' : 'refused', exception.message ?? '');
};
