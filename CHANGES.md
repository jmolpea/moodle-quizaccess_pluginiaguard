# Changes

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
