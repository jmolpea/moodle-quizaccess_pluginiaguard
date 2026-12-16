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
 * Watches the camera and the microphone during the exam, in the browser, and decides what deserves a notice.
 *
 * Every detector here is a guess that can be wrong, so none acts on one look. Each follows the same steps: when
 * something lasts a little, the student sees a notice on the screen and can correct it; only when it goes on or
 * comes back several times is it recorded, with a picture, and then the same thing is not recorded again for a
 * while that doubles each time. What is recorded are warnings for a person to review: they never lock the exam.
 *
 * Nothing leaves the device because of this module, apart from those few events and their pictures.
 *
 * @module     quizaccess_pluginiaguard/monitor
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Face from './face';
import * as Media from './media';
import * as Objects from './objects';
import * as Voice from './voice';

// Milliseconds between two looks at the face, and width of the frame that is looked at.
const TICK = 2500;
const FRAME_WIDTH = 640;

// A look at the face is followed by a rest this many times as long as the look took, and a look slower than this
// many milliseconds marks a device on which the mouth is not watched.
const FACE_REST = 10;
const FACE_HEAVY = 300;

// Looks in a row without a face that bring the notice (about 8 seconds) and the record (about 20 seconds).
const NOFACE_NOTICE = 3;
const NOFACE_RECORD = 8;

// On a slow computer the looks are far apart, so time counts too: the notice also comes after this many
// milliseconds without a face in two looks or more, and the record after this many in three or more.
const NOFACE_NOTICE_TIME = 7000;
const NOFACE_RECORD_TIME = 20000;

// Leaving the picture for a moment again and again is recorded too: this many notices within this many milliseconds.
const NOFACE_REPEATS = 3;
const NOFACE_WINDOW = 300000;

// Looks in a row with several faces that bring the notice and the record.
const MANY_NOTICE = 2;
const MANY_RECORD = 3;

// Looks in a row with one face that end either situation.
const FACE_BACK = 2;

// Direction of the head. The usual position is the middle value of the last looks (about five minutes), because
// cameras are often to one side of the screen; nothing is judged until there are enough looks.
const GAZE_HISTORY = 120;
const GAZE_WARMUP = 8;
// How far from the usual position the head has to turn (0.5 would be a full profile).
const GAZE_TURN = 0.18;
// Looks in a row turned away that make one episode and bring the notice, and that make a long one.
const GAZE_EPISODE = 2;
const GAZE_LONG = 8;
// Episodes inside the window (milliseconds) that are recorded.
const GAZE_REPEATS = 4;
const GAZE_WINDOW = 300000;

// Phone and second person. Milliseconds between two looks, and how slow a look can be before giving up.
const OBJECT_GAP = 5000;
const OBJECT_SLOW = 1500;
const OBJECT_SLOW_TIMES = 3;
// Score from which the model is taken to see a phone.
const PHONE_SCORE = 0.5;
// Sightings inside the short window that bring the notice, and inside the long one that are recorded.
const PHONE_NOTICE = 2;
const PHONE_NOTICE_WINDOW = 30000;
const PHONE_RECORD = 4;
const PHONE_RECORD_WINDOW = 120000;
// Looks in a row with two people or more that bring the notice and the record.
const PERSON_NOTICE = 2;
const PERSON_RECORD = 3;

// Voice. Milliseconds between two readings, and share of a reading in which a voice has to be heard.
const VOICE_TICK = 1000;
const VOICE_SHARE = 0.3;
// Milliseconds after a key press in which the sound is not judged: keyboards are loud near a laptop microphone.
const VOICE_TYPING = 1500;
// Readings without voice that end an episode, readings with voice that bring the notice and that are recorded.
const VOICE_GAP = 3;
const VOICE_NOTICE = 4;
const VOICE_RECORD = 10;
// Readings after which a voice that goes on is offered again for the record.
const VOICE_AGAIN = 30;
// Episodes inside the window (milliseconds) that are recorded.
const VOICE_REPEATS = 3;
const VOICE_WINDOW = 300000;
// Looks at the mouth while a voice is heard, milliseconds between them, and how much it has to open and close
// (as a share of the height of the face) to say that it moves.
const MOUTH_LOOKS = 8;
const MOUTH_GAP = 400;
const MOUTH_MOVES = 0.03;

// Milliseconds in which the same thing is not recorded again: it starts here and doubles up to the limit.
const QUIET_FIRST = 120000;
const QUIET_LIMIT = 600000;

/**
 * Middle value of some numbers.
 *
 * @param {number[]} values The numbers
 * @returns {number}
 */
function median(values) {
    const sorted = values.slice().sort((first, second) => first - second);
    const middle = Math.floor(sorted.length / 2);
    return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
}

/**
 * Keeps the times that are not older than a window.
 *
 * @param {number[]} times Times in milliseconds
 * @param {number} now The time now
 * @param {number} window Milliseconds
 * @returns {number[]}
 */
function recent(times, now, window) {
    return times.filter((time) => now - time <= window);
}

/**
 * Starts watching.
 *
 * @param {object} settings What to watch and how to tell
 * @param {boolean} settings.faces Whether to watch that one face, and only one, is in front of the camera
 * @param {boolean} settings.gaze Whether to watch the direction of the head
 * @param {boolean} settings.objects Whether to look for a phone or a second person
 * @param {boolean} settings.voice Whether to listen for voices
 * @param {Function} settings.frame Function that returns the video element of the camera, or null
 * @param {Function} settings.typing Function that returns the milliseconds since the last key press
 * @param {Function} settings.report Function that receives (type, data, duration) of what is recorded
 * @param {Function} settings.notify Function that receives (kind, recorded) to tell the student
 * @param {Function} settings.shot Function that receives the reason of a camera picture to take
 * @returns {{stop: Function, faceStatus: Function}}
 */
export function start(settings) {
    const face = {none: 0, many: 0, single: 0, status: 'ok', told: false, since: 0, warned: false, episodes: []};
    const gaze = {history: [], run: 0, since: 0, episodes: []};
    const phone = {hits: []};
    const person = {run: 0};
    const voice = {on: 0, gap: 0, level: 0, started: 0, episodes: [], mouths: [], sampling: false};
    const quiet = {};
    let stopped = false;
    let busy = false;
    let rest = 0;
    let heavy = false;
    let slow = 0;
    let faceTimer = 0;
    let objectTimer = 0;
    let voiceTimer = 0;

    /**
     * Whether something can be recorded now, noting that it is. The wait doubles each time.
     *
     * @param {string} kind What is recorded
     * @param {number} now The time now
     * @returns {boolean}
     */
    const mayRecord = (kind, now) => {
        const state = quiet[kind] || {until: 0, wait: QUIET_FIRST};
        if (now < state.until) {
            return false;
        }
        quiet[kind] = {until: now + state.wait, wait: Math.min(QUIET_LIMIT, state.wait * 2)};
        return true;
    };

    /**
     * A frame of the camera, or null when there is none to look at.
     *
     * @returns {HTMLCanvasElement|null}
     */
    const grab = () => {
        const video = settings.frame();
        if (!video || document.hidden || video.readyState < 2) {
            return null;
        }
        return Media.draw(video, video.videoWidth, video.videoHeight, FRAME_WIDTH, document);
    };

    /**
     * Changes what is known about the faces and tells it. A camera that loses the face again and again (poor light,
     * a student who sits far away) is recorded once and then left in peace for a while, like everything else here;
     * the return of the face is recorded only when its loss was.
     *
     * @param {string} status ok, face_missing or face_multiple
     * @param {number} count Faces seen
     * @param {number} [times] Times that the face was lost for a moment, when that is why it is recorded
     */
    const setFaceStatus = (status, count, times) => {
        face.status = status;
        if (status === 'ok') {
            if (face.told) {
                face.told = false;
                settings.report('face_ok', {faces: count});
            }
            return;
        }
        if (!mayRecord(status, Date.now())) {
            return;
        }
        face.told = true;
        settings.report(status, times ? {faces: count, count: times} : {faces: count});
        settings.notify(status === 'face_missing' ? 'noface' : 'manyfaces', true);
        settings.shot('face');
    };

    /**
     * Follows how many faces are in front of the camera.
     *
     * @param {number} count Faces seen in this look
     */
    const followFaces = (count) => {
        const now = Date.now();
        face.none = count === 0 ? face.none + 1 : 0;
        face.many = count > 1 ? face.many + 1 : 0;
        face.single = count === 1 ? face.single + 1 : 0;
        if (face.none <= 1) {
            face.since = now;
            face.warned = false;
        }
        const gone = now - face.since;
        let repeated = 0;
        if (!face.warned && (face.none >= NOFACE_NOTICE || (face.none >= 2 && gone >= NOFACE_NOTICE_TIME))) {
            face.warned = true;
            face.episodes = recent(face.episodes, now, NOFACE_WINDOW);
            face.episodes.push(now);
            settings.notify('noface', false);
            if (face.episodes.length >= NOFACE_REPEATS) {
                repeated = face.episodes.length;
                face.episodes = [];
            }
        }
        if (face.many === MANY_NOTICE) {
            settings.notify('manyfaces', false);
        }
        const missing = repeated > 0 || face.none >= NOFACE_RECORD || (face.none >= 3 && gone >= NOFACE_RECORD_TIME);
        if (missing && face.status !== 'face_missing') {
            setFaceStatus('face_missing', count, repeated);
        } else if (face.many >= MANY_RECORD && face.status !== 'face_multiple') {
            setFaceStatus('face_multiple', count);
        } else if (face.single >= FACE_BACK && face.status !== 'ok') {
            setFaceStatus('ok', count);
        }
    };

    /**
     * Follows the direction of the head.
     *
     * @param {number|null} turn Turn of the head in this look, or null when it is not known
     * @param {number} now The time now
     */
    const followGaze = (turn, now) => {
        if (turn === null) {
            gaze.run = 0;
            return;
        }
        gaze.history.push(turn);
        if (gaze.history.length > GAZE_HISTORY) {
            gaze.history.shift();
        }
        if (gaze.history.length < GAZE_WARMUP || Math.abs(turn - median(gaze.history)) <= GAZE_TURN) {
            gaze.run = 0;
            return;
        }
        gaze.run++;
        if (gaze.run === 1) {
            gaze.since = now;
        }
        gaze.episodes = recent(gaze.episodes, now, GAZE_WINDOW);
        if (gaze.run === GAZE_EPISODE) {
            gaze.episodes.push(now);
            settings.notify('gaze', false);
        }
        const repeated = gaze.run === GAZE_EPISODE && gaze.episodes.length >= GAZE_REPEATS;
        if ((repeated || gaze.run === GAZE_LONG) && mayRecord('gaze', now)) {
            settings.report('gaze_away', {count: gaze.episodes.length}, Math.max(TICK, now - gaze.since));
            settings.notify('gaze', true);
            settings.shot('gaze');
            gaze.episodes = [];
        }
    };

    /**
     * One look at the face.
     *
     * @returns {Promise<void>}
     */
    const lookAtFace = async() => {
        if (stopped || busy || Date.now() < rest) {
            return;
        }
        const canvas = grab();
        if (!canvas) {
            return;
        }
        busy = true;
        try {
            const start = Date.now();
            const seen = await Face.observe(canvas);
            // Where a look is slow (a computer without graphics acceleration) the exam must not stutter: the next
            // look waits in proportion, and the mouth is not watched.
            const took = Date.now() - start;
            rest = Date.now() + took * FACE_REST;
            heavy = took > FACE_HEAVY;
            if (stopped || seen.faces < 0) {
                return;
            }
            if (settings.faces) {
                followFaces(seen.faces);
            }
            if (settings.gaze) {
                followGaze(seen.faces === 1 ? seen.turn : null, Date.now());
            }
        } finally {
            busy = false;
        }
    };

    /**
     * Follows what the object model sees.
     *
     * @param {{phone: number, persons: number}} found What it sees in this look
     * @param {number} now The time now
     */
    const followObjects = (found, now) => {
        phone.hits = recent(phone.hits, now, PHONE_RECORD_WINDOW);
        if (found.phone >= PHONE_SCORE) {
            phone.hits.push(now);
            if (phone.hits.length >= PHONE_RECORD && mayRecord('phone', now)) {
                settings.report('phone_seen', {count: phone.hits.length, score: Math.round(found.phone * 100)});
                settings.notify('phone', true);
                settings.shot('phone');
                phone.hits = [];
            } else if (recent(phone.hits, now, PHONE_NOTICE_WINDOW).length >= PHONE_NOTICE) {
                settings.notify('phone', false);
            }
        }
        person.run = found.persons > 1 ? person.run + 1 : 0;
        if (person.run === PERSON_NOTICE) {
            settings.notify('person', false);
        }
        // Several faces are recorded on their own: the same people are not recorded twice.
        if (person.run >= PERSON_RECORD && face.status !== 'face_multiple' && mayRecord('person', now)) {
            settings.report('person_extra', {count: found.persons});
            settings.notify('person', true);
            settings.shot('person');
        }
    };

    /**
     * One look for a phone or a second person, and the appointment for the next one.
     *
     * @returns {Promise<void>}
     */
    const lookForObjects = async() => {
        if (stopped) {
            return;
        }
        let wait = OBJECT_GAP;
        const canvas = grab();
        const found = canvas ? await Objects.detect(canvas) : null;
        if (stopped) {
            return;
        }
        if (found) {
            slow = found.ms > OBJECT_SLOW ? slow + 1 : 0;
            if (slow >= OBJECT_SLOW_TIMES) {
                // This device is too slow for the model: better to say so than to freeze the exam.
                settings.report('objects_off', {tag: 'slow', ms: found.ms});
                return;
            }
            wait = Math.max(OBJECT_GAP, found.ms * 4);
            followObjects(found, Date.now());
        }
        objectTimer = window.setTimeout(lookForObjects, wait);
    };

    /**
     * Looks at the mouth a few times while a voice is heard, to tell whether it is the student who speaks.
     *
     * @returns {Promise<void>}
     */
    const watchMouth = async() => {
        if (voice.sampling || heavy) {
            return;
        }
        voice.sampling = true;
        for (let look = 0; look < MOUTH_LOOKS; look++) {
            if (stopped || voice.on === 0) {
                break;
            }
            const canvas = grab();
            const seen = canvas ? await Face.observe(canvas) : null;
            if (seen && seen.faces === 1 && seen.mouth !== null) {
                voice.mouths.push(seen.mouth);
            }
            await new Promise((resolve) => window.setTimeout(resolve, MOUTH_GAP));
        }
        voice.sampling = false;
    };

    /**
     * Records the voice that is being heard, if it is time to.
     *
     * @param {number} now The time now
     */
    const recordVoice = (now) => {
        if (!mayRecord('voice', now)) {
            return;
        }
        const data = {count: voice.episodes.length + 1, level: voice.level};
        if (voice.mouths.length >= 3) {
            data.mouth = Math.max(...voice.mouths) - Math.min(...voice.mouths) >= MOUTH_MOVES ? 1 : 0;
        }
        settings.report('voice', data, now - voice.started);
        settings.notify('voice', true);
        settings.shot('voice');
        voice.episodes = [];
    };

    /**
     * One reading of the microphone.
     */
    const listen = () => {
        if (stopped || !Voice.isActive()) {
            return;
        }
        const heard = Voice.read();
        const now = Date.now();
        const speaking = heard.speech >= VOICE_SHARE && settings.typing() > VOICE_TYPING;
        if (speaking) {
            if (voice.on === 0) {
                voice.started = now;
                voice.level = 0;
                voice.mouths = [];
            }
            voice.on++;
            voice.gap = 0;
            voice.level = Math.max(voice.level, heard.level);
            if (voice.on === 2 && settings.frame()) {
                watchMouth();
            }
            if (voice.on === VOICE_NOTICE) {
                settings.notify('voice', false);
            }
            if (voice.on === VOICE_RECORD || (voice.on > VOICE_RECORD && voice.on % VOICE_AGAIN === 0)) {
                recordVoice(now);
            }
            return;
        }
        if (voice.on === 0) {
            return;
        }
        voice.gap++;
        if (voice.gap < VOICE_GAP) {
            return;
        }
        // The episode is over. Short ones count only when they come back.
        voice.episodes = recent(voice.episodes, now, VOICE_WINDOW);
        if (voice.on >= VOICE_NOTICE && voice.on < VOICE_RECORD) {
            if (voice.episodes.length + 1 >= VOICE_REPEATS) {
                recordVoice(now);
            } else {
                voice.episodes.push(now);
            }
        }
        voice.on = 0;
        voice.gap = 0;
    };

    const camera = Face.isReady() && (settings.faces || settings.gaze);
    if (camera) {
        faceTimer = window.setInterval(lookAtFace, TICK);
    }
    if (settings.objects && Objects.isReady()) {
        objectTimer = window.setTimeout(lookForObjects, OBJECT_GAP);
    }
    if (settings.voice) {
        Voice.read();
        voiceTimer = window.setInterval(listen, VOICE_TICK);
    }

    return {
        stop: () => {
            stopped = true;
            window.clearInterval(faceTimer);
            window.clearTimeout(objectTimer);
            window.clearInterval(voiceTimer);
        },
        faceStatus: () => face.status,
    };
}
