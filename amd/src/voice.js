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
 * Listens to the microphone to notice when somebody speaks during the exam.
 *
 * The sound is measured in the browser and thrown away: nothing is recorded, nothing is sent and no words are
 * recognised. Ten times a second the module looks at how loud the band of the voice is, compared with the usual
 * noise of the room, and at whether the sound has the regular beat of a voice (the vibration of the vocal cords),
 * which the clicks of a keyboard, a fan or a door do not have. Whispering has no such beat and is not noticed.
 *
 * @module     quizaccess_pluginiaguard/voice
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Samples looked at each time, and milliseconds between two looks.
const SAMPLES = 2048;
const TICK = 100;

// Band of the voice, in hertz, in which the level is measured.
const BAND_LOW = 300;
const BAND_HIGH = 3400;

// Pitch of a human voice, in hertz.
const PITCH_LOW = 80;
const PITCH_HIGH = 400;

// Decibels over the noise of the room from which a sound counts, and level under which nothing counts.
const MARGIN = 10;
const SILENCE = -85;

// How alike two consecutive vibrations have to be (0 to 1) to take the sound as a voice.
const BEAT = 0.5;

// Decibels that the noise of the room is allowed to rise each look: about 12 in a minute.
const RISE = 0.02;

// Decibels over the noise of the room that fill the level bar.
const BAR_RANGE = 40;

// Largest level that is reported, in decibels over the noise of the room: more than this says nothing more.
const LEVEL_TOP = 60;

// The signal is reduced to one sample out of this many before looking for the beat.
const STEP = 4;

let context = null;
let analyser = null;
let source = null;
let timer = 0;
let spectrum = null;
let wave = null;
let floor = null;
let current = 0;
let frames = {total: 0, loud: 0, voiced: 0, level: 0};

/**
 * Loudness of the band of the voice, in decibels.
 *
 * @returns {number}
 */
function bandLevel() {
    analyser.getFloatFrequencyData(spectrum);
    const width = context.sampleRate / SAMPLES;
    const first = Math.max(1, Math.round(BAND_LOW / width));
    const last = Math.min(spectrum.length - 1, Math.round(BAND_HIGH / width));
    let power = 0;
    for (let index = first; index <= last; index++) {
        if (isFinite(spectrum[index])) {
            power += Math.pow(10, spectrum[index] / 10);
        }
    }
    return power > 0 ? 10 * Math.log10(power) : -120;
}

/**
 * How regular the vibration of the sound is at the pitch of a voice.
 *
 * @returns {number} From 0 (noise) to 1 (a pure tone)
 */
function beat() {
    analyser.getFloatTimeDomainData(wave);
    const length = Math.floor(wave.length / STEP);
    const signal = new Float32Array(length);
    let energy = 0;
    for (let index = 0; index < length; index++) {
        let sum = 0;
        for (let inner = 0; inner < STEP; inner++) {
            sum += wave[index * STEP + inner];
        }
        signal[index] = sum / STEP;
        energy += signal[index] * signal[index];
    }
    if (energy <= 0) {
        return 0;
    }
    const rate = context.sampleRate / STEP;
    const shortest = Math.max(2, Math.floor(rate / PITCH_HIGH));
    const longest = Math.min(Math.floor(length / 2), Math.ceil(rate / PITCH_LOW));
    let best = 0;
    for (let lag = shortest; lag <= longest; lag++) {
        let together = 0;
        let one = 0;
        let other = 0;
        for (let index = 0; index + lag < length; index++) {
            together += signal[index] * signal[index + lag];
            one += signal[index] * signal[index];
            other += signal[index + lag] * signal[index + lag];
        }
        const scale = Math.sqrt(one * other);
        if (scale > 0) {
            best = Math.max(best, together / scale);
        }
    }
    return best;
}

/**
 * One look at the sound.
 */
function listen() {
    if (!analyser) {
        return;
    }
    const level = bandLevel();
    if (floor === null || level < floor) {
        floor = floor === null ? level : floor + (level - floor) * 0.3;
    } else {
        floor += RISE;
    }
    current = level - floor;
    frames.total++;
    if (level > SILENCE && current >= MARGIN) {
        frames.loud++;
        if (beat() >= BEAT) {
            frames.voiced++;
            frames.level = Math.max(frames.level, current);
        }
    }
}

/**
 * Whether the browser can measure sound.
 *
 * @returns {boolean}
 */
export function isSupported() {
    return Boolean(window.AudioContext || window.webkitAudioContext);
}

/**
 * Starts listening to a microphone. It has to be called after a click of the user, as browsers ask.
 *
 * @param {MediaStream} stream The microphone
 * @returns {Promise<boolean>} Whether it is listening
 */
export async function start(stream) {
    stop();
    try {
        const Engine = window.AudioContext || window.webkitAudioContext;
        context = new Engine();
        if (context.state === 'suspended') {
            await context.resume();
        }
        analyser = context.createAnalyser();
        analyser.fftSize = SAMPLES;
        analyser.smoothingTimeConstant = 0.4;
        source = context.createMediaStreamSource(stream);
        // The sound goes to the meter only, never to the loudspeakers.
        source.connect(analyser);
    } catch (error) {
        stop();
        return false;
    }
    spectrum = new Float32Array(analyser.frequencyBinCount);
    wave = new Float32Array(SAMPLES);
    floor = null;
    current = 0;
    frames = {total: 0, loud: 0, voiced: 0, level: 0};
    timer = window.setInterval(listen, TICK);
    return true;
}

/**
 * Stops listening.
 */
export function stop() {
    window.clearInterval(timer);
    timer = 0;
    if (source) {
        source.disconnect();
    }
    if (context && context.state !== 'closed') {
        context.close();
    }
    context = null;
    analyser = null;
    source = null;
}

/**
 * Whether it is listening.
 *
 * @returns {boolean}
 */
export function isActive() {
    return analyser !== null;
}

/**
 * Level of the sound now, for a bar on the page.
 *
 * @returns {number} From 0 to 100
 */
export function meter() {
    return Math.max(0, Math.min(100, Math.round(current * 100 / BAR_RANGE)));
}

/**
 * What was heard since the last time this function was called.
 *
 * @returns {{speech: number, sound: number, level: number}} Speech is the share of the time, from 0 to 1, in which
 *          a voice was heard; sound is the share in which anything was clearly louder than the room; level is how
 *          many decibels over the noise of the room the voice reached.
 */
export function read() {
    const heard = frames;
    frames = {total: 0, loud: 0, voiced: 0, level: 0};
    if (heard.total < 3) {
        return {speech: 0, sound: 0, level: 0};
    }
    return {
        speech: heard.voiced / heard.total,
        sound: heard.loud / heard.total,
        level: Math.min(LEVEL_TOP, Math.round(heard.level)),
    };
}
