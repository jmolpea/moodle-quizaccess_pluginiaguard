# Architecture

## The idea

A browser page cannot be trusted, so the plugin does not rely on what the page says to decide whether the
exam is served. The quiz serves the attempt pages only while a **session** exists on the server, belongs to
the same user and quiz, has passed its checks with evidence that reached the server, and has given a sign of
life in the last seconds. Everything the page does on top of that (full screen, blocking keys, pictures) is
deterrence and evidence.

## Pieces

| Piece | File | Role |
|---|---|---|
| Access rule | `rule.php` | Decides whether the attempt pages are served. Quiz options. |
| Secure exam page | `launch.php`, `templates/shell.mustache`, `amd/src/shell.js` | Consent, checks, frame with the attempt, heartbeat, pictures, overlays. |
| Guard inside the attempt | `amd/src/inframe.js` | Keeps an attempt page hidden unless it is inside the secure page. |
| Sessions | `classes/local/session_manager.php` | Life cycle, secrets, locking, cleaning. |
| Events | `classes/local/event_logger.php` | Closed list of event types; severity decided by the server. |
| Pictures | `classes/local/capture_store.php` | Validation, re-encoding and storage in the File API. |
| Score | `classes/local/scorer.php` | Integrity score, confidence, verdict on automation. |
| Web services | `classes/external/` | `start_session`, `sync`, `upload_capture`, `end_session`, `get_live_sessions`. |
| Teacher pages | `report.php`, `session.php`, `live.php`, `action.php` | Report, evidence, live panel, unlock and delete. |
| Second camera | `sidecam.php`, `amd/src/sidecam.js` | Page opened on the student's phone. |
| Observers | `classes/observer.php` | Bind the session to the attempt; end or delete it with the attempt; look for the trap word. |
| Live watch | `amd/src/monitor.js`, `face.js`, `objects.js`, `voice.js`, `environment.js` | Watches the camera and the microphone on the student's device and decides what deserves a notice and what a record. |
| Review with AI | `classes/local/reviewer.php`, `classes/local/ai/`, `review.php`, `classes/task/process_reviews.php`, `classes/task/ai_review.php` | Queue of sessions, evidence sent, request to the service, opinion stored. Optional. |
| Task | `classes/task/cleanup.php` | Closes dead sessions, deletes the pictures after their own period (the record of each stays, with a size of zero) and the sessions after the retention period. |

## Life of a session

    SETUP (0) -> READY (1) -> ACTIVE (2) -> ENDED (3)
                                  |    \--> ABANDONED (4)   no sign of life for a long time
                                  \-------> LOCKED (5) ----> ENDED   a teacher unlocks it

1. The student opens `launch.php` and accepts the conditions. `start_session` creates the session in
   **SETUP** and returns a random secret (48 hexadecimal characters). The server stores only its SHA-256.
2. The page runs the checks and uploads the pictures that the quiz asks for (identity photo, first screen
   picture, first picture of the second camera).
3. `sync(ready=true)` moves the session to **READY** only if those pictures exist on the server.
4. The page loads `startattempt.php` in a frame. The rule finds a live session, so the quiz needs no
   pre-flight form. When the attempt is created, the observer binds the session to it: **ACTIVE**.
5. Every 15 seconds the page calls `sync` with the events since the last call. A session with no sign of
   life for longer than the grace period (90 seconds by default) stops serving the attempt: the next
   attempt page asks for the pre-flight check, and only the secure page can pass it, with its secret.
6. Submitting the attempt ends the session and calculates the score. Closing the page ends it too; the
   attempt stays in progress and going back to it is recorded as a restart.

## What the rule checks on every attempt page

- `Sec-Fetch-Dest: document` (the page is being loaded in a tab, not in a frame): the pre-flight check is
  required, and it cannot pass. Browsers set this header themselves; a page cannot change it.
- No live session for this user, quiz and attempt: the same.
- The latest session is locked: `prevent_access()` stops the user.
- Users with `quizaccess/pluginiaguard:exempt` and quizzes without the option: the rule does not exist.

The review of a finished attempt is not protected.

## Why a frame

Camera and screen streams die when the page that owns them navigates. The secure page owns them and never
navigates; the quiz moves from page to page inside the frame. The frame is same-origin, so the secure page
can attach its listeners to each attempt page as it loads. The frame is covered from the moment it
leaves a page until the lockdown is attached to the next one, which happens as soon as its questions exist;
the analysis of the answers starts when the page has finished loading.

## Face library

`thirdparty/faceapi/face-api.js` checks for an AMD loader, and Moodle has one, so `amd/src/face.js` loads it
with a script tag inside a hidden same-origin helper frame, where there is no loader. Models are read from
the plugin folder. Nothing is downloaded from other sites.

## Live watch

Every detector of `monitor.js` follows the same steps, so that one slip does not become an alert: a notice
to the student when something lasts a little; a record (with a camera picture) only if it goes on or
repeats; then a quiet period that starts at two minutes and doubles up to ten. Everything it records is a
warning, never a violation.

| Detector | Looks | Notice | Record |
|---|---|---|---|
| No face | every 2.5 s | 3 looks (about 8 s) | `face_missing` at 8 looks (about 20 s), or at the third notice in 5 minutes |
| Several faces | every 2.5 s | 2 looks | `face_multiple` at 3 looks |
| Head turned | every 2.5 s, against the student's own usual position (median of the last 120 looks) | 2 looks in a row | `gaze_away` at 4 episodes in 5 minutes, or 8 looks in a row |
| Phone | every 5 s or more, score 0.5 or higher | 2 sightings in 30 s | `phone_seen` at 4 in 2 minutes |
| Second person | same look, score 0.6 or higher | 2 looks in a row | `person_extra` at 3 |
| Voice | every second: speech band 10 dB over the room and a pitch of 80 to 400 Hz, in seconds without key presses | 4 s | `voice` at 10 s, or 3 episodes in 5 minutes |

A look that finds no face is repeated with the settings of the identity photo, and with a larger picture where
the browser has graphics acceleration, before it counts. Where a look is slow (no graphics acceleration: about
two to four seconds in tests), the next one waits ten times as long as the look took, so the watch gets slower instead
of making the exam stutter, and the mouth is not watched. For the missing face, time counts as well as looks
(7 s in two looks for the notice, 20 s in three for the record), so that a slow computer still notices an empty chair.

The object model runs with the TensorFlow.js that the face library already carries, inside the same helper
frame. It is not started without WebGL, and it stops itself after three looks slower than 1.5 s; both cases
are recorded as `objects_off`. The voice detector keeps no sound: it reads the level and the pitch of
100 ms frames and forgets them.

## Review with AI

`reviewer::queue()` stores one pending row per session in `quizaccess_pluginiaguard_rev` and an ad hoc
task sends them. The daily task queues the sessions ended in the last three days in the quizzes that chose
a daily mode. `reviewer::evidence()` builds what is sent: events and counts, never names or ids; pictures
are chosen by `choose_shots()` (the identity photo, then the flagged ones, then the rest, each group spread over the session). The answer is
checked against a closed list of verdicts and assessments and its text is stored as plain text. A failure
stores a short reason, never the key. The opinion is shown; nothing in the plugin acts on it.

Two classes talk to the services. `anthropic_provider` uses the Messages API of Claude. `openai_provider`
uses the chat completions format and serves OpenAI, Google Gemini (its OpenAI-compatible address), DeepSeek
and "another service": the address and the model used when the site names none are constants of
`config` (`AI_ENDPOINTS`, `AI_MODELS`), and only "another service" uses the address typed in the settings.
Its request carries nothing but the model and the messages, which is what all of them accept.

## Differences between Moodle versions

None in the plugin code. `mod_quiz\local\access_rule_base` is the same from 4.5 to 5.3. The tests submit an
attempt with `process_submit()` where it exists (5.x) and with `process_finish()` in 4.5.

## Limits set in code

| Limit | Value |
|---|---|
| Heartbeat | 15 s (5 s while the second camera is being connected) |
| Sessions started per user and quiz | 20 per hour |
| Events per call / per session | 60 / 5,000 |
| Picture size / side | 100 B to 400 KiB / 32 to 1,920 px |
| Time between two pictures of the same kind | 2 s |
| Identity photos per session | 5 |
| Pictures of each kind per session | site setting, 150 by default |
| Second camera | the phone sends every camera interval; the server keeps one picture per stretched interval and none past the limit, and still counts the phone as present |
| Sessions in the live panel | 300 |
| Pictures sent to the AI service per session | site setting, 6 by default (0 to 20) |
| Sessions reviewed with AI in one run | site setting, 200 by default; a run stops after 15 minutes |
| Events sent to the AI service per session | 200 |
