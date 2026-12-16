// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Calls to the web services of Pluginia Exam Guard.
 *
 * @module     quizaccess_pluginiaguard/api
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';

/**
 * Calls one web service of the plugin.
 *
 * @param {string} name Name of the function, without the prefix of the plugin
 * @param {object} args Arguments
 * @returns {Promise<object>}
 */
function call(name, args) {
    return Ajax.call([{methodname: 'quizaccess_pluginiaguard_' + name, args: args}], true, true)[0];
}

/**
 * Starts a protected session.
 *
 * @param {number} cmid Course module id of the quiz
 * @param {string} browser Short description of the browser
 * @returns {Promise<object>}
 */
export function startSession(cmid, browser) {
    return call('start_session', {cmid: cmid, browser: browser});
}

/**
 * Sends a sign of life with what happened since the last one.
 *
 * @param {string} token Secret of the session
 * @param {boolean} ready Whether the checks before the exam are complete
 * @param {object[]} events Events to store
 * @returns {Promise<object>}
 */
export function sync(token, ready, events) {
    return call('sync', {token: token, ready: ready, events: events});
}

/**
 * Stores one picture.
 *
 * @param {string} token Secret of the session, or of its second camera
 * @param {string} kind Kind of picture: camera, screen, sidecam or identity
 * @param {string} reason Why the picture was taken
 * @param {string} image JPEG in base64
 * @param {number} faces Faces counted, or -1
 * @param {number} match Similarity from 0 to 100, or -1
 * @returns {Promise<object>}
 */
export function uploadCapture(token, kind, reason, image, faces, match) {
    return call('upload_capture', {
        token: token,
        kind: kind,
        reason: reason,
        image: wrapBase64(image),
        faces: faces,
        match: match,
    });
}

/**
 * Ends a session.
 *
 * @param {string} token Secret of the session
 * @param {string} reason Why it ends: finished, navigation or closed
 * @returns {Promise<object>}
 */
export function endSession(token, reason) {
    return call('end_session', {token: token, reason: reason});
}

/**
 * Ends a session while the page is being closed, when a normal call would be cancelled by the browser.
 *
 * @param {string} token Secret of the session
 * @param {string} reason Why it ends
 * @param {Array} [events] Events that were waiting to be sent
 * @returns {boolean} Whether the browser accepted the request
 */
export function endSessionOnUnload(token, reason, events) {
    const name = 'quizaccess_pluginiaguard_end_session';
    const url = Config.wwwroot + '/lib/ajax/service.php?sesskey=' + encodeURIComponent(Config.sesskey) + '&info=' + name;
    const calls = [];
    if (events && events.length) {
        // What was waiting goes first, in the same request: the server runs the calls in order.
        calls.push({
            index: 0,
            methodname: 'quizaccess_pluginiaguard_sync',
            args: {token: token, ready: true, events: events},
        });
    }
    calls.push({index: calls.length, methodname: name, args: {token: token, reason: reason}});
    const body = JSON.stringify(calls);
    if (!navigator.sendBeacon) {
        return false;
    }
    return navigator.sendBeacon(url, body);
}

/**
 * The sessions of a quiz that are open now.
 *
 * @param {number} cmid Course module id of the quiz
 * @returns {Promise<object>}
 */
export function getLiveSessions(cmid) {
    return call('get_live_sessions', {cmid: cmid});
}

/**
 * Splits base64 text into lines of 64 characters, the format that the server accepts.
 *
 * @param {string} text Base64 text in one line
 * @returns {string}
 */
export function wrapBase64(text) {
    const lines = text.match(/.{1,64}/g);
    return lines ? lines.join('\n') : '';
}
