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
 * Camera and screen: opening them and turning what they show into small JPEG pictures.
 *
 * @module     quizaccess_pluginiaguard/media
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// JPEG qualities tried, from best to worst, until the picture fits.
const QUALITIES = [0.6, 0.45, 0.3, 0.2];

/**
 * Whether the browser can open a camera.
 *
 * @returns {boolean}
 */
export function canUseCamera() {
    return Boolean(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
}

/**
 * Whether the browser can share the screen.
 *
 * @returns {boolean}
 */
export function canShareScreen() {
    return Boolean(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
}

/**
 * Opens a camera.
 *
 * @param {string} facing Which camera to prefer: user (front) or environment (back)
 * @returns {Promise<MediaStream>}
 */
export function openCamera(facing) {
    return navigator.mediaDevices.getUserMedia({
        audio: false,
        video: {width: {ideal: 640}, height: {ideal: 480}, facingMode: facing},
    });
}

/**
 * Opens the microphone. The sound is only measured in the browser: it is neither recorded nor sent.
 *
 * The filters of the browser are switched off because they change the level that is measured.
 *
 * @returns {Promise<MediaStream>}
 */
export function openMicrophone() {
    return navigator.mediaDevices.getUserMedia({
        audio: {echoCancellation: false, noiseSuppression: false, autoGainControl: false},
        video: false,
    });
}

/**
 * Asks the user to share the screen.
 *
 * @returns {Promise<MediaStream>}
 */
export function openScreen() {
    return navigator.mediaDevices.getDisplayMedia({
        audio: false,
        video: {displaySurface: 'monitor', frameRate: {max: 5}},
    });
}

/**
 * What a shared stream shows: monitor (a whole screen), window, browser (a tab) or empty when unknown.
 *
 * @param {MediaStream} stream Stream from openScreen()
 * @returns {string}
 */
export function surfaceOf(stream) {
    const track = stream.getVideoTracks()[0];
    if (!track || !track.getSettings) {
        return '';
    }
    return track.getSettings().displaySurface || '';
}

/**
 * Whether a stream is still delivering video or sound.
 *
 * @param {MediaStream|null} stream The stream
 * @returns {boolean}
 */
export function isLive(stream) {
    if (!stream) {
        return false;
    }
    const track = stream.getTracks()[0];
    return Boolean(track) && track.readyState === 'live';
}

/**
 * Runs a function when a stream stops (the user stops sharing, unplugs the device or revokes the permission).
 *
 * @param {MediaStream} stream The stream
 * @param {Function} callback Function to run
 */
export function onEnded(stream, callback) {
    stream.getTracks().forEach((track) => track.addEventListener('ended', callback));
}

/**
 * Stops a stream.
 *
 * @param {MediaStream|null} stream The stream
 */
export function stop(stream) {
    if (stream) {
        stream.getTracks().forEach((track) => track.stop());
    }
}

/**
 * Shows a stream in a video element.
 *
 * @param {HTMLVideoElement} video The element
 * @param {MediaStream} stream The stream
 * @returns {Promise<void>}
 */
export async function attach(video, stream) {
    video.srcObject = stream;
    try {
        await video.play();
    } catch (error) {
        // The browser may refuse to play until the user interacts; the pictures are still taken from the track.
    }
}

/**
 * Draws an image source on a new canvas, scaled down to a largest width.
 *
 * @param {HTMLVideoElement|ImageBitmap|HTMLImageElement} source What to draw
 * @param {number} width Its width
 * @param {number} height Its height
 * @param {number} maxwidth Largest width of the canvas
 * @param {Document} doc Document that creates the canvas
 * @returns {HTMLCanvasElement|null}
 */
export function draw(source, width, height, maxwidth, doc) {
    if (!width || !height) {
        return null;
    }
    const scale = Math.min(1, maxwidth / width);
    const canvas = doc.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
    return canvas;
}

/**
 * Takes a picture of what a stream shows now.
 *
 * It asks the track for a frame when the browser can, because that also works while the page is in the
 * background; otherwise it copies the video element that plays the stream.
 *
 * @param {MediaStream} stream The stream
 * @param {HTMLVideoElement|null} video Video element that plays the stream, used as fallback
 * @param {number} maxwidth Largest width of the picture
 * @returns {Promise<HTMLCanvasElement|null>}
 */
export async function grab(stream, video, maxwidth) {
    if (!isLive(stream)) {
        return null;
    }
    const track = stream.getVideoTracks()[0];
    if (typeof window.ImageCapture === 'function') {
        try {
            const bitmap = await new window.ImageCapture(track).grabFrame();
            const canvas = draw(bitmap, bitmap.width, bitmap.height, maxwidth, document);
            bitmap.close();
            return canvas;
        } catch (error) {
            // Falls back to the video element below.
        }
    }
    if (!video) {
        return null;
    }
    return draw(video, video.videoWidth, video.videoHeight, maxwidth, document);
}

/**
 * Turns a canvas into a JPEG in base64 that fits in a number of bytes.
 *
 * @param {HTMLCanvasElement} canvas The canvas
 * @param {number} maxbytes Largest size of the JPEG
 * @returns {string} Base64 text, or empty when it cannot be made small enough
 */
export function toJpeg(canvas, maxbytes) {
    for (const quality of QUALITIES) {
        const url = canvas.toDataURL('image/jpeg', quality);
        const base64 = url.substring(url.indexOf(',') + 1);
        if (base64.length * 0.75 <= maxbytes) {
            return base64;
        }
    }
    return '';
}
