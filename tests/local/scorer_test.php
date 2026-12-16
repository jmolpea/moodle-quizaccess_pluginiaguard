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
