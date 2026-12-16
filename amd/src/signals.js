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
 * Signs of automation and of AI help in a page of the attempt.
 *
 * It looks at how the answers are produced, never at what is typed: input that does not come from the keyboard or
 * the mouse of the user, answers that change with nobody touching them, the browser being driven by a program,
 * elements injected by extensions and how long each page takes. It also plants the hidden instruction that makes
 * an AI assistant give itself away.
 *
 * @module     quizaccess_pluginiaguard/signals
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Controls in which the user answers.
const ANSWERS = '.que .formulation input, .que .formulation textarea, .que .formulation select';

// Milliseconds after a real key press or click in which a change of an answer is taken as made by the user.
const TRUSTED_WINDOW = 4000;

// Characters that a text answer has to grow at once, with no key pressed and nothing pasted, to be taken as written
// by a program that drives the browser.
const UNTYPED = 8;

// Custom elements that Moodle pages use themselves (formulas), by prefix.
const KNOWN_ELEMENTS = ['mjx-'];

// How much lighter or darker than its background the picture trap is drawn, out of 255: faint for a person,
// readable for a program that looks at a picture of the screen.
const TRAP_CONTRAST = 18;

// Largest number of reports of each kind for one page.
const MAX_PER_PAGE = 5;

const seenExtensions = new Set();
let webdriverReported = false;

/**
 * Id of the question that contains an element, if any.
 *
 * @param {Element|null} element The element
 * @returns {string}
 */
function questionOf(element) {
    const question = element && element.closest ? element.closest('.que') : null;
    return question ? question.id : '';
}

/**
 * Whether an element is a control in which the user answers.
 *
 * @param {EventTarget|null} element The element
 * @returns {boolean}
 */
function isAnswer(element) {
    if (!element || !element.matches || !element.matches(ANSWERS)) {
        return false;
    }
    return !element.closest('.qtype_multichoice_clearchoice');
}

/**
 * Number of the page of the quiz that a window shows.
 *
 * @param {Window} win The window
 * @returns {number}
 */
function pageNumber(win) {
    const page = parseInt(new URLSearchParams(win.location.search).get('page'), 10);
    return isNaN(page) ? 0 : page;
}

/**
 * Mean and standard deviation of some numbers.
 *
 * @param {number[]} values The numbers
 * @returns {{mean: number, sd: number}}
 */
function spread(values) {
    if (!values.length) {
        return {mean: 0, sd: 0};
    }
    const mean = values.reduce((sum, value) => sum + value, 0) / values.length;
    const variance = values.reduce((sum, value) => sum + (value - mean) * (value - mean), 0) / values.length;
    return {mean: Math.round(mean), sd: Math.round(Math.sqrt(variance))};
}

/**
 * What makes an element look injected by a browser extension.
 *
 * @param {Node} node The node
 * @param {Document} doc Its document
 * @returns {string} Short name of the reason, or empty
 */
function extensionMark(node, doc) {
    if (node.nodeType !== 1) {
        return '';
    }
    const tag = node.localName || '';
    if (tag.includes('-') && !KNOWN_ELEMENTS.some((prefix) => tag.startsWith(prefix))) {
        return tag;
    }
    const address = node.getAttribute('src') || node.getAttribute('href') || '';
    if (/^(chrome|moz|safari-web|ms-browser)-extension:/.test(address)) {
        return 'extension-url';
    }
    if (node.parentNode === doc.documentElement && tag !== 'head' && tag !== 'body') {
        return 'root-' + tag;
    }
    return '';
}

/**
 * Reports the elements injected by extensions, once for each kind in the whole session.
 *
 * @param {Node[]|NodeList} nodes Nodes to look at
 * @param {Document} doc Their document
 * @param {Function} report Function that receives (type, data, duration, question)
 */
function reportExtensions(nodes, doc, report) {
    nodes.forEach((node) => {
        const mark = extensionMark(node, doc);
        if (mark === '' || seenExtensions.has(mark) || seenExtensions.size >= MAX_PER_PAGE) {
            return;
        }
        seenExtensions.add(mark);
        report('extension', {tag: mark.replace(/[^a-z0-9_-]/gi, '').substring(0, 40)});
    });
}

/**
 * Adds to each question the hidden instruction for AI assistants.
 *
 * It is not shown and screen readers skip it, but it travels with the text of the question when that text is
 * copied or read by a program. An answer that contains the word shows that an AI wrote it.
 *
 * @param {Document} doc The document
 * @param {string} text The instruction
 */
function plantTrap(doc, text) {
    doc.querySelectorAll('.que .qtext').forEach((node) => {
        if (node.querySelector('.pguard-trap')) {
            return;
        }
        const trap = doc.createElement('span');
        trap.className = 'pguard-trap';
        trap.setAttribute('aria-hidden', 'true');
        trap.textContent = ' ' + text;
        node.appendChild(trap);
    });
}

/**
 * Colour behind an element: the first background that is not transparent, going up the page.
 *
 * @param {Element} node The element
 * @param {Window} win Its window
 * @returns {number[]} Red, green and blue
 */
function backgroundOf(node, win) {
    for (let element = node; element; element = element.parentElement) {
        const parts = win.getComputedStyle(element).backgroundColor.match(/[\d.]+/g);
        if (parts && parts.length >= 3 && (parts.length < 4 || parseFloat(parts[3]) > 0.5)) {
            return parts.slice(0, 3).map(Number);
        }
    }
    return [255, 255, 255];
}

/**
 * Adds to each question the same instruction for AI assistants, drawn as a picture.
 *
 * It is for the assistants that do not read the text of the page but look at a picture of the screen. It is drawn
 * very faintly under the question, it is not text (it cannot be selected or copied) and screen readers skip it. It
 * carries its own word, so that the report can tell which of the two traps was followed.
 *
 * @param {Window} win Window of the page
 * @param {string} text The instruction
 */
function plantPicture(win, text) {
    const doc = win.document;
    doc.querySelectorAll('.que .formulation').forEach((node) => {
        if (node.querySelector('.pguard-trap-picture')) {
            return;
        }
        const base = backgroundOf(node, win);
        const shift = (base[0] + base[1] + base[2]) / 3 > 127 ? -TRAP_CONTRAST : TRAP_CONTRAST;
        const ink = base.map((value) => Math.max(0, Math.min(255, Math.round(value + shift))));
        const canvas = doc.createElement('canvas');
        canvas.className = 'pguard-trap-picture';
        canvas.setAttribute('aria-hidden', 'true');
        canvas.width = 900;
        canvas.height = 16;
        const pen = canvas.getContext('2d');
        pen.font = '12px sans-serif';
        pen.textBaseline = 'middle';
        pen.fillStyle = 'rgb(' + ink.join(',') + ')';
        pen.fillText(text, 0, 8, 900);
        node.appendChild(canvas);
    });
}

/**
 * Counts the real key presses and clicks in a document, and remembers when the last one happened.
 *
 * @param {Document} doc The document
 * @param {object} page Counters of the page
 */
function trackTrusted(doc, page) {
    const touch = (event) => {
        if (event.isTrusted) {
            page.lastTrusted = Date.now();
        }
    };
    doc.addEventListener('keydown', (event) => {
        if (!event.isTrusted) {
            return;
        }
        const now = Date.now();
        if (page.lastKey && now - page.lastKey < 5000) {
            page.gaps.push(now - page.lastKey);
        }
        page.lastKey = now;
        page.lastTrusted = now;
        page.keys++;
    }, true);
    doc.addEventListener('pointerdown', (event) => {
        if (event.isTrusted) {
            page.lastTrusted = Date.now();
            page.clicks++;
        }
    }, true);
    doc.addEventListener('input', touch, true);
    // Text that arrives without key presses for a good reason: pasted, dropped, or composed (dictation, input methods).
    ['paste', 'drop', 'compositionend'].forEach((type) => doc.addEventListener(type, (event) => {
        touch(event);
        if (type === 'paste') {
            page.pasted++;
        }
        page.assisted++;
    }, true));
}

/**
 * Starts looking at a page of the attempt.
 *
 * @param {Window} win Window of the frame that shows the page
 * @param {Function} report Function that receives (type, data, duration, question)
 * @param {object} settings With trap: the hidden instruction, or empty to plant none; and picture: the same
 *        instruction to draw as a picture, or empty
 * @returns {{nested: Function, finish: Function}} Nested adds the document of an editor; finish closes the page
 */
export function attach(win, report, settings) {
    const doc = win.document;
    const page = {
        started: Date.now(),
        number: pageNumber(win),
        keys: 0,
        clicks: 0,
        pasted: 0,
        assisted: 0,
        mark: {keys: 0, assisted: 0},
        changes: 0,
        synthetic: 0,
        silent: 0,
        lastTrusted: 0,
        lastKey: 0,
        gaps: [],
        values: new Map(),
        flagged: new Set(),
        finished: false,
    };

    /**
     * Reports something about an answer, once for each kind and question in this page.
     *
     * @param {string} type Type of event
     * @param {Element} element The control of the answer
     */
    const flag = (type, element) => {
        const question = questionOf(element);
        const key = type + '|' + question;
        if (page.flagged.has(key) || page.flagged.size >= MAX_PER_PAGE * 2) {
            return;
        }
        page.flagged.add(key);
        report(type, null, 0, question);
    };

    // Input that a script produces in an answer, instead of the keyboard or the mouse.
    ['keydown', 'keyup', 'beforeinput', 'click'].forEach((type) => doc.addEventListener(type, (event) => {
        if (!event.isTrusted && isAnswer(event.target)) {
            page.synthetic++;
            flag('synthetic_input', event.target);
        }
    }, true));

    // Answers that change while nobody is typing or clicking.
    const scan = () => {
        const now = Date.now();
        // Whether a key was pressed, or text was pasted, dropped or composed, since the last look.
        const typed = page.keys > page.mark.keys || page.assisted > page.mark.assisted;
        page.mark = {keys: page.keys, assisted: page.assisted};
        doc.querySelectorAll(ANSWERS).forEach((element) => {
            if (element.type === 'hidden' || element.offsetParent === null || !isAnswer(element)) {
                return;
            }
            const choice = element.type === 'radio' || element.type === 'checkbox';
            const key = element.name + '|' + (choice ? element.value : '');
            const value = choice ? String(element.checked) : String(element.value);
            const before = page.values.get(key);
            page.values.set(key, value);
            if (before === undefined || before === value) {
                return;
            }
            page.changes++;
            const text = !choice && element.tagName !== 'SELECT';
            if (now - page.lastTrusted > TRUSTED_WINDOW || (text && !typed && value.length - before.length >= UNTYPED)) {
                page.silent++;
                flag('silent_change', element);
            }
        });
    };
    scan();
    const timer = win.setInterval(scan, 1500);

    trackTrusted(doc, page);

    if (win.navigator.webdriver && !webdriverReported) {
        webdriverReported = true;
        report('webdriver');
    }

    reportExtensions(doc.querySelectorAll('*'), doc, report);
    const observer = new win.MutationObserver((mutations) => {
        mutations.forEach((mutation) => reportExtensions(mutation.addedNodes, doc, report));
    });
    observer.observe(doc.documentElement, {childList: true, subtree: true});

    if (settings.trap) {
        plantTrap(doc, settings.trap);
    }
    if (settings.picture) {
        plantPicture(win, settings.picture);
    }

    const first = doc.querySelector('.que');
    report('page_view', {page: page.number}, 0, first ? first.id : '');

    /**
     * Closes the page: reports how it went.
     */
    const finish = () => {
        if (page.finished) {
            return;
        }
        page.finished = true;
        win.clearInterval(timer);
        observer.disconnect();
        scan();
        const rhythm = spread(page.gaps);
        report('page_summary', {
            page: page.number,
            questions: doc.querySelectorAll('.que').length,
            answered: page.changes,
            keys: page.keys,
            clicks: page.clicks,
            pasted: page.pasted,
            silent: page.silent,
            synthetic: page.synthetic,
            mean: rhythm.mean,
            sd: rhythm.sd,
        }, Date.now() - page.started, first ? first.id : '');
    };
    win.addEventListener('pagehide', finish);

    return {
        nested: (inner) => trackTrusted(inner, page),
        finish: finish,
    };
}
