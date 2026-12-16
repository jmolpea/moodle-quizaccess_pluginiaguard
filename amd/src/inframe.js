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
 * Scripts of the quiz pages themselves: they keep the attempt inside the secure exam page.
 *
 * @module     quizaccess_pluginiaguard/inframe
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether this page is shown in the frame of the secure exam page.
 *
 * @returns {boolean}
 */
function insideShell() {
    try {
        return window.parent !== window && window.parent.document.body.classList.contains('pguard-shell');
    } catch (error) {
        // The page is inside a frame of another site.
        return false;
    }
}

/**
 * Attempt pages: shows the page only inside the secure exam page; anywhere else, goes there.
 *
 * @param {string} launchurl Address of the secure exam page of this quiz
 */
export function guard(launchurl) {
    const body = document.body;
    if (insideShell()) {
        body.classList.add('pguard-inframe');
        body.classList.remove('pguard-pending');
        return;
    }
    if (body.id === 'page-mod-quiz-review') {
        body.classList.remove('pguard-pending');
        return;
    }
    window.top.location.replace(launchurl);
}

/**
 * Form shown before the attempt. On the quiz page it leaves only the button that opens the secure exam page;
 * inside the secure exam page the notice is not needed, because that page answers the form.
 */
export function preflight() {
    const form = document.getElementById('mod_quiz_preflight_form');
    if (!form) {
        return;
    }
    if (insideShell()) {
        form.querySelectorAll('[data-region="pguard-preflight"]').forEach((notice) => {
            notice.hidden = true;
        });
        return;
    }
    form.querySelectorAll('[name="submitbutton"]').forEach((button) => {
        button.hidden = true;
        button.disabled = true;
    });
}
