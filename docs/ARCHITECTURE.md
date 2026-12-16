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
can attach its listeners to each attempt page as it loads.

## Face library

`thirdparty/faceapi/face-api.js` checks for an AMD loader, and Moodle has one, so `amd/src/face.js` loads it
with a script tag inside a hidden same-origin helper frame, where there is no loader. Models are read from
the plugin folder. Nothing is downloaded from other sites.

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
