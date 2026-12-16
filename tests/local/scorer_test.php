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

#[\PHPUnit\Framework\Attributes\CoversClass(scorer::class)]
/**
 * Integrity score of a session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\scorer
 */
final class scorer_test extends \advanced_testcase {
    /**
     * Stats and the score they give.
     *
     * @return array[]
     */
    public static function scores(): array {
        return [
            'clean session' => [[], 100, 'high', 'none'],
            'two focus losses' => [['focuslost' => 2], 92, 'high', 'none'],
            'focus losses are capped' => [['focuslost' => 50], 70, 'moderate', 'none'],
            'time away' => [['focuslost' => 1, 'focusms' => 65000], 90, 'high', 'none'],
            'second display' => [['screenextended' => 1, 'fullscreenexit' => 2], 75, 'moderate', 'none'],
            'half of the pictures without a face' => [['facecounted' => 40, 'noface' => 20], 87, 'high', 'none'],
            'trap word found' => [['canary' => 1], 60, 'moderate', 'likely'],
            'automation program' => [['webdriver' => 1, 'synthetic' => 3], 30, 'low', 'likely'],
            'one synthetic input' => [['synthetic' => 1], 90, 'high', 'suspected'],
            'fast pages' => [['fastpages' => 2], 90, 'high', 'suspected'],
            'looking away' => [['gazeaway' => 2], 94, 'high', 'none'],
            'looking away is capped' => [['gazeaway' => 30], 88, 'high', 'none'],
            'a phone and a voice' => [['phone' => 1, 'voice' => 1], 89, 'high', 'none'],
            'another person' => [['extraperson' => 2], 88, 'high', 'none'],
            'virtual machine' => [['virtual' => 1], 90, 'high', 'none'],
            'mechanical typing alone' => [['steadypages' => 1], 92, 'high', 'suspected'],
            'mechanical typing and synthetic input' => [['steadypages' => 1, 'synthetic' => 1], 82, 'high', 'likely'],
            'everything at once' => [
                ['focuslost' => 50, 'screenextended' => 5, 'canary' => 1, 'webdriver' => 1, 'synthetic' => 9],
                0,
                'low',
                'likely',
            ],
        ];
    }

    /**
     * Each thing that happened takes points away, up to a ceiling for each kind.
     *
     * @dataProvider scores
     * @param array $stats Counts of a session
     * @param int $score Score expected
     * @param string $confidence Confidence expected
     * @param string $bot Verdict on automation expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('scores')]
    public function test_points(array $stats, int $score, string $confidence, string $bot): void {
        $this->assertSame($score, scorer::points($stats));
        $this->assertSame($confidence, scorer::confidence(scorer::points($stats)));
        $this->assertSame($bot, scorer::bot_verdict($stats));
    }

    /**
     * Rhythms of typing and whether they look like a program.
     *
     * @return array[]
     */
    public static function rhythms(): array {
        return [
            'too few keys to judge' => [59, 100, 5, false],
            'a person: irregular' => [200, 180, 120, false],
            'a person who types evenly' => [200, 150, 45, false],
            'a program: every key at the same pace' => [200, 100, 8, true],
            'a program: faster than a person can' => [200, 25, 20, true],
            'no time measured' => [200, 0, 0, false],
        ];
    }

    /**
     * Typing is taken as mechanical only with enough keys and an even or impossible pace.
     *
     * @dataProvider rhythms
     * @param int $keys Keys pressed in the page
     * @param int $mean Mean milliseconds between keys
     * @param int $sd Standard deviation of those milliseconds
     * @param bool $expected Whether it looks like a program
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rhythms')]
    public function test_steady_typing(int $keys, int $mean, int $sd, bool $expected): void {
        $this->assertSame($expected, scorer::steady_typing($keys, $mean, $sd));
    }

    /**
     * What the camera and the microphone noticed, and the pace of typing, are counted from the events.
     */
    public function test_score_counts_the_live_watch(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);

        foreach (['gaze_away', 'gaze_away', 'voice', 'phone_seen', 'person_extra', 'env_virtual', 'env_virtual'] as $type) {
            $generator->create_event($session, $type, event_logger::WARNING);
        }
        $generator->create_event($session, 'mic_stopped', event_logger::VIOLATION);
        $generator->create_event($session, 'objects_off', event_logger::INFO);
        $generator->create_event($session, 'page_summary', event_logger::INFO, [
            'duration' => 120000,
            'payload' => '{"questions":1,"answered":1,"keys":300,"mean":90,"sd":6}',
        ]);
        $generator->create_event($session, 'page_summary', event_logger::INFO, [
            'duration' => 120000,
            'payload' => '{"questions":1,"answered":1,"keys":300,"mean":170,"sd":110}',
        ]);

        $stats = scorer::score($session);

        $this->assertSame(2, $stats['gazeaway']);
        $this->assertSame(1, $stats['voice']);
        $this->assertSame(1, $stats['phone']);
        $this->assertSame(1, $stats['extraperson']);
        $this->assertSame(1, $stats['virtual']);
        $this->assertSame(1, $stats['capturestopped']);
        $this->assertSame(1, $stats['steadypages']);
        $this->assertSame('suspected', scorer::bot_verdict($stats));
    }

    /**
     * The counts come from the events and pictures stored for the session.
     */
    public function test_score_reads_events_and_pictures(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);

        $generator->create_event($session, 'focus_lost', event_logger::VIOLATION);
        $generator->create_event($session, 'focus_back', event_logger::INFO, ['duration' => 30000]);
        $generator->create_event($session, 'paste', event_logger::WARNING);
        $generator->create_event($session, 'page_summary', event_logger::INFO, [
            'duration' => 3000,
            'payload' => '{"questions":3,"answered":3}',
        ]);
        $generator->create_event($session, 'page_summary', event_logger::INFO, [
            'duration' => 90000,
            'payload' => '{"questions":3,"answered":3}',
        ]);
        $generator->create_shot($session, 'camera', 1);
        $generator->create_shot($session, 'camera', 0);
        $generator->create_shot($session, 'camera', 2, 10);
        $generator->create_shot($session, 'screen');

        $stats = scorer::score($session);

        $this->assertSame(1, $stats['focuslost']);
        $this->assertSame(30000, $stats['focusms']);
        $this->assertSame(1, $stats['clipboard']);
        $this->assertSame(2, $stats['pages']);
        $this->assertSame(1, $stats['fastpages']);
        $this->assertSame(3, $stats['camerashots']);
        $this->assertSame(1, $stats['noface']);
        $this->assertSame(1, $stats['multiface']);
        $this->assertSame(1, $stats['mismatch']);
        $this->assertSame(1, $stats['screenshots']);

        $stored = $DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id]);
        $this->assertSame(scorer::points($stats), (int) $stored->score);
        $this->assertSame(scorer::confidence((int) $stored->score), $stored->confidence);
        $this->assertSame('none', $stored->bot);
        $this->assertEquals($stats, json_decode($stored->stats, true));
    }
}
