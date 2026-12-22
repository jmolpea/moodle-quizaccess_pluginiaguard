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
 * Secure exam page: consent, checks before the exam and supervision of the attempt shown in its frame.
 *
 * The attempt lives in a frame so that camera, screen sharing and full screen stay open while the quiz moves from
 * page to page. The server serves the attempt only while this page keeps sending signs of life.
 *
 * @module     quizaccess_pluginiaguard/shell
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Api from './api';
import * as Environment from './environment';
import * as Face from './face';
import * as Lockdown from './lockdown';
import * as Media from './media';
import * as Monitor from './monitor';
import * as Objects from './objects';
import * as Signals from './signals';
import * as Voice from './voice';

// Events that are sent at once, shown to the user and followed by extra pictures.
const INCIDENTS = {
    'focus_lost': 'focus',
    'fullscreen_exit': 'fullscreen',
    'screen_extended': 'screens',
    'copy': 'clipboard',
    'cut': 'clipboard',
    'paste': 'clipboard',
    'contextmenu': '',
    'print': 'clipboard',
    'devtools': '',
    'camera_stopped': '',
    'screen_stopped': '',
    'mic_stopped': '',
};

// Notice that tells the user what was recorded, by type of event.
const NOTICES = {
    'focus_lost': 'focus',
    'fullscreen_exit': 'fullscreen',
    'screen_extended': 'screens',
    'copy': 'clipboard',
    'cut': 'clipboard',
    'paste': 'clipboard',
    'contextmenu': 'clipboard',
    'print': 'clipboard',
    'devtools': 'devtools',
};

// Reasons of the pictures that the live watch asks for: they keep their reason whatever the picture shows.
const WATCH_REASONS = ['face', 'gaze', 'phone', 'person', 'voice'];

// Milliseconds that a notice stays on the screen: when it only warns, and when something was recorded.
const NOTICE_WARNS = 6000;
const NOTICE_RECORDED = 9000;

// Milliseconds in which the same warning is not shown again.
const NOTICE_GAP = 20000;

// Camera pictures in a row in which the face has to look like somebody else before it is recorded.
const MISMATCH_SHOTS = 2;

// Score from which the object model is taken to see a phone in the identity picture.
const PHONE_SCORE = 0.5;

// Largest width of the pictures, in pixels.
const CAMERA_WIDTH = 640;
const SCREEN_WIDTH = 1280;

// Seconds that must pass between two pictures taken because of an incident.
const INCIDENT_GAP = 5;

let config = null;
let root = null;
const session = {
    token: '',
    canary: '',
    canaryimage: '',
    lastKey: 0,
    objectsTold: false,
    stage: 'consent',
    clock: 0,
    locked: false,
    beat: 0,
    failed: false,
    ended: false,
    frameReady: false,
    frameFocused: false,
    offline: false,
    sidecam: false,
    syncing: false,
    resync: false,
    question: '',
};
const streams = {camera: null, screen: null, micro: null};
const checks = {};
const queue = [];
const shots = {
    camera: {busy: false, full: false, last: 0},
    screen: {busy: false, full: false, last: 0},
};
const faces = {identity: null, status: 'ok', differs: 0};
const noticed = {};
const preflights = [];
const returns = [];
const nested = new WeakSet();
let timers = [];
let nestedTimer = 0;
let arrivalTimer = 0;
let flushTimer = 0;
let noticeTimer = 0;
let meterTimer = 0;
let signals = null;
let monitor = null;

/**
 * An element of the page marked as a region.
 *
 * @param {string} name Name of the region
 * @returns {HTMLElement|null}
 */
function region(name) {
    return root.querySelector('[data-region="' + name + '"]');
}

/**
 * A button of the page.
 *
 * @param {string} name Name of the action
 * @returns {HTMLElement|null}
 */
function action(name) {
    return root.querySelector('[data-action="' + name + '"]');
}

/**
 * Shows or hides an element.
 *
 * @param {HTMLElement|null} element The element
 * @param {boolean} visible Whether to show it
 */
function show(element, visible) {
    if (element) {
        element.hidden = !visible;
    }
}

/**
 * Shows one stage of the page and hides the others.
 *
 * @param {string} name consent, checks, exam or ended
 */
function setStage(name) {
    session.stage = name;
    root.querySelectorAll('[data-stage]').forEach((stage) => show(stage, stage.dataset.stage === name));
}

/**
 * Short description of the browser, with plain characters only.
 *
 * @returns {string}
 */
function describeBrowser() {
    return navigator.userAgent.replace(/[^A-Za-z0-9 ._/;()-]/g, '').substring(0, 100);
}

/**
 * Whether the browser can do what the options of the quiz ask for.
 *
 * @returns {boolean}
 */
function isSupported() {
    const options = config.options;
    if (options.camera && !Media.canUseCamera()) {
        return false;
    }
    if (options.screen && !Media.canShareScreen()) {
        return false;
    }
    if (options.micro && !(Media.canUseCamera() && Voice.isSupported())) {
        return false;
    }
    if (options.blockscreens && !Lockdown.screensSupported()) {
        return false;
    }
    return !options.lockdown || Boolean(document.documentElement.requestFullscreen);
}

/**
 * Queues an event for the server.
 *
 * @param {string} type Type of event
 * @param {object|null} [data] Counts that go with it
 * @param {number} [duration] Milliseconds, when the event lasts
 * @param {string} [question] Id of the question, when known
 */
function report(type, data, duration, question) {
    if (session.ended || !session.token) {
        return;
    }
    queue.push({
        type: type,
        time: Math.round(Date.now() / 1000) + session.clock,
        question: question || session.question,
        duration: Math.max(0, Math.round(duration || 0)),
        data: data ? JSON.stringify(data) : '',
    });
    if (queue.length > 500) {
        queue.splice(0, queue.length - 500);
    }
    if (Object.prototype.hasOwnProperty.call(INCIDENTS, type)) {
        onIncident(type);
    }
}

/**
 * Reacts to an incident: tells the user, takes pictures and sends it without waiting.
 *
 * @param {string} type Type of event
 */
function onIncident(type) {
    if (NOTICES[type]) {
        notify(NOTICES[type], true);
    }
    const reason = INCIDENTS[type];
    if (reason !== '') {
        takeShot('camera', reason, true);
        takeShot('screen', reason, true);
    }
    flushSoon();
}

/**
 * Sends what is waiting within a second, without waiting for the next sign of life.
 */
function flushSoon() {
    window.clearTimeout(flushTimer);
    flushTimer = window.setTimeout(() => doSync(true), 1000);
}

/**
 * Tells the user, over the exam, what the supervision has just noticed.
 *
 * @param {string} kind Name of the notice
 * @param {boolean} recorded Whether it has been recorded, or it is only a warning to correct it in time
 */
function notify(kind, recorded) {
    if (!config.options.showwarnings || session.stage !== 'exam' || session.ended) {
        return;
    }
    const now = Date.now();
    if (!recorded && noticed[kind] && now - noticed[kind] < NOTICE_GAP) {
        return;
    }
    noticed[kind] = now;
    const text = root.querySelector('[data-notice="' + kind + '"]');
    const box = region('notice');
    if (!text || !box) {
        return;
    }
    region('notice-text').textContent = text.textContent.trim();
    show(region('notice-recorded'), recorded);
    box.classList.toggle('pguard-notice-recorded', recorded);
    show(box, true);
    window.clearTimeout(noticeTimer);
    noticeTimer = window.setTimeout(() => show(box, false), recorded ? NOTICE_RECORDED : NOTICE_WARNS);
}

/**
 * Sends one picture to the server.
 *
 * @param {string} kind identity, camera or screen
 * @param {string} reason Why it was taken
 * @param {HTMLCanvasElement} canvas The picture
 * @param {number} count Faces counted, or -1
 * @param {number} match Similarity from 0 to 100, or -1
 * @returns {Promise<boolean>} Whether the server stored it
 */
async function upload(kind, reason, canvas, count, match) {
    const image = Media.toJpeg(canvas, config.maxbytes);
    if (image === '') {
        return false;
    }
    try {
        await Api.uploadCapture(session.token, kind, reason, image, count, match);
        return true;
    } catch (error) {
        if (error && error.errorcode === 'errorcapturelimit' && shots[kind]) {
            // The session has reached the number of pictures that the site allows; events are still sent.
            shots[kind].full = true;
        }
        return false;
    }
}

/**
 * Looks for faces in a camera picture, to store with it how many there are and whose face it looks like.
 *
 * A missing face and extra faces are not reported from here: the live watch follows them, because it looks many
 * times a minute and can wait to be sure. What is reported from here is a face that looks like somebody else, and
 * only when it does in several pictures in a row.
 *
 * @param {HTMLCanvasElement} canvas The picture
 * @returns {Promise<{count: number, match: number, flagged: boolean}>}
 */
async function inspectFace(canvas) {
    const result = {count: -1, match: -1, flagged: false};
    const wanted = config.options.facecheck || config.options.facematch;
    if (!wanted || !Face.isReady()) {
        return result;
    }
    const found = await Face.analyse(canvas, Boolean(config.options.facematch && faces.identity));
    result.count = found.faces;
    if (found.descriptor && faces.identity) {
        result.match = Face.similarity(faces.identity, found.descriptor);
    }
    const differs = result.count === 1 && result.match >= 0 && result.match < config.threshold;
    if (result.count === 1 && result.match >= 0) {
        faces.differs = differs ? faces.differs + 1 : 0;
        let status = faces.status;
        if (!differs) {
            status = 'ok';
        } else if (faces.differs >= MISMATCH_SHOTS) {
            status = 'face_mismatch';
        }
        if (status !== faces.status) {
            faces.status = status;
            report(status === 'ok' ? 'face_ok' : status, {faces: 1, match: result.match});
        }
    }
    result.flagged = result.count >= 0 && (result.count !== 1 || differs);
    return result;
}

/**
 * Takes a picture of the camera or of the screen and sends it.
 *
 * @param {string} kind camera or screen
 * @param {string} reason Why it is taken
 * @param {boolean} incident Whether an incident asked for it, so that it respects the gap between such pictures
 * @returns {Promise<void>}
 */
async function takeShot(kind, reason, incident) {
    const state = shots[kind];
    const stream = streams[kind];
    const now = Date.now();
    if (session.stage !== 'exam' || state.busy || !Media.isLive(stream)) {
        return;
    }
    if (incident && now - state.last < INCIDENT_GAP * 1000) {
        return;
    }
    state.busy = true;
    state.last = now;
    try {
        const video = region(kind === 'camera' ? 'camera-live' : 'screen-video');
        const canvas = await Media.grab(stream, video, kind === 'camera' ? CAMERA_WIDTH : SCREEN_WIDTH);
        if (!canvas) {
            return;
        }
        let face = {count: -1, match: -1, flagged: false};
        if (kind === 'camera') {
            face = await inspectFace(canvas);
        }
        if (!state.full) {
            const why = face.flagged && !WATCH_REASONS.includes(reason) ? 'face' : reason;
            await upload(kind, why, canvas, face.count, face.match);
        }
    } finally {
        state.busy = false;
    }
}

/**
 * Seconds between two periodic pictures of a kind, stretched in long exams so that the pictures last to the end.
 *
 * @param {string} kind camera or screen
 * @returns {number}
 */
function shotInterval(kind) {
    const base = kind === 'camera' ? config.camerainterval : config.screeninterval;
    if (!config.timelimit) {
        return base;
    }
    return Math.max(base, Math.ceil(config.timelimit / Math.max(10, config.maxshots - 20)));
}

/**
 * Marks the state of one check and shows its message.
 *
 * @param {string} name camera, screen, micro, screens or sidecam
 * @param {boolean} passed Whether the check is passed
 * @param {string} message Name of the message to show, or empty
 */
function setCheck(name, passed, message) {
    checks[name] = passed;
    const row = root.querySelector('[data-check="' + name + '"]');
    if (row) {
        row.classList.toggle('pguard-check-ok', passed);
        row.classList.toggle('pguard-check-bad', !passed && !['', 'waiting', 'loading', 'speak'].includes(message));
        row.querySelectorAll('[data-msg]').forEach((element) => show(element, element.dataset.msg === message));
    }
    const ready = Object.keys(checks).every((key) => checks[key]);
    action('start').disabled = !ready;
}

/**
 * Sends a sign of life with the events that are waiting.
 *
 * @param {boolean} ready Whether the checks before the exam are complete
 * @returns {Promise<object|null>} The answer of the server, or null when it could not be reached
 */
async function doSync(ready) {
    if (session.ended || !session.token) {
        return null;
    }
    if (session.syncing) {
        // A call is on its way: what has been noticed meanwhile goes right after it, not at the next sign of life.
        session.resync = true;
        return null;
    }
    session.syncing = true;
    const events = queue.splice(0, 60);
    try {
        const result = await Api.sync(session.token, ready, events);
        setOffline(false);
        onSynced(result);
        return result;
    } catch (error) {
        queue.unshift(...events);
        if (error && error.errorcode === 'errorsession') {
            leave('closed', config.viewurl);
        } else {
            setOffline(true);
        }
        return null;
    } finally {
        session.syncing = false;
        if (session.resync) {
            session.resync = false;
            if (queue.length && !session.ended) {
                flushSoon();
            }
        }
    }
}

/**
 * Notes whether the server can be reached.
 *
 * @param {boolean} offline Whether the last call failed
 */
function setOffline(offline) {
    if (offline === session.offline) {
        return;
    }
    session.offline = offline;
    if (session.stage === 'exam') {
        report(offline ? 'offline' : 'online');
        refresh();
    }
}

/**
 * Applies the answer of the server to a sign of life.
 *
 * @param {object} result The answer
 */
function onSynced(result) {
    if (result.status === 'ended') {
        leave('closed', config.viewurl);
        return;
    }
    if (result.status === 'locked' && !session.locked) {
        session.locked = true;
        stopCapturing();
        emptyFrame();
    }
    if (config.options.sidecam) {
        onSidecam(Boolean(result.sidecam));
    }
    const counter = region('incident-count');
    if (counter) {
        counter.textContent = String(result.violations);
        show(region('incidents'), result.violations > 0);
    }
    refresh();
}

/**
 * Notes whether the second camera is sending pictures.
 *
 * @param {boolean} alive Whether a picture arrived recently
 */
function onSidecam(alive) {
    if (session.stage === 'checks') {
        setCheck('sidecam', alive, alive ? 'ok' : 'waiting');
    } else if (session.stage === 'exam' && alive !== session.sidecam) {
        report(alive ? 'sidecam_ok' : 'sidecam_lost');
    }
    session.sidecam = alive;
}

/**
 * Name of the notice that must cover the exam now, or empty when the exam can be seen.
 *
 * @returns {string}
 */
function currentOverlay() {
    const options = config.options;
    if (session.locked) {
        return 'locked';
    }
    if (session.failed) {
        return 'error';
    }
    if (options.blockscreens && Lockdown.isExtended()) {
        return 'screens';
    }
    if ((options.camera && !Media.isLive(streams.camera)) || (options.screen && !Media.isLive(streams.screen))
            || (options.micro && !Media.isLive(streams.micro))) {
        return 'capture';
    }
    if (options.lockdown && !Lockdown.isFullscreen()) {
        return 'fullscreen';
    }
    return session.frameReady ? '' : 'starting';
}

/**
 * Marks an indicator of the top bar as right or wrong.
 *
 * @param {string} name Name of the indicator
 * @param {boolean} right Whether it is right
 */
function setPill(name, right) {
    const pill = root.querySelector('[data-pill="' + name + '"]');
    if (pill) {
        pill.classList.toggle('pguard-pill-bad', !right);
    }
}

/**
 * Brings what the page shows up to date: the check of extra displays, the notices over the exam and the top bar.
 */
function refresh() {
    if (session.stage === 'checks' && config.options.blockscreens) {
        const extended = Lockdown.isExtended();
        setCheck('screens', !extended, extended ? 'extended' : 'ok');
    }
    if (session.stage !== 'exam') {
        return;
    }
    const overlay = currentOverlay();
    root.querySelectorAll('[data-overlay]').forEach((element) => show(element, element.dataset.overlay === overlay));
    region('frame').classList.toggle('pguard-frame-hidden', overlay !== '');
    setPill('camera', Media.isLive(streams.camera));
    setPill('screen', Media.isLive(streams.screen));
    setPill('micro', Media.isLive(streams.micro));
    setPill('sidecam', session.sidecam);
    setPill('connection', !session.offline);
}

/**
 * Opens the camera and shows it.
 *
 * @returns {Promise<boolean>} Whether the camera is open
 */
async function openCamera() {
    Lockdown.suspendFocus(true);
    try {
        streams.camera = await Media.openCamera('user');
    } catch (error) {
        return false;
    } finally {
        Lockdown.suspendFocus(false);
    }
    Media.onEnded(streams.camera, () => onStreamEnded('camera'));
    return true;
}

/**
 * Asks the user to share the whole screen.
 *
 * @returns {Promise<string>} ok, denied or notmonitor
 */
async function openScreen() {
    let stream = null;
    Lockdown.suspendFocus(true);
    try {
        stream = await Media.openScreen();
    } catch (error) {
        return 'denied';
    } finally {
        Lockdown.suspendFocus(false);
    }
    if (Media.surfaceOf(stream) !== 'monitor') {
        // A window or a tab would leave the rest of the screen out of sight.
        Media.stop(stream);
        return 'notmonitor';
    }
    streams.screen = stream;
    Media.onEnded(stream, () => onStreamEnded('screen'));
    await Media.attach(region('screen-video'), stream);
    return 'ok';
}

/**
 * Opens the microphone and starts measuring its level.
 *
 * @returns {Promise<boolean>} Whether it is being measured
 */
async function openMicrophone() {
    let stream = null;
    Lockdown.suspendFocus(true);
    try {
        stream = await Media.openMicrophone();
    } catch (error) {
        return false;
    } finally {
        Lockdown.suspendFocus(false);
    }
    if (!await Voice.start(stream)) {
        Media.stop(stream);
        return false;
    }
    streams.micro = stream;
    Media.onEnded(stream, () => onStreamEnded('micro'));
    return true;
}

/**
 * Reacts when the camera, the microphone or the screen sharing stops.
 *
 * @param {string} kind camera, micro or screen
 */
function onStreamEnded(kind) {
    if (session.ended) {
        return;
    }
    if (session.stage === 'exam') {
        report((kind === 'micro' ? 'mic' : kind) + '_stopped');
        refresh();
    } else if (session.stage === 'checks') {
        setCheck(kind, false, 'denied');
        show(action(kind), true);
    }
}

/**
 * Check of the camera, first step: opens it and loads the face detector if the quiz uses it.
 *
 * @returns {Promise<void>}
 */
async function onCamera() {
    if (!await openCamera()) {
        setCheck('camera', false, 'denied');
        return;
    }
    const preview = region('camera-preview');
    show(preview, true);
    await Media.attach(preview, streams.camera);
    show(action('camera'), false);
    const options = config.options;
    if (options.facecheck || options.facematch || options.gaze || options.objects) {
        setCheck('camera', false, 'loading');
        await Face.load(config.faceurl, options.facematch, options.gaze || options.micro);
        if (options.objects && !await Objects.load(config.objectsurl) && !session.objectsTold) {
            // Without a graphics card the model would freeze the exam: the report says that it did not run.
            session.objectsTold = true;
            report('objects_off', {tag: 'nogpu'});
        }
    }
    setCheck('camera', false, '');
    show(action('identity'), true);
}

/**
 * Check of the microphone: opens it and waits until some sound arrives, which shows that it is not muted.
 *
 * @returns {Promise<void>}
 */
async function onMicro() {
    if (!await openMicrophone()) {
        setCheck('micro', false, 'denied');
        return;
    }
    show(action('micro'), false);
    show(region('micro-meter'), true);
    setCheck('micro', false, 'speak');
    window.clearInterval(meterTimer);
    meterTimer = window.setInterval(() => {
        region('micro-level').style.width = Voice.meter() + '%';
        if (!checks.micro && Media.isLive(streams.micro) && Voice.read().sound >= 0.4) {
            setCheck('micro', true, 'ok');
        }
    }, 500);
}

/**
 * Check of the camera, second step: takes the identity picture, checks that it shows one face and sends it.
 *
 * @returns {Promise<void>}
 */
async function onIdentity() {
    const button = action('identity');
    button.disabled = true;
    const canvas = await Media.grab(streams.camera, region('camera-preview'), CAMERA_WIDTH);
    let count = -1;
    let match = -1;
    let problem = canvas ? '' : 'upload';
    if (canvas && Face.isReady()) {
        const found = await Face.analyse(canvas, config.options.facematch);
        count = found.faces;
        if (count === 0) {
            problem = 'noface';
        } else if (count > 1) {
            problem = 'manyfaces';
        } else if (found.descriptor) {
            faces.identity = found.descriptor;
            match = Face.similarity(found.descriptor, await Face.describeUrl(config.profileurl));
        }
    }
    if (canvas && Objects.isReady()) {
        // Only a piece of advice: something that looks like a phone now would bring notices during the exam.
        const seen = await Objects.detect(canvas);
        show(region('phone-warning'), Boolean(seen) && seen.phone >= PHONE_SCORE);
    }
    if (problem === '' && !await upload('identity', 'start', canvas, count, match)) {
        problem = 'upload';
    }
    button.disabled = false;
    setCheck('camera', problem === '', problem === '' ? 'ok' : problem);
}

/**
 * Check of the screen: asks to share it and sends a first picture.
 *
 * @returns {Promise<void>}
 */
async function onScreen() {
    const result = await openScreen();
    if (result !== 'ok') {
        setCheck('screen', false, result);
        return;
    }
    const canvas = await Media.grab(streams.screen, region('screen-video'), SCREEN_WIDTH);
    const stored = canvas && await upload('screen', 'start', canvas, -1, -1);
    setCheck('screen', Boolean(stored), stored ? 'ok' : 'upload');
    show(action('screen'), !stored);
}

/**
 * Consent given: starts the session and shows the checks.
 *
 * @returns {Promise<void>}
 */
async function onContinue() {
    const button = action('continue');
    button.disabled = true;
    show(region('starterror'), false);
    let started = null;
    try {
        started = await Api.startSession(config.cmid, describeBrowser());
    } catch (error) {
        // The server says why (the exam is locked, too many sessions in an hour and so on).
        region('starterror-detail').textContent = error && error.message ? error.message : '';
        show(region('starterror'), true);
        button.disabled = false;
        return;
    }
    session.token = started.token;
    session.canary = started.canary;
    session.canaryimage = started.canaryimage || '';
    session.clock = started.servertime - Math.round(Date.now() / 1000);
    const graphics = Environment.graphics();
    if (graphics.kind !== '') {
        report('env_' + graphics.kind, {tag: graphics.tag});
    }
    setStage('checks');
    prepareChecks(started);
    window.addEventListener('pagehide', onPageHide);
    session.beat = window.setInterval(() => doSync(session.stage === 'exam'), heartbeatSeconds() * 1000);
    timers.push(session.beat);
}

/**
 * Takes the exam away from the frame, after asking the quiz to save what was typed since its last autosave.
 */
function emptyFrame() {
    const frame = region('frame');
    let wait = 0;
    try {
        frame.contentWindow.M.mod_quiz.autosave.save_changes();
        wait = 2000;
    } catch (error) {
        // This page of the quiz has nothing to save, or its autosave is off.
        wait = 0;
    }
    window.setTimeout(() => {
        frame.src = 'about:blank';
    }, wait);
}

/**
 * Seconds between two signs of life before the exam starts: shorter while waiting for the second camera.
 *
 * @returns {number}
 */
function heartbeatSeconds() {
    return config.options.sidecam ? Math.min(5, config.heartbeat) : config.heartbeat;
}

/**
 * Prepares the list of checks that this quiz asks for.
 *
 * @param {object} started Answer of the server when the session started
 */
function prepareChecks(started) {
    const options = config.options;
    if (options.camera) {
        checks.camera = false;
    }
    if (options.screen) {
        checks.screen = false;
    }
    if (options.micro) {
        checks.micro = false;
    }
    if (options.sidecam) {
        const holder = region('sidecam-qr');
        if (started.sideqr && holder) {
            const image = document.createElement('img');
            image.src = started.sideqr;
            image.alt = holder.dataset.alt || '';
            holder.appendChild(image);
        }
        setCheck('sidecam', false, 'waiting');
    }
    if (options.blockscreens) {
        checks.screens = !Lockdown.isExtended();
    }
    Lockdown.watch(refresh);
    refresh();
    action('start').disabled = !Object.keys(checks).every((key) => checks[key]);
}

/**
 * Start button: goes to full screen, asks the server to open the exam and shows it.
 *
 * @returns {Promise<void>}
 */
async function onStart() {
    const button = action('start');
    button.disabled = true;
    show(region('notready'), false);
    // Full screen first: the browser grants it only right after the click.
    let ready = !config.options.lockdown || await Lockdown.requestFullscreen();
    if (ready) {
        let result = await doSync(true);
        if (!result) {
            await new Promise((resolve) => window.setTimeout(resolve, 800));
            result = await doSync(true);
        }
        ready = Boolean(result) && result.status === 'ok';
    }
    if (!ready) {
        show(region('notready'), true);
        button.disabled = false;
        return;
    }
    beginExam();
}

/**
 * Shows the exam and starts the supervision.
 */
function beginExam() {
    setStage('exam');
    const options = config.options;
    if (options.camera) {
        Media.attach(region('camera-live'), streams.camera);
        timers.push(window.setInterval(() => takeShot('camera', 'periodic', false), shotInterval('camera') * 1000));
    }
    if (options.screen) {
        timers.push(window.setInterval(() => takeShot('screen', 'periodic', false), shotInterval('screen') * 1000));
    }
    if (heartbeatSeconds() !== config.heartbeat) {
        // The second camera is connected: from here on, the usual pace.
        window.clearInterval(session.beat);
        session.beat = window.setInterval(() => doSync(true), config.heartbeat * 1000);
        timers.push(session.beat);
    }
    window.clearInterval(meterTimer);
    if ((options.camera && Face.isReady()) || options.micro) {
        monitor = Monitor.start({
            faces: Boolean(options.camera && (options.facecheck || options.facematch)),
            gaze: Boolean(options.camera && options.gaze),
            objects: Boolean(options.camera && options.objects),
            voice: Boolean(options.micro),
            frame: () => (Media.isLive(streams.camera) ? region('camera-live') : null),
            typing: () => Date.now() - session.lastKey,
            report: (type, data, duration) => {
                report(type, data, duration);
                flushSoon();
            },
            notify: notify,
            shot: (reason) => takeShot('camera', reason, true),
        });
    }
    drawWatermark();
    Lockdown.start(options.lockdown, report, refresh);
    const frame = region('frame');
    frame.addEventListener('load', onFrameLoad);
    frame.src = config.starturl;
    awaitPage(frame.contentDocument);
    refresh();
}

/**
 * Notes that a key has just been pressed in the exam: the sound of the keyboard is not taken for a voice.
 */
function noteKey() {
    session.lastKey = Date.now();
}

/**
 * Fills the watermark with the name of the user and the date.
 */
function drawWatermark() {
    const holder = region('watermark');
    if (!holder) {
        return;
    }
    const text = config.watermark + ' · ' + new Date().toLocaleDateString();
    for (let index = 0; index < 60; index++) {
        const mark = document.createElement('span');
        mark.textContent = text;
        holder.appendChild(mark);
    }
}

/**
 * Whether something has happened too many times in the last minute. Stops loops between this page and the frame.
 *
 * @param {number[]} times Times of the previous occurrences; this one is added
 * @param {number} limit Occurrences allowed in a minute
 * @returns {boolean}
 */
function tooOften(times, limit) {
    const now = Date.now();
    times.push(now);
    while (times.length && now - times[0] > 60000) {
        times.shift();
    }
    return times.length > limit;
}

/**
 * What the frame shows, from its address and content.
 *
 * @param {string} path Path of the address
 * @param {Document} doc The document
 * @returns {string} attempt, preflight, message, finished, left, login or away
 */
function classifyPage(path, doc) {
    if (/\/mod\/quiz\/(attempt|summary)\.php$/.test(path)) {
        return 'attempt';
    }
    if (/\/mod\/quiz\/(startattempt|processattempt)\.php$/.test(path)) {
        return doc.querySelector('input[name="pluginiaguardtoken"]') ? 'preflight' : 'message';
    }
    if (/\/mod\/quiz\/review\.php$/.test(path)) {
        return 'finished';
    }
    if (/\/mod\/quiz\/view\.php$/.test(path)) {
        return 'left';
    }
    return /\/login\/index\.php$/.test(path) ? 'login' : 'away';
}

/**
 * The frame is leaving a page of the exam: covers it until the next one is protected. Without this, the questions of
 * the next page could be read and copied while it loads.
 */
function onFrameLeave() {
    if (session.ended || session.locked) {
        return;
    }
    const frame = region('frame');
    session.frameFocused = document.activeElement === frame;
    session.frameReady = false;
    refresh();
    awaitPage(frame.contentDocument);
}

/**
 * Protects the next page of the attempt as soon as its questions exist, and uncovers it then: the time of the exam is
 * running, and on a slow site the page can take long to load completely. The rest of the supervision of the page
 * starts when it has loaded (see onFrameLoad).
 *
 * @param {Document} previous Document that the frame had until now
 */
function awaitPage(previous) {
    window.clearInterval(arrivalTimer);
    arrivalTimer = window.setInterval(() => {
        let doc = null;
        let path = '';
        try {
            doc = region('frame').contentDocument;
            path = doc.location.pathname;
        } catch (error) {
            return;
        }
        // The page hides itself until it has checked that it is inside this one.
        if (doc === previous || doc.readyState === 'loading' || classifyPage(path, doc) !== 'attempt'
                || doc.body.classList.contains('pguard-pending')) {
            return;
        }
        protectDocuments(doc);
        if (!session.frameReady) {
            session.frameReady = true;
            uncover();
        }
    }, 100);
}

/**
 * Applies the lockdown to a page of the attempt and to the frames inside it, such as the text editor of an essay.
 *
 * @param {Document} doc Document of the attempt page
 */
function protectDocuments(doc) {
    if (!config.options.lockdown) {
        return;
    }
    Lockdown.attachDocument(doc);
    doc.querySelectorAll('iframe').forEach((frame) => {
        try {
            Lockdown.attachDocument(frame.contentDocument);
        } catch (error) {
            // A frame of another site: its content cannot be reached.
        }
    });
}

/**
 * Shows the exam again after covering it, and gives the keyboard back to it if it had it.
 */
function uncover() {
    refresh();
    if (session.frameFocused && !currentOverlay()) {
        session.frameFocused = false;
        region('frame').focus();
    }
}

/**
 * Reacts every time the frame loads a page.
 */
function onFrameLoad() {
    const frame = region('frame');
    let win = null;
    let doc = null;
    let address = '';
    try {
        win = frame.contentWindow;
        doc = win.document;
        address = win.location.href;
    } catch (error) {
        leave('navigation', config.viewurl);
        return;
    }
    if (address === 'about:blank' || session.ended || session.locked) {
        return;
    }
    window.clearInterval(nestedTimer);
    window.clearInterval(arrivalTimer);
    win.addEventListener('pagehide', onFrameLeave);
    const kind = classifyPage(win.location.pathname, doc);
    if (kind === 'attempt' || kind === 'message') {
        showAttemptPage(win, doc, kind === 'attempt');
    } else if (kind === 'preflight') {
        passPreflight(doc);
    } else if (kind === 'away') {
        returnToAttempt();
    } else {
        leave(kind === 'finished' ? 'finished' : 'navigation', address);
    }
}

/**
 * The frame shows a page of the attempt: supervises it and uncovers it.
 *
 * @param {Window} win Window of the frame
 * @param {Document} doc Its document
 * @param {boolean} attempt Whether it is a page with questions, not a message of the quiz
 */
function showAttemptPage(win, doc, attempt) {
    const first = doc.querySelector('.que');
    session.question = first ? first.id : '';
    session.frameReady = true;
    session.failed = false;
    if (attempt) {
        const trap = session.canary ? config.traptext.replace('{CANARY}', session.canary) : '';
        const picture = session.canaryimage ? config.traptext.replace('{CANARY}', session.canaryimage) : '';
        signals = Signals.attach(win, report, {trap: trap, picture: picture});
    }
    doc.addEventListener('keydown', noteKey, true);
    watchNested(doc);
    uncover();
}

/**
 * Supervises also the frames inside the attempt page, such as the text editor of an essay.
 *
 * @param {Document} doc Document of the attempt page
 */
function watchNested(doc) {
    const scan = () => {
        if (config.options.lockdown) {
            Lockdown.attachDocument(doc);
        }
        doc.querySelectorAll('iframe').forEach((frame) => {
            let inner = null;
            try {
                inner = frame.contentDocument;
            } catch (error) {
                inner = null;
            }
            // Editors rewrite their document when they start, which drops the listeners: its root marks the rewrite.
            const marker = inner ? inner.documentElement : null;
            if (!marker || nested.has(marker)) {
                return;
            }
            nested.add(marker);
            inner.addEventListener('keydown', noteKey, true);
            if (config.options.lockdown) {
                Lockdown.attachDocument(inner);
            }
            if (signals) {
                signals.nested(inner);
            }
        });
    };
    scan();
    nestedTimer = window.setInterval(scan, 500);
}

/**
 * The quiz asks for the check before the attempt: answers it with the secret of the session.
 *
 * This happens when the signs of life were interrupted for too long. Other rules of the quiz (a password, for
 * example) may ask the user for something in the same form; then the form is shown for the user to complete.
 *
 * @param {Document} doc Document of the frame
 * @returns {Promise<void>}
 */
async function passPreflight(doc) {
    session.frameReady = false;
    refresh();
    if (tooOften(preflights, 3)) {
        session.failed = true;
        refresh();
        return;
    }
    await doSync(true);
    const field = doc.querySelector('input[name="pluginiaguardtoken"]');
    const form = field ? field.form : null;
    if (!form) {
        return;
    }
    field.value = session.token;
    const others = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]), select, textarea');
    if (others.length) {
        session.frameReady = true;
        refresh();
        return;
    }
    const submit = form.querySelector('[name="submitbutton"]');
    if (submit) {
        submit.click();
    } else {
        form.submit();
    }
}

/**
 * The frame went to a page that is not part of the exam: reports it and goes back to the attempt.
 */
function returnToAttempt() {
    report('navigation_away');
    session.frameReady = false;
    if (tooOften(returns, 3)) {
        session.failed = true;
    } else {
        region('frame').src = config.starturl;
    }
    refresh();
}

/**
 * Retry button of the notice shown when the exam could not be loaded.
 */
function onRetry() {
    preflights.length = 0;
    returns.length = 0;
    session.failed = false;
    session.frameReady = false;
    region('frame').src = config.starturl;
    refresh();
}

/**
 * Button of the notice shown when the camera, the microphone or screen sharing stopped: opens again what is missing.
 *
 * @returns {Promise<void>}
 */
async function onRecapture() {
    if (config.options.micro && !Media.isLive(streams.micro) && await openMicrophone()) {
        report('mic_ok');
    }
    if (config.options.camera && !Media.isLive(streams.camera) && await openCamera()) {
        await Media.attach(region('camera-live'), streams.camera);
        report('camera_ok');
    }
    if (config.options.screen && !Media.isLive(streams.screen) && await openScreen() === 'ok') {
        report('screen_ok');
    }
    refresh();
}

/**
 * Button of the notice shown when the exam left full screen.
 *
 * @returns {Promise<void>}
 */
async function onFullscreen() {
    await Lockdown.requestFullscreen();
    refresh();
}

/**
 * Stops timers, pictures and supervision.
 */
function stopCapturing() {
    timers.forEach((timer) => window.clearInterval(timer));
    timers = [];
    window.clearInterval(nestedTimer);
    window.clearInterval(arrivalTimer);
    window.clearInterval(meterTimer);
    Lockdown.stop();
    if (monitor) {
        monitor.stop();
    }
    if (signals) {
        signals.finish();
    }
    Voice.stop();
    Media.stop(streams.camera);
    Media.stop(streams.screen);
    Media.stop(streams.micro);
}

/**
 * Ends the session and leaves the secure exam page.
 *
 * @param {string} reason finished, navigation or closed
 * @param {string} url Address to go to
 * @returns {Promise<void>}
 */
async function leave(reason, url) {
    if (session.ended) {
        return;
    }
    if (signals) {
        signals.finish();
    }
    const events = queue.splice(0, 60);
    session.ended = true;
    stopCapturing();
    setStage('ended');
    try {
        await Api.sync(session.token, true, events);
        await Api.endSession(session.token, reason);
    } catch (error) {
        // The server closes the session by itself when the signs of life stop.
    }
    await Lockdown.exitFullscreen();
    window.location.replace(url);
}

/**
 * The page is being closed or reloaded: tells the server, which a normal call could not do at this point.
 */
function onPageHide() {
    if (!session.ended && session.token) {
        if (signals) {
            signals.finish();
        }
        Api.endSessionOnUnload(session.token, 'closed', queue.splice(0, 60));
    }
}

/**
 * Runs the function of the button that was clicked.
 *
 * @param {Event} event The click
 */
function onClick(event) {
    const handlers = {
        'continue': onContinue,
        'camera': onCamera,
        'identity': onIdentity,
        'micro': onMicro,
        'screen': onScreen,
        'start': onStart,
        'fullscreen': onFullscreen,
        'recapture': onRecapture,
        'retry': onRetry,
    };
    const button = event.target.closest('button[data-action]');
    if (button && handlers[button.dataset.action] && !button.disabled) {
        handlers[button.dataset.action]();
    }
}

/**
 * Starts the secure exam page.
 */
export function init() {
    root = document.getElementById('pguard-shell');
    if (!root) {
        return;
    }
    config = JSON.parse(root.dataset.config);
    const consent = action('consent');
    if (!isSupported()) {
        show(region('unsupported'), true);
        consent.disabled = true;
        return;
    }
    consent.addEventListener('change', () => {
        action('continue').disabled = !consent.checked;
    });
    root.addEventListener('click', onClick);
}
