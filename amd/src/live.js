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
 * Live panel of the teacher: the sessions of a quiz that are open now, refreshed every few seconds.
 *
 * @module     quizaccess_pluginiaguard/live
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import * as Api from './api';

// Seconds between two refreshes.
const INTERVAL = 10;

/**
 * Asks the server for the sessions and draws them.
 *
 * @param {number} cmid Course module id of the quiz
 * @param {HTMLElement} root Element of the panel
 * @returns {Promise<void>}
 */
async function refresh(cmid, root) {
    const error = root.querySelector('[data-region="pguard-live-error"]');
    if (document.visibilityState !== 'visible') {
        return;
    }
    try {
        const result = await Api.getLiveSessions(cmid);
        const html = await Templates.render('quizaccess_pluginiaguard/live_cards', {
            sessions: result.sessions,
            empty: result.sessions.length === 0,
        });
        Templates.replaceNodeContents(root.querySelector('[data-region="pguard-live-cards"]'), html, '');
        error.hidden = true;
    } catch (problem) {
        error.hidden = false;
    }
}

/**
 * Starts the live panel.
 *
 * @param {number} cmid Course module id of the quiz
 */
export function init(cmid) {
    const root = document.querySelector('[data-region="pguard-live"]');
    if (!root) {
        return;
    }
    refresh(cmid, root);
    window.setInterval(() => refresh(cmid, root), INTERVAL * 1000);
}
