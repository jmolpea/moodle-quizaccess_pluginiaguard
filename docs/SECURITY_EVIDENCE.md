# Security evidence

Where each control of the MindFree security guide for Moodle plugin developers is met. Paths are relative
to the plugin folder.

## Access control

| Entry point | Login and context | Capability |
|---|---|---|
| `launch.php` | `require_login($course, false, $cm)` | `mod/quiz:attempt`, or preview |
| `sidecam.php` | `require_login($course, false, $cm)` | Owner of the session, with the secret of the second camera (`hash_equals`) |
| `report.php` | `require_login($course, false, $cm)` | `quizaccess/pluginiaguard:viewreport`; download needs `exportreport` |
| `session.php` | `require_login($course, false, $cm)` | `viewreport`, and the student must be visible to the teacher (groups) |
| `live.php` | `require_login($course, false, $cm)` | `viewreport` |
| `action.php` | `require_login($course, false, $cm)` | `viewreport` and `managesessions` (unlock) or `deleteevidence` (delete) |
| `lib.php` (pictures) | `require_login` from `pluginfile.php` | `viewreport` and group check; private cache headers |
| `external\start_session` | `validate_context` | `mod/quiz:attempt`, or preview |
| `external\sync`, `upload_capture`, `end_session` | `validate_context` | Secret of a session of the same user |
| `external\get_live_sessions` | `validate_context` | `viewreport`, filtered by groups |

Students never see evidence, not even their own, except through the export of the Privacy API.

## State-changing requests

- Unlock and delete (`action.php`): GET shows a confirmation; only POST with `data_submitted()` and
  `require_sesskey()` acts.
- Web services are called through `lib/ajax/service.php`, which checks the session key.
- The quiz forms are those of the quiz module.

## Input

- No superglobals for input. Parameters are read with `required_param`/`optional_param` or declared in
  `execute_parameters()` with their type.
- The only server variable read is the `Sec-Fetch-Dest` request header, compared with a constant
  (`session_manager::outside_frame()`).
- Closed lists: event types, kinds of picture, reasons, end reasons, actions, session states.
- Site settings that are numbers are saved only inside their limits (`classes/admin/setting_bounded_int.php`),
  and read through the same limits (`config::bounded()`), so a value forced into the database is harmless too.
- The severity of an event is decided by the server; a severity sent by the browser is ignored.
- The extra data of an event is reduced to a fixed set of keys with whole numbers or short plain words.
- Pictures: size checked before decoding, JPEG signature, `getimagesizefromstring`, limits in pixels, and
  the image is **drawn again by the server** before it is stored, so nothing appended to it survives.

## Database and output

- Every query uses the DML API with bound parameters. No SQL is built from user input.
- Templates escape by default. The only unescaped values are HTML produced by Moodle renderers.
- Names of users go through `fullname()`; names of quizzes and courses through `format_string()`.

## Secrets

- No secret is written in the code and the plugin has no keys or passwords to configure.
- The secret of a session is generated with `random_bytes()`. Only its SHA-256 is stored, so a copy of
  the database does not let anybody take over a session.

## Third-party code and remote content

- One library, bundled, pinned and declared in `thirdpartylibs.xml`: @vladmandic/face-api 1.7.15 (MIT),
  with the SHA-256 of each file in `thirdparty/faceapi/readme_moodle.txt`.
- The plugin downloads nothing at run time and calls no external service.

## Abuse limits

See *Limits set in code* in `ARCHITECTURE.md`: sessions per hour, events per call and per session,
pictures per session, time between pictures, size of a picture.

## Secure by default

- The rule is off in every quiz until a teacher switches it on.
- Face comparison is off for the whole site until an administrator allows it.
- Nobody has the capability to take a protected quiz without protection.
- Pictures are deleted after 7 days and the rest of the evidence after 90 days, unless the administrator
  changes either period.

## Logging

Moodle events: session started, ended, locked, unlocked, viewed and deleted, and report viewed (report,
live panel or download). Exceptions are not swallowed: a failed call reaches the page, which shows it.

## Privacy

`classes/privacy/provider.php` declares the three tables with personal data and the stored files, and
implements export, deletion for a user, for a list of users and for a whole context.

**LEGAL-REVIEW-REQUIRED:** camera pictures, screen pictures and, if allowed, face comparison. The site
that uses the plugin needs a legal basis, information for students and, where the law asks for it, a data
protection impact assessment. Face comparison produces no stored template: the browser sends a similarity
percentage only.

## Known limits

Listed for users in `README.md`, *What it cannot do*. In short: controls that run in the browser can be
removed by the person who owns the browser; the server-side session and the evidence are what remains.
