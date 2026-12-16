# Pluginia Exam Guard (quizaccess_pluginiaguard)

Supervised quizzes in Moodle **without installing anything on the student's computer** and without any
external service. Exam Guard is a quiz access rule: the student takes the quiz inside a secure exam page of
your own Moodle, which checks the computer first, keeps the exam in full screen, takes camera and screen
pictures, records what happens and gives each session an integrity score with its evidence.

**Status: beta (0.9.0-beta).** Built for Moodle 4.5 to 5.3. Try it on a test site before a real exam.

| | |
|---|---|
| Moodle | 4.5 LTS to 5.3 |
| PHP | 8.1 or later (whatever your Moodle version requires) |
| Databases | PostgreSQL, MariaDB, MySQL |
| Student browser | Chrome or Edge on a computer; see *Browsers* |
| External services | None. No licence, no account, no data leaves your site |
| Licence | GNU GPL v3 or later |
| Copyright | 2026 RSMAX Consulting S.L. |

## What it does

Each quiz chooses its own protections (*Quiz settings > Extra restrictions on attempts*):

- **Secure exam page.** The attempt is shown only inside a page of the plugin. The quiz refuses to serve
  the questions anywhere else, and stops serving them if that page stops giving signs of life. This is
  enforced on the server, not only in the browser.
- **Full screen and clipboard lockdown.** The exam runs in full screen. Leaving it hides the exam until
  the student comes back. Copy, cut, paste, the context menu, printing and the usual keyboard shortcuts
  are blocked and recorded.
- **A single display.** The exam is hidden while a second monitor, a projector or a wireless display is
  connected (Chrome and Edge).
- **Camera pictures**, with an identity photo at the start. Optionally the browser checks **on the
  student's own device** that exactly one face is in front of the camera.
- **Screen pictures.** The student must share the whole screen, not a window or a tab.
- **Second camera.** The student's phone, logged in to Moodle with a QR code, shows the desk from the side.
- **Signs of automation and AI.** Input that does not come from a keyboard or a mouse, answers that change
  without anybody typing, browsers driven by a program, marks left by known AI extensions, pages answered
  faster than anybody can read, and a hidden instruction with a made-up word: an AI assistant that reads
  the page tends to use the word in the answer.
- **Watermark** with the name of the student over the exam, to discourage photos of the screen.
- **Lock after N violations**, until a teacher unlocks the session.

For teachers:

- **Report** of the sessions of a quiz: state, violations, integrity score from 0 to 100, confidence
  (high, moderate or low) and verdict on automation. It can be downloaded.
- **Evidence of a session**: summary, identity photo next to the profile picture, timeline of events and
  galleries of camera, screen and second camera pictures, with the doubtful ones marked.
- **Live panel**: who is taking the exam now, whether their page still answers, their violations and
  their last camera picture.

The score is a guide to decide which sessions to review. **It is never a verdict, and the plugin never
changes a grade.**

## What it cannot do

No web page can do these things, and no product that works without an installation does them either:

- It cannot physically stop a second device (a phone, another computer). The second camera is the answer
  to that, and it depends on where the student places it.
- It cannot see virtual machines, remote desktop tools, hardware video splitters or programs that hide
  from screen capture.
- Everything that runs in the browser can be tampered with by a skilled student. That is why the plugin
  enforces the session on the server and keeps evidence: a session that stops reporting, restarts or
  shows signs of tampering is flagged.

Exam Guard makes cheating harder, more visible and easier to prove. It does not make it impossible.

## Browsers

Every protection works in Chrome and Edge on Windows, macOS, Linux and ChromeOS.

A quiz that asks for something the browser cannot do is not opened in that browser: the secure exam page
tells the student to use Chrome or Edge on a computer. In practice, *A single display* (on by default)
needs Chrome or Edge, because Firefox and Safari cannot tell how many displays are connected. Without that
option they can take the exam, with a weaker lock of the keyboard. Phones and tablets cannot share the
screen; use them only as second camera.

The site must be served over HTTPS: browsers give access to camera and screen only on secure pages.

## Installation

1. Copy this folder to `mod/quiz/accessrule/pluginiaguard` (in Moodle 5.1 and later,
   `public/mod/quiz/accessrule/pluginiaguard`), or install the zip from *Site administration > Plugins >
   Install plugins*.
2. Visit *Site administration > Notifications*.
3. Review *Site administration > Plugins > Activity modules > Quiz > Pluginia Exam Guard*.
4. In a quiz: *Settings > Extra restrictions on attempts > Pluginia Exam Guard > Yes*, and choose the
   protections.

Do not combine it with the quiz setting *Browser security: full screen pop-up*, nor with Safe Exam
Browser: each of them wants to own the window.

If your web server sends a `Permissions-Policy` header, it must allow `camera`, `display-capture`,
`fullscreen` and `window-management` for the site itself.

## Privacy

- Pictures and events are stored in your Moodle only (File API and three tables). Nothing is sent to
  third parties, and the plugin downloads nothing at run time.
- Students read what will be recorded and must accept it before any permission is asked.
- Face detection runs in the student's browser. The server receives only the number of faces.
- **Face comparison is off for the whole site by default.** If an administrator allows it, the browser
  compares each picture with the identity photo and sends only a similarity percentage. No biometric
  template is stored or leaves the device. Comparing faces is processing of biometric data in many
  jurisdictions: talk to your data protection officer before allowing it.
- Pictures are deleted automatically after a short period of their own (7 days by default); the report,
  the events and the score stay until the retention period of the evidence ends (90 days by default).
- The Privacy API is complete: export and deletion by user and by quiz.
- What is typed is never recorded.

## Capabilities

| Capability | Default roles |
|---|---|
| `quizaccess/pluginiaguard:viewreport` | Teacher, non-editing teacher, manager |
| `quizaccess/pluginiaguard:exportreport` | Teacher, manager |
| `quizaccess/pluginiaguard:managesessions` (unlock) | Teacher, non-editing teacher, manager |
| `quizaccess/pluginiaguard:deleteevidence` | Teacher, manager |
| `quizaccess/pluginiaguard:exempt` (take the quiz without protection) | Nobody |

Reports respect separate groups.

## Third-party code

`thirdparty/faceapi` contains [@vladmandic/face-api](https://github.com/vladmandic/face-api) 1.7.15 (MIT)
and three of its models. It is loaded only when a quiz uses the face check. See
`thirdparty/faceapi/readme_moodle.txt`.

## Development

Tests: `vendor/bin/phpunit --testsuite quizaccess_pluginiaguard_testsuite` and
`vendor/bin/behat --tags=@quizaccess_pluginiaguard`. The repository is checked with
[moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on Moodle 4.5 to 5.3 with PostgreSQL and
MariaDB (`.github/workflows/ci.yml`). Design and security notes are in `docs/`.
