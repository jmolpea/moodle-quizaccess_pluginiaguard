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
 * Face detection in the browser: how many faces a picture shows and how alike two faces are.
 *
 * Nothing leaves the device. The library (face-api, bundled with the plugin) is loaded inside a helper frame of
 * its own, because it is not an AMD module and would clash with the module loader of the page.
 *
 * @module     quizaccess_pluginiaguard/face
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Width of the pictures given to the detector: enough for a face in front of a laptop and fast on any computer.
const INPUT_WIDTH = 416;

// Distance between two faces at which the similarity reaches zero.
const MAX_DISTANCE = 1.2;

// Width of the pictures looked at many times a minute during the exam.
const LIVE_WIDTH = 320;

// Width of the largest picture that the detector is given, for the last look before saying that nobody is there.
const FULL_WIDTH = 640;

// Sizes that the detector works with: a quick look during the exam, the look at the pictures that are stored and
// the careful one. The detector does not get steadily better with size (a face it finds at one size it can miss at
// the next), so a look that finds nobody is repeated at the following size before it is believed.
const QUICK_LOOK = 224;
const NORMAL_LOOK = 320;
const CAREFUL_LOOK = 512;

let helper = null;
let faceapi = null;
let loading = null;
let canMatch = false;
let canMark = false;

/**
 * Creates the helper frame and waits until the library is loaded in it.
 *
 * @param {string} baseurl Address of the folder with the library
 * @returns {Promise<Window>} The window of the frame
 */
function createHelper(baseurl) {
    return new Promise((resolve, reject) => {
        const frame = document.createElement('iframe');
        frame.className = 'pguard-helper';
        frame.setAttribute('aria-hidden', 'true');
        frame.setAttribute('tabindex', '-1');
        frame.addEventListener('load', () => {
            if (frame.contentWindow && frame.contentWindow.faceapi) {
                resolve(frame.contentWindow);
            } else {
                reject(new Error('face-api not loaded'));
            }
        });
        frame.addEventListener('error', () => reject(new Error('face-api frame failed')));
        const script = document.createElement('script');
        script.src = baseurl + '/face-api.js';
        frame.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8">' + script.outerHTML + '</head><body></body></html>';
        document.body.appendChild(frame);
        helper = frame;
    });
}

/**
 * Loads the library and its models. Safe to call more than once.
 *
 * @param {string} baseurl Address of the folder with the library
 * @param {boolean} withMatch Whether to load also what comparing faces needs
 * @param {boolean} [withMarks] Whether to load also what following the direction of the head needs
 * @returns {Promise<boolean>} Whether the detector is ready
 */
export function load(baseurl, withMatch, withMarks) {
    if (!loading) {
        loading = (async() => {
            try {
                const win = await createHelper(baseurl);
                const models = baseurl + '/model';
                // The graphics card if the browser offers it, otherwise plain JavaScript. Left to itself the library
                // would also look for a WebAssembly file that this plugin does not ship.
                const tf = win.faceapi.tf;
                if (!(await tf.setBackend('webgl'))) {
                    await tf.setBackend('cpu');
                }
                await tf.ready();
                await win.faceapi.nets.tinyFaceDetector.loadFromUri(models);
                if (withMatch || withMarks) {
                    await win.faceapi.nets.faceLandmark68TinyNet.loadFromUri(models);
                    canMark = true;
                }
                if (withMatch) {
                    await win.faceapi.nets.faceRecognitionNet.loadFromUri(models);
                    canMatch = true;
                }
                faceapi = win.faceapi;
                return true;
            } catch (error) {
                faceapi = null;
                return false;
            }
        })();
    }
    return loading;
}

/**
 * Whether the detector is ready.
 *
 * @returns {boolean}
 */
export function isReady() {
    return faceapi !== null;
}

/**
 * The copy of TensorFlow.js that comes inside the library, for the other detectors of the plugin.
 *
 * @returns {object|null}
 */
export function engine() {
    return faceapi ? faceapi.tf : null;
}

/**
 * Whether the detectors run on the graphics card. Without it they are many times slower.
 *
 * @returns {boolean}
 */
export function isFast() {
    return Boolean(faceapi) && faceapi.tf.getBackend() === 'webgl';
}

/**
 * Copies an image source to a canvas that belongs to the helper frame, as the library expects.
 *
 * @param {HTMLCanvasElement|HTMLVideoElement|HTMLImageElement} source The picture
 * @param {number} width Its width
 * @param {number} height Its height
 * @param {number} [maxwidth] Largest width of the copy
 * @returns {HTMLCanvasElement}
 */
export function toHelperCanvas(source, width, height, maxwidth) {
    const scale = Math.min(1, (maxwidth || INPUT_WIDTH) / width);
    const canvas = helper.contentDocument.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
    return canvas;
}

/**
 * Counts the faces in a picture and, if asked, describes the largest one so that it can be compared later.
 *
 * @param {HTMLCanvasElement} source The picture
 * @param {boolean} describe Whether to describe the largest face
 * @returns {Promise<{faces: number, descriptor: (Float32Array|null)}>} Faces is -1 when the detector is not ready
 */
export async function analyse(source, describe) {
    if (!faceapi || !source || !source.width) {
        return {faces: -1, descriptor: null};
    }
    const canvas = toHelperCanvas(source, source.width, source.height);
    const options = new faceapi.TinyFaceDetectorOptions({inputSize: NORMAL_LOOK, scoreThreshold: 0.45});
    try {
        if (!describe || !canMatch) {
            const found = await faceapi.detectAllFaces(canvas, options);
            return {faces: found.length, descriptor: null};
        }
        const results = await faceapi.detectAllFaces(canvas, options).withFaceLandmarks(true).withFaceDescriptors();
        let largest = null;
        results.forEach((result) => {
            const area = result.detection.box.width * result.detection.box.height;
            if (!largest || area > largest.area) {
                largest = {area: area, descriptor: result.descriptor};
            }
        });
        return {faces: results.length, descriptor: largest ? largest.descriptor : null};
    } catch (error) {
        return {faces: -1, descriptor: null};
    }
}

/**
 * Distance between two points.
 *
 * @param {{x: number, y: number}} first One point
 * @param {{x: number, y: number}} second The other point
 * @returns {number}
 */
function distance(first, second) {
    return Math.hypot(first.x - second.x, first.y - second.y);
}

/**
 * Looks at a frame of the camera during the exam: how many faces there are and, for the largest one, where the
 * head points and how open the mouth is. Made to be called every few seconds: small picture, no description.
 *
 * A quick look that finds nobody is followed by the same look that the identity photo gets, so that a student who
 * passed that check is not taken for an empty chair, and then, where the graphics card makes it cheap, by a larger
 * one for those who sit far from the camera.
 *
 * Turn is zero when the nose is half way between the two sides of the face, and grows up to about 0.5 as the
 * head turns to one side (negative) or the other (positive). Mouth is the opening between the lips as a share of
 * the height of the face.
 *
 * @param {HTMLCanvasElement} source The frame
 * @returns {Promise<{faces: number, turn: (number|null), mouth: (number|null)}>} Faces is -1 when not ready
 */
export async function observe(source) {
    const nothing = {faces: -1, turn: null, mouth: null};
    if (!faceapi || !source || !source.width) {
        return nothing;
    }
    const find = (canvas, options) => {
        const task = faceapi.detectAllFaces(canvas, options);
        return canMark ? task.withFaceLandmarks(true) : task;
    };
    try {
        const looks = [[LIVE_WIDTH, QUICK_LOOK], [INPUT_WIDTH, NORMAL_LOOK]];
        if (isFast()) {
            looks.push([FULL_WIDTH, CAREFUL_LOOK]);
        }
        let results = [];
        for (const [width, size] of looks) {
            results = await find(
                toHelperCanvas(source, source.width, source.height, width),
                new faceapi.TinyFaceDetectorOptions({inputSize: size, scoreThreshold: 0.45})
            );
            if (results.length) {
                break;
            }
        }
        if (!canMark) {
            return {faces: results.length, turn: null, mouth: null};
        }
        let largest = null;
        results.forEach((result) => {
            const area = result.detection.box.width * result.detection.box.height;
            if (!largest || area > largest.area) {
                largest = {area: area, points: result.landmarks.positions};
            }
        });
        if (!largest) {
            return {faces: 0, turn: null, mouth: null};
        }
        // Points 0 and 16 are the two sides of the jaw, 30 the tip of the nose, 27 its bridge, 8 the chin and
        // 62 and 66 the inner edges of the lips.
        const points = largest.points;
        const width = points[16].x - points[0].x;
        const height = distance(points[27], points[8]);
        return {
            faces: results.length,
            turn: width > 0 ? (points[30].x - points[0].x) / width - 0.5 : null,
            mouth: height > 0 ? distance(points[62], points[66]) / height : null,
        };
    } catch (error) {
        return nothing;
    }
}

/**
 * Describes the face in a picture stored on the site, such as the profile picture.
 *
 * @param {string} url Address of the picture, on this site
 * @returns {Promise<Float32Array|null>}
 */
export function describeUrl(url) {
    if (!faceapi || !canMatch || !url) {
        return Promise.resolve(null);
    }
    return new Promise((resolve) => {
        const image = new Image();
        image.addEventListener('load', async() => {
            const canvas = document.createElement('canvas');
            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;
            canvas.getContext('2d').drawImage(image, 0, 0);
            const result = await analyse(canvas, true);
            resolve(result.faces === 1 ? result.descriptor : null);
        });
        image.addEventListener('error', () => resolve(null));
        image.src = url;
    });
}

/**
 * How alike two described faces are.
 *
 * @param {Float32Array|null} first One face
 * @param {Float32Array|null} second The other face
 * @returns {number} From 0 (different) to 100 (the same), or -1 when either is missing
 */
export function similarity(first, second) {
    if (!faceapi || !first || !second) {
        return -1;
    }
    const distance = faceapi.euclideanDistance(first, second);
    const share = Math.max(0, Math.min(1, (MAX_DISTANCE - distance) / MAX_DISTANCE));
    return Math.round(100 * share);
}
