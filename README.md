# Pluginia Exam Guard (quizaccess_pluginiaguard)

Supervised quizzes in Moodle **without installing anything on the student's computer** and with no
external service unless you choose to switch one on. Exam Guard is a quiz access rule: the student takes the quiz inside a secure exam page of
your own Moodle, which checks the computer first, keeps the exam in full screen, takes camera and screen
pictures, records what happens and gives each session an integrity score with its evidence.

**Status: beta (0.10.0-beta).** Built for Moodle 4.5 to 5.3. Try it on a test site before a real exam.

| | |
|---|---|
| Moodle | 4.5 LTS to 5.3 |
| PHP | 8.1 or later (whatever your Moodle version requires) |
| Databases | PostgreSQL, MariaDB, MySQL |
| Student browser | Chrome or Edge on a computer; see *Browsers* |
| External services | None by default: no licence, no account, no data leaves your site. The optional review with AI sends data to the AI service you configure |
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
- **Camera pictures**, with an identity photo at the start.
- **Live watch of the camera, on the student's own device.** Each one is chosen separately: that exactly
  one face is in front of the camera, where the head points (turning to one side again and again), and
  whether a mobile phone or a second person appears in the picture.
- **Listening for voices.** The microphone measures on the student's device whether somebody speaks.
  Nothing is recorded or sent and no words are recognised.
- **Screen pictures.** The student must share the whole screen, not a window or a tab.
- **Second camera.** The student's phone, logged in to Moodle with a QR code, shows the desk from the side.
- **Signs of automation and AI.** Input that does not come from a keyboard or a mouse, answers that change
  without anybody typing, browsers driven by a program, marks left by known AI extensions, pages answered
  faster than anybody can read, typing with a machine-like rhythm, and a hidden instruction with a
  made-up word: an AI assistant that reads the page tends to use the word in the answer. The same
  instruction, with another word, is drawn very faintly as a picture for assistants that look at the
  screen instead of reading the page. The graphics card of a virtual machine or a remote session is
  recorded as a hint.
- **Watermark** with the name of the student over the exam, to discourage photos of the screen.
- **Lock after N violations**, until a teacher unlocks the session.
- **Rules and notices for the student.** Before anything starts, the student reads how this exam is
  supervised, what to do, what not to do and what happens when a rule is broken, and must accept it.
  During the exam a notice says what has just been noticed, so that it can be put right, and a second one
  says when it has been recorded.

To keep false alarms low, what the camera and the microphone notice follows one pattern: first a notice to
the student, a record only if it goes on or comes back, and then a quiet period that grows. These records
are **warnings**: they lower the score a little and are shown to the teacher with a picture, but they never
count towards the lock.

For teachers:

- **Report** of the sessions of a quiz: state, violations, integrity score from 0 to 100, confidence
  (high, moderate or low) and verdict on automation. It can be downloaded.
- **Evidence of a session**: summary, identity photo next to the profile picture, timeline of events and
  galleries of camera, screen and second camera pictures, with the doubtful ones marked.
- **Live panel**: who is taking the exam now, whether their page still answers, their violations and
  their last camera picture.
- **Review with AI (optional).** For large courses, an AI model can read the events and a few pictures of
  a session and say whether the alerts look real or false alarms. See *Review with AI*.

The score is a guide to decide which sessions to review. **It is never a verdict, and the plugin never
changes a grade.**

## What it cannot do

No web page can do these things, and no product that works without an installation does them either:

- It cannot physically stop a second device (a phone, another computer). The second camera is the answer
  to that, and it depends on where the student places it.
- It cannot reliably see virtual machines, remote desktop tools, hardware video splitters or programs
  that hide from screen capture. The graphics card is a hint that is easy to fake, and a browser without
  graphics acceleration looks the same as some remote sessions.
- The live watch estimates; it does not know. It follows the head, not the eyes, and does not judge
  looking down. The object model is small: a remote control or a calculator can pass for a phone, and a
  phone out of the picture is not seen. Whispering is not heard. None of it has been validated with a
  large group of real students: run a pilot and read the warnings with the pictures before trusting them.
- An AI assistant is free to ignore the trap, and many read the page without leaving a trace.
- Everything that runs in the browser can be tampered with by a skilled student. That is why the plugin
  enforces the session on the server and keeps evidence: a session that stops reporting, restarts or
  shows signs of tampering is flagged.

Exam Guard makes cheating harder, more visible and easier to prove. It does not make it impossible.

## Review with AI

Off for the site and for every quiz by default. An administrator allows it and enters the service in
*Site administration > Plugins > Activity modules > Quiz > Pluginia Exam Guard*; then each quiz chooses
*on demand*, *every day, the sessions with alerts* or *every day, all the sessions*.

- Services, one for the whole site, each with the key that the administrator gets from it:

  | Service | Model used when the field is empty | Notes |
  | --- | --- | --- |
  | Claude (Anthropic) | `claude-opus-5-5` | Its own API; the answer is held to a JSON schema |
  | ChatGPT (OpenAI) | `gpt-6.3-astra` | Chat completions API |
  | Gemini (Google) | `gemini-4-carbon` | Through the OpenAI-compatible address of the Gemini API |
  | DeepSeek | `deepseek-flash` | The only DeepSeek model that accepts pictures |
  | Another service or your own server | none: it has to be written | Any server with the OpenAI chat format, at the address you give |

  The model must accept pictures. Any other model of the same service can be written in the settings; a
  smaller one costs much less and may be enough as a first filter. The identifiers of the models change
  with time: if a service rejects one, the report says so and the field takes the new name.
- Only the requests to Claude have been made against the real service (and only the rejected-key path).
  The other three follow the documentation of each company as read on 16 December 2026 and are covered by
  tests of the request and of the answer, not by calls to the real services.
- What is sent for each session: the list of events with their times and counts, and up to 6 pictures by
  default (0 to 20). Never the name of the student or any identifier of Moodle. The pictures do show the
  student, and the screen pictures show the name if the watermark is on.
- What comes back: a verdict (nothing relevant, worth a look, serious or inconclusive), a confidence, a
  short summary and an opinion on each kind of alert. It is shown in the report and in the evidence of the
  session, marked as written by an AI.
- It is an aid for the person who reviews. It never changes a grade, a score or the state of an exam, and
  it must not be the only ground for a decision about a student.
- Pictures are deleted after their own period (7 days by default). A session reviewed after that is judged
  on its events alone. The daily review looks at the sessions that ended in the last three days.
- With Claude, a request that the model declines for safety reasons is retried by the service with
  another model (server-side fallback). The other services have no such retry: a declined request ends as
  a failed review. Students are told before the exam that an AI service may be used.

## Browsers

Every protection works in Chrome and Edge on Windows, macOS, Linux and ChromeOS.

The search for a phone or a second person needs graphics acceleration in the browser. Where there is
none, that search is switched off for the session, the report says so, and the exam goes on.
The watch of the face and of the head works there too, but more slowly: it spaces its looks so that the
exam does not stutter, and takes longer to notice an empty chair.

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
`fullscreen`, `microphone` and `window-management` for the site itself.

## Privacy

- Pictures and events are stored in your Moodle only (File API and four tables). Nothing is sent to
  third parties and nothing is downloaded from other sites, with one exception that you must switch on:
  the review with AI sends the events and some pictures of the reviewed sessions to the service you
  configure. Pictures of people are personal data: check your agreement with that provider, or use a model
  on your own servers.
- Students read what will be recorded and must accept it before any permission is asked.
- The face, the direction of the head, the search for phones and people and the voice are worked out in
  the student's browser. The server receives the result (a count, a duration, a level) and, when a warning
  is recorded, one picture of the camera. Sound is never recorded or sent.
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
| `quizaccess/pluginiaguard:aireview` (send sessions to the AI service) | Teacher, manager |
| `quizaccess/pluginiaguard:exempt` (take the quiz without protection) | Nobody |

Reports respect separate groups.

## Third-party code

`thirdparty/faceapi` contains [@vladmandic/face-api](https://github.com/vladmandic/face-api) 1.7.15 (MIT)
and three of its models. It is loaded only when a quiz watches the face. See
`thirdparty/faceapi/readme_moodle.txt`.

`thirdparty/cocossd` contains the COCO-SSD lite MobileNet v2 model of
[tensorflow/tfjs-models](https://github.com/tensorflow/tfjs-models) 2.2.2 (Apache 2.0), with its weights
stored as 16-bit numbers (9 MB). The student's browser reads it from your site only when a quiz looks for
phones or people. See `thirdparty/cocossd/readme_moodle.txt`.

## Development

Tests: `vendor/bin/phpunit --testsuite quizaccess_pluginiaguard_testsuite` and
`vendor/bin/behat --tags=@quizaccess_pluginiaguard`. The repository is checked with
[moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on Moodle 4.5 to 5.3 with PostgreSQL and
MariaDB (`.github/workflows/ci.yml`). Design and security notes are in `docs/`.
