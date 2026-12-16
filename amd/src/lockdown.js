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
 * Lockdown of the exam window: full screen, extra displays, focus, clipboard, printing and developer tools.
 *
 * A browser cannot switch off a display or another program. What this module does is notice it at once, tell the
 * page so that it can hide the exam, and report it.
 *
 * @module     quizaccess_pluginiaguard/lockdown
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const status = {
    watching: false,
    active: false,
    blockInput: false,
    fullscreen: false,
    extended: false,
    focused: true,
    lostAt: 0,
    suspended: false,
};
const attached = new WeakSet();
let timers = [];
let report = () => undefined;
let changed = () => undefined;

/**
 * Whether the browser can tell if more than one display is connected.
 *
 * @returns {boolean}
 */
export function screensSupported() {
    return typeof window.screen.isExtended === 'boolean';
}

/**
 * Whether more than one display is connected.
 *
 * @returns {boolean}
 */
export function isExtended() {
    return window.screen.isExtended === true;
}

/**
 * Whether the page is in full screen.
 *
 * @returns {boolean}
 */
export function isFullscreen() {
    return Boolean(document.fullscreenElement);
}

/**
 * Asks for full screen. It must be called from a click of the user.
 *
 * @returns {Promise<boolean>} Whether the page is in full screen now
 */
export async function requestFullscreen() {
    try {
        await document.documentElement.requestFullscreen({navigationUI: 'hide'});
    } catch (error) {
        return false;
    }
    if (navigator.keyboard && navigator.keyboard.lock) {
        // With the key locked, leaving full screen needs a long press of Escape, not a slip of the finger.
        navigator.keyboard.lock(['Escape']).catch(() => undefined);
    }
    return true;
}

/**
 * Leaves full screen.
 *
 * @returns {Promise<void>}
 */
export async function exitFullscreen() {
    if (!document.fullscreenElement) {
        return;
    }
    try {
        await document.exitFullscreen();
    } catch (error) {
        // Nothing to do: the page is going away.
    }
}

/**
 * Notices a change of full screen.
 */
function checkFullscreen() {
    const now = isFullscreen();
    if (now === status.fullscreen) {
        return;
    }
    status.fullscreen = now;
    if (status.active && status.blockInput) {
        report(now ? 'fullscreen_enter' : 'fullscreen_exit');
    }
    changed();
}

/**
 * Notices a change in the number of displays.
 */
function checkScreens() {
    const now = isExtended();
    if (now === status.extended) {
        return;
    }
    status.extended = now;
    if (status.active) {
        report(now ? 'screen_extended' : 'screen_single');
    }
    changed();
}

/**
 * Notices when the exam loses or regains the focus (another window, another tab, another program).
 */
function checkFocus() {
    const now = document.hasFocus() && document.visibilityState === 'visible';
    if (now === status.focused || status.suspended) {
        return;
    }
    status.focused = now;
    if (!status.active) {
        return;
    }
    if (now) {
        report('focus_back', null, Date.now() - status.lostAt);
    } else {
        status.lostAt = Date.now();
        report('focus_lost');
    }
    changed();
}

/**
 * Stops or resumes watching the focus, for the moments in which the browser itself takes it (a permission prompt).
 *
 * @param {boolean} suspended Whether to stop watching
 */
export function suspendFocus(suspended) {
    status.suspended = suspended;
    if (!suspended) {
        status.focused = true;
    }
}

/**
 * Starts watching displays and full screen, without reporting yet. Used while the user passes the checks.
 *
 * @param {Function} onChange Function to run when something changes
 */
export function watch(onChange) {
    changed = onChange;
    if (status.watching) {
        return;
    }
    status.watching = true;
    status.fullscreen = isFullscreen();
    status.extended = isExtended();
    document.addEventListener('fullscreenchange', checkFullscreen);
    if (window.screen.addEventListener) {
        window.screen.addEventListener('change', checkScreens);
    }
    timers.push(setInterval(checkScreens, 2000));
}

/**
 * Starts reporting. Called when the exam is shown.
 *
 * @param {boolean} blockInput Whether full screen is required and clipboard, printing and developer tools are blocked
 * @param {Function} onReport Function that receives (type, data, duration, question) for each thing noticed
 * @param {Function} onChange Function to run when something changes
 */
export function start(blockInput, onReport, onChange) {
    watch(onChange);
    report = onReport;
    status.blockInput = blockInput;
    status.active = true;
    status.focused = true;
    window.addEventListener('blur', checkFocus);
    window.addEventListener('focus', checkFocus);
    document.addEventListener('visibilitychange', checkFocus);
    window.addEventListener('beforeprint', () => report('print'));
    timers.push(setInterval(checkFocus, 1000));
    if (blockInput) {
        attachDocument(document);
    }
}

/**
 * Stops reporting.
 */
export function stop() {
    status.active = false;
    timers.forEach((timer) => clearInterval(timer));
    timers = [];
    if (navigator.keyboard && navigator.keyboard.unlock) {
        navigator.keyboard.unlock();
    }
}

/**
 * Id of the question in which something happened, if any.
 *
 * @param {EventTarget} target Where the event happened
 * @returns {string}
 */
function questionOf(target) {
    const question = target && target.closest ? target.closest('.que') : null;
    return question ? question.id : '';
}

/**
 * What a key press tries to do, among the things that the lockdown stops.
 *
 * @param {KeyboardEvent} event The key press
 * @returns {string} devtools, print, block (stopped without a report) or empty
 */
function classifyKey(event) {
    const key = (event.key || '').toLowerCase();
    const modifier = event.ctrlKey || event.metaKey;
    if (key === 'f12' || (modifier && key === 'u')) {
        return 'devtools';
    }
    if (modifier && event.shiftKey && ['i', 'j', 'c'].includes(key)) {
        return 'devtools';
    }
    if (modifier && key === 'p') {
        return 'print';
    }
    if (modifier && key === 's') {
        return 'block';
    }
    return '';
}

/**
 * Stops the key presses that the lockdown does not allow.
 *
 * @param {KeyboardEvent} event The key press
 */
function onKeyDown(event) {
    if (!status.active) {
        return;
    }
    const action = classifyKey(event);
    if (action === '') {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    if (action !== 'block') {
        report(action, null, 0, questionOf(event.target));
    }
}

/**
 * Notices the key that takes a picture of the screen. The browser cannot stop it, so the clipboard is emptied.
 *
 * @param {KeyboardEvent} event The key release
 */
function onKeyUp(event) {
    if (!status.active || event.key !== 'PrintScreen') {
        return;
    }
    report('print', null, 0, questionOf(event.target));
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText('').catch(() => undefined);
    }
}

/**
 * Stops copy, cut, paste and the context menu, and reports the try.
 *
 * @param {Event} event The event
 */
function onBlocked(event) {
    if (!status.active) {
        return;
    }
    event.preventDefault();
    report(event.type, null, 0, questionOf(event.target));
}

/**
 * Stops dragging text out of the exam or into it. Dropping files (an attachment of an essay) is still allowed.
 *
 * @param {DragEvent} event The event
 */
function onDrag(event) {
    if (!status.active) {
        return;
    }
    const types = event.dataTransfer ? Array.from(event.dataTransfer.types || []) : [];
    if (!types.includes('Files')) {
        event.preventDefault();
    }
}

/**
 * Applies the blocking of clipboard, printing and developer tools to a document: the page, the frame with the
 * attempt or the frame of a text editor inside it.
 *
 * @param {Document} doc The document
 */
export function attachDocument(doc) {
    const marker = doc.documentElement;
    if (!marker || attached.has(marker)) {
        return;
    }
    attached.add(marker);
    doc.addEventListener('keydown', onKeyDown, true);
    doc.addEventListener('keyup', onKeyUp, true);
    ['copy', 'cut', 'paste', 'contextmenu'].forEach((type) => doc.addEventListener(type, onBlocked, true));
    ['dragstart', 'drop'].forEach((type) => doc.addEventListener(type, onDrag, true));
}
