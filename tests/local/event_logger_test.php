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

#[\PHPUnit\Framework\Attributes\CoversClass(event_logger::class)]
/**
 * What the server accepts from the browser about a session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\event_logger
 */
final class event_logger_test extends \advanced_testcase {
    /**
     * A session to log into.
     *
     * @return \stdClass
     */
    private function session(): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        return $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);
    }

    /**
     * What the camera and the microphone notice are warnings: only a microphone that stops counts for the lock.
     */
    public function test_live_watch_events_are_warnings(): void {
        foreach (['gaze_away', 'voice', 'phone_seen', 'person_extra', 'env_virtual'] as $type) {
            $this->assertSame(event_logger::WARNING, event_logger::severity($type), $type);
        }
        foreach (['objects_off', 'env_software', 'mic_ok'] as $type) {
            $this->assertSame(event_logger::INFO, event_logger::severity($type), $type);
        }
        $this->assertSame(event_logger::VIOLATION, event_logger::severity('mic_stopped'));
    }

    /**
     * Unknown types are dropped, the severity is the one of the server and violations are counted.
     */
    public function test_batch_uses_closed_list_and_server_severity(): void {
        global $DB;
        $this->resetAfterTest();
        $session = $this->session();
        $now = time();

        $violations = event_logger::log_batch($session, [
            ['type' => 'focus_lost', 'time' => $now, 'question' => 'question-3-1', 'duration' => 0, 'data' => ''],
            ['type' => 'copy', 'time' => $now, 'severity' => 0],
            ['type' => 'canary_hit', 'time' => $now],
            ['type' => 'made_up', 'time' => $now],
            ['type' => 'focus_back', 'time' => $now, 'duration' => 2500],
        ], $now);

        $this->assertSame(1, $violations);
        $this->assertSame(1, (int) $session->violations);
        $events = $DB->get_records_menu(config::TABLE_EVENTS, ['sessionid' => $session->id], 'id', 'eventtype, severity');
        $this->assertEquals(['focus_lost' => 2, 'copy' => 1, 'focus_back' => 0], $events);
        $this->assertSame('question-3-1', $DB->get_field(config::TABLE_EVENTS, 'questionid', ['eventtype' => 'focus_lost']));
        $this->assertEquals(2500, $DB->get_field(config::TABLE_EVENTS, 'duration', ['eventtype' => 'focus_back']));
    }

    /**
     * Times outside the life of the session are replaced by the time of the server.
     */
    public function test_batch_clamps_time(): void {
        global $DB;
        $this->resetAfterTest();
        $session = $this->session();
        $now = time();

        event_logger::log_batch($session, [
            ['type' => 'paste', 'time' => $now + DAYSECS],
            ['type' => 'cut', 'time' => 5],
        ], $now);

        $times = $DB->get_fieldset_select(config::TABLE_EVENTS, 'timecreated', 'sessionid = ?', [$session->id]);
        $this->assertEquals([$now, $now], array_map('intval', $times));
    }

    /**
     * One call stores at most a fixed number of events.
     */
    public function test_batch_is_capped(): void {
        global $DB;
        $this->resetAfterTest();
        $session = $this->session();
        $events = array_fill(0, event_logger::MAX_BATCH + 40, ['type' => 'page_view', 'time' => time()]);

        event_logger::log_batch($session, $events);

        $this->assertSame(event_logger::MAX_BATCH, $DB->count_records(config::TABLE_EVENTS, ['sessionid' => $session->id]));
    }

    /**
     * Payloads to clean.
     *
     * @return array[]
     */
    public static function payloads(): array {
        return [
            'known numbers' => ['{"keys": 12, "page": 2}', '{"keys":12,"page":2}'],
            'unknown keys dropped' => ['{"keys": 3, "text": "what I typed"}', '{"keys":3}'],
            'markup removed' => ['{"tag": "<script>alert(1)</script>"}', '{"tag":"scriptalert1script"}'],
            'nested dropped' => ['{"keys": {"a": 1}}', null],
            'not json' => ['hello', null],
            'empty' => ['', null],
            'too long' => ['{"keys": 1, "tag": "' . str_repeat('a', 900) . '"}', null],
            'floats rounded' => ['{"mean": 120.6}', '{"mean":121}'],
        ];
    }

    /**
     * The extra data of an event is reduced to known keys with numbers or plain words.
     *
     * @dataProvider payloads
     * @param string $json What the browser sent
     * @param string|null $expected What is stored
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('payloads')]
    public function test_clean_payload(string $json, ?string $expected): void {
        $this->assertSame($expected, event_logger::clean_payload($json));
    }

    /**
     * Server events must be in their own list.
     */
    public function test_server_events_are_checked(): void {
        global $DB;
        $this->resetAfterTest();
        $session = $this->session();

        event_logger::log_server($session, 'canary_hit');
        $this->assertSame(2, (int) $DB->get_field(config::TABLE_EVENTS, 'severity', ['eventtype' => 'canary_hit']));

        $this->expectException(\coding_exception::class);
        event_logger::log_server($session, 'focus_lost');
    }
}
