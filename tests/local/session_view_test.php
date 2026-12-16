<?php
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

namespace quizaccess_pluginiaguard\local;

#[\PHPUnit\Framework\Attributes\CoversClass(session_view::class)]
/**
 * What the page of a session shows to the teacher.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\session_view
 */
final class session_view_test extends \advanced_testcase {
    /**
     * The data of an event is shown in words where there are words for it, and as it is where there are none.
     */
    public function test_details_in_words(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \quizaccess_pluginiaguard_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [, $quiz, , $context, $student] = $generator->create_protected_quiz();
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);
        $generator->create_event($session, 'face_missing', event_logger::WARNING, [
            'payload' => json_encode(['faces' => 0]),
            'timecreated' => time() - 30,
        ]);
        $generator->create_event($session, 'voice', event_logger::WARNING, [
            'payload' => json_encode(['count' => 2, 'level' => 24, 'mouth' => 1]),
            'duration' => 9000,
            'timecreated' => time() - 20,
        ]);
        $generator->create_event($session, 'phone_seen', event_logger::WARNING, [
            'payload' => json_encode(['score' => 72, 'box' => [1, 2]]),
            'timecreated' => time() - 10,
        ]);

        $data = session_view::template_data($session, $student, $context, false);

        $this->assertTrue($data['hasevents']);
        $details = array_column($data['events'], 'details');
        $this->assertSame('Faces: 0', $details[0]);
        $this->assertSame('count: 2, Loudness over the noise of the room: 24 dB, Mouth moving: Yes', $details[1]);
        // A value that is not a single piece of text or a number shows only its name.
        $this->assertSame('Certainty: 72 %, box', $details[2]);
    }
}
