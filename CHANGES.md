# Changes

## 0.10.0-beta (2026122201)

- **Rules before the exam.** The page that the student must accept now says, for that quiz, how the exam is
  supervised, what to do, what not to do and what happens when a rule is broken, step by step, including
  when the exam is locked.
- **Notices during the exam.** A notice on the exam tells the student what has just been noticed (the face
  is not seen, looking away, a phone in sight, a voice, leaving the window...) so that it can be put right;
  a second one says when it has been recorded.
- **Live watch of the camera**, on the student's own device and off in every quiz until chosen: direction
  of the head, a mobile phone or a second person in the picture (new bundled model, COCO-SSD lite MobileNet
  v2, Apache 2.0). The face check now runs continuously instead of on each stored picture.
- **Lockdown between pages.** When the exam goes from one page to another, the next page stays covered until
  its questions are protected. Before, on a slow site, its questions could be read and copied for a few
  seconds with no notice and no record.
- **Listening for voices.** The microphone measures, on the student's device, whether somebody speaks.
  Nothing is recorded or sent and no words are recognised.
- **False alarms.** Every new detection first warns the student, is recorded only if it goes on or comes
  back, then stays quiet for a while, and is a warning: it never counts towards the lock. A face that does
  not match the identity photo needs two pictures in a row.
- **Slow computers.** Where the browser has no graphics acceleration, the search for a phone or a second
  person is switched off for that session and the report says so, and the watch of the face spaces its looks
  so that the exam does not stutter.
- The timeline of a session shows the data of the new events in words (faces counted, loudness of the
  voice, whether the mouth moved, certainty of a phone).
- What the browser had noticed in the last seconds before the exam was handed in, or before the page was
  closed, is no longer lost: the server takes it for two minutes after the end of the session.
- Leaving the picture for a moment three times in five minutes is recorded, like staying out of it.
- **Signs of automation and AI:** typing with a machine-like rhythm, a second trap word drawn as a faint
  picture for assistants that look at the screen, and the graphics card of a virtual machine or a remote
  session (a hint only).
- **Review with AI (optional, off by default).** An AI service that the site chooses (Claude, ChatGPT,
  Gemini or DeepSeek, or any other with the OpenAI chat format, including one on the site's own servers) gives an opinion on
  whether the alerts of a session look real or false alarms. Each quiz chooses: on demand for the sessions
  the teacher picks, every day for the sessions with alerts, or every day for all. It is advisory: it never
  changes a grade or the state of an exam. This is the only function that sends data out of the site. In the
  quizzes that use it, the page that the student accepts says so in plain sight, next to where the data is kept.
- New capability `quizaccess/pluginiaguard:aireview`, a table for the opinions (covered by the Privacy API,
  backup and restore) and a daily task.

## 0.9.0-beta (2026121601)

First version.

- Quiz access rule that serves the attempt only inside the secure exam page of the plugin, enforced on
  the server with a session that must keep giving signs of life.
- Protections chosen in each quiz: full screen and clipboard lockdown, a single display, camera pictures
  with identity photo, face check on the student's device, screen pictures, second camera with the
  student's phone, signs of automation and AI with a hidden trap word, watermark and lock after a number
  of violations.
- Report of sessions with integrity score, confidence and verdict on automation; evidence of each session;
  live panel; unlock and delete actions.
- Face comparison on the student's device, off for the whole site unless an administrator allows it.
- Automatic deletion of the pictures after a short period of their own (7 days by default) and of the rest
  of the evidence after the retention period (90 days by default). Complete Privacy API.
- English, Spanish and Brazilian Portuguese.
- Moodle 4.5 to 5.3.
