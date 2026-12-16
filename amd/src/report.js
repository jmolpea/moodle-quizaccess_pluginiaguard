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
 * Report of protected sessions: choosing the sessions that are sent to the review with AI.
 *
 * @module     quizaccess_pluginiaguard/report
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Starts the boxes of the table and the button of the form.
 *
 * @param {string} formid Id of the form that the boxes belong to
 */
export function init(formid) {
    const form = document.getElementById(formid);
    if (!form) {
        return;
    }
    const button = form.querySelector('[data-action="pguard-review"]');
    const boxes = () => Array.from(document.querySelectorAll('input[data-action="pguard-select"]'));
    const update = () => {
        button.disabled = !boxes().some((box) => box.checked);
    };
    document.addEventListener('change', (event) => {
        const target = event.target;
        if (!target.matches) {
            return;
        }
        if (target.matches('input[data-action="pguard-select-all"]')) {
            boxes().forEach((box) => {
                box.checked = target.checked;
            });
        }
        if (target.matches('input[data-action^="pguard-select"]')) {
            update();
        }
    });
    update();
}
