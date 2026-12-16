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
 * Looks for a phone or a second person in the camera picture, in the browser.
 *
 * Nothing leaves the device. The model (COCO-SSD, bundled with the plugin in thirdparty/cocossd) runs on the copy
 * of TensorFlow.js that the face library already brings. Without a graphics card the model takes seconds for one
 * picture and would freeze the exam, so it is used only when the library runs on the graphics card.
 *
 * @module     quizaccess_pluginiaguard/objects
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Face from './face';

// Classes of the model, among its 90: position of each one in the scores of a box.
const CLASSES = 90;
const PERSON = 0;
const PHONE = 76;

// Width of the pictures given to the model, which reduces them to 300 pixels anyway.
const INPUT_WIDTH = 416;

// Score from which a box counts as a person, and overlap from which two boxes are the same person.
const PERSON_SCORE = 0.6;
const SAME_BOX = 0.5;

// Share of a box that has to lie inside another one to be taken as part of the same person.
const INSIDE = 0.8;

let model = null;
let loading = null;

/**
 * Loads the model. Safe to call more than once. The face library has to be loaded first.
 *
 * @param {string} baseurl Address of the folder with the model
 * @returns {Promise<boolean>} Whether the model is ready
 */
export function load(baseurl) {
    if (!loading) {
        loading = (async() => {
            const tf = Face.engine();
            if (!tf || !Face.isFast()) {
                return false;
            }
            try {
                const loaded = await tf.loadGraphModel(baseurl + '/model.json');
                // The first run prepares the graphics card and takes much longer than the rest: do it now.
                const blank = tf.zeros([1, 300, 300, 3], 'int32');
                const result = await loaded.executeAsync(blank);
                tf.dispose([blank, result]);
                model = loaded;
                return true;
            } catch (error) {
                model = null;
                return false;
            }
        })();
    }
    return loading;
}

/**
 * Whether the model is ready.
 *
 * @returns {boolean}
 */
export function isReady() {
    return model !== null;
}

/**
 * How much two boxes are the same thing: the share of both that overlaps, or the share of the smaller one that
 * lies inside the other when that is larger (the model sometimes boxes the head and the whole body of one person).
 *
 * @param {number[]} first Box as top, left, bottom, right
 * @param {number[]} second The other box
 * @returns {number} From 0 to 1
 */
function overlap(first, second) {
    const height = Math.min(first[2], second[2]) - Math.max(first[0], second[0]);
    const width = Math.min(first[3], second[3]) - Math.max(first[1], second[1]);
    const shared = Math.max(0, height) * Math.max(0, width);
    const one = (first[2] - first[0]) * (first[3] - first[1]);
    const other = (second[2] - second[0]) * (second[3] - second[1]);
    const total = one + other - shared;
    const smaller = Math.min(one, other);
    if (total <= 0 || smaller <= 0) {
        return 0;
    }
    return Math.max(shared / total, shared / smaller >= INSIDE ? 1 : 0);
}

/**
 * Looks at a frame of the camera.
 *
 * @param {HTMLCanvasElement} source The frame
 * @returns {Promise<{phone: number, persons: number, ms: number}|null>} Phone is the best score of a phone, from
 *          0 to 1; persons is how many people are seen; ms is how long it took. Null when it could not look.
 */
export async function detect(source) {
    const tf = Face.engine();
    if (!model || !tf || !source || !source.width) {
        return null;
    }
    const started = Date.now();
    const canvas = Face.toHelperCanvas(source, source.width, source.height, INPUT_WIDTH);
    let input = null;
    let result = null;
    try {
        input = tf.tidy(() => tf.browser.fromPixels(canvas).expandDims(0));
        result = await model.executeAsync(input);
        const scoreTensor = result.find((tensor) => tensor.shape[tensor.shape.length - 1] === CLASSES);
        const boxTensor = result.find((tensor) => tensor.shape[tensor.shape.length - 1] === 4);
        if (!scoreTensor || !boxTensor) {
            return null;
        }
        const scores = await scoreTensor.data();
        const boxes = await boxTensor.data();
        let phone = 0;
        const people = [];
        for (let index = 0; index < scoreTensor.shape[1]; index++) {
            phone = Math.max(phone, scores[index * CLASSES + PHONE]);
            const person = scores[index * CLASSES + PERSON];
            if (person >= PERSON_SCORE) {
                people.push({score: person, box: Array.from(boxes.subarray(index * 4, index * 4 + 4))});
            }
        }
        // The model proposes many boxes for one person: the best one stays and those over it go.
        people.sort((first, second) => second.score - first.score);
        const kept = [];
        people.forEach((candidate) => {
            if (!kept.some((other) => overlap(other.box, candidate.box) > SAME_BOX)) {
                kept.push(candidate);
            }
        });
        return {phone: phone, persons: kept.length, ms: Date.now() - started};
    } catch (error) {
        return null;
    } finally {
        tf.dispose([input, result]);
    }
}
