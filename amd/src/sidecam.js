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
 * Second camera: runs on the phone of the user and sends pictures of the desk during the exam.
 *
 * @module     quizaccess_pluginiaguard/sidecam
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Api from './api';
import * as Media from './media';

// Largest width of the pictures, in pixels.
const WIDTH = 640;

// Failed sends in a row after which the page says that there is a problem.
const MAX_FAILURES = 3;

let root = null;
let config = null;
let stream = null;
let facing = 'environment';
let timer = 0;
let failures = 0;
let busy = false;
let wakeLock = null;

/**
 * Shows one message and hides the others.
 *
 * @param {string} name Name of the message, or empty for none
 */
function message(name) {
    root.querySelectorAll('[data-msg]').forEach((element) => {
        element.hidden = element.dataset.msg !== name;
    });
}

/**
 * Keeps the screen of the phone on, where the browser allows it.
 *
 * @returns {Promise<void>}
 */
async function keepAwake() {
    if (!navigator.wakeLock || wakeLock) {
        return;
    }
    try {
        wakeLock = await navigator.wakeLock.request('screen');
        wakeLock.addEventListener('release', () => {
            wakeLock = null;
        });
    } catch (error) {
        wakeLock = null;
    }
}

/**
 * Stops sending for good.
 *
 * @param {string} name Name of the message to leave on screen
 */
function finish(name) {
    window.clearInterval(timer);
    Media.stop(stream);
    stream = null;
    message(name);
    root.querySelector('[data-region="video"]').hidden = true;
    root.querySelector('[data-action="switch"]').hidden = true;
}

/**
 * Takes a picture and sends it.
 *
 * @returns {Promise<void>}
 */
async function send() {
    if (busy || !Media.isLive(stream)) {
        return;
    }
    busy = true;
    try {
        const canvas = await Media.grab(stream, root.querySelector('[data-region="video"]'), WIDTH);
        const image = canvas ? Media.toJpeg(canvas, config.maxbytes) : '';
        if (image === '') {
            return;
        }
        await Api.uploadCapture(config.token, 'sidecam', 'periodic', image, -1, -1);
        failures = 0;
        message('sending');
    } catch (error) {
        const code = error && error.errorcode ? error.errorcode : '';
        if (code === 'errorsession') {
            // The exam is over.
            finish('ended');
        } else if (code !== 'errorcapturefast' && ++failures >= MAX_FAILURES) {
            message('error');
        }
    } finally {
        busy = false;
    }
}

/**
 * Opens the camera and starts sending.
 *
 * @returns {Promise<void>}
 */
async function start() {
    Media.stop(stream);
    try {
        stream = await Media.openCamera(facing);
    } catch (error) {
        message('denied');
        return;
    }
    const video = root.querySelector('[data-region="video"]');
    video.hidden = false;
    await Media.attach(video, stream);
    root.querySelector('[data-action="start"]').hidden = true;
    root.querySelector('[data-action="switch"]').hidden = false;
    keepAwake();
    window.clearInterval(timer);
    timer = window.setInterval(send, config.interval * 1000);
    window.setTimeout(send, 1500);
}

/**
 * Starts the second camera page.
 */
export function init() {
    root = document.getElementById('pguard-sidecam');
    if (!root) {
        return;
    }
    config = JSON.parse(root.dataset.config);
    if (!Media.canUseCamera()) {
        message('denied');
        return;
    }
    root.querySelector('[data-action="start"]').addEventListener('click', start);
    root.querySelector('[data-action="switch"]').addEventListener('click', () => {
        facing = facing === 'environment' ? 'user' : 'environment';
        start();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && stream) {
            keepAwake();
        }
    });
}
