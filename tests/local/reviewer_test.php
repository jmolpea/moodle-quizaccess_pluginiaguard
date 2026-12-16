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

use quizaccess_pluginiaguard\local\ai\failure;
use quizaccess_pluginiaguard\local\ai\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(reviewer::class)]
/**
 * Review of sessions with AI: what is queued, what is sent and what is kept of the answer.
 *
 * No test calls a real service: the provider is replaced by one that answers what the test says.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\reviewer
 */
final class reviewer_test extends \advanced_testcase {
    /**
     * Switches the review with AI on for the site.
     */
    private function allow_ai(): void {
        set_config('aienabled', 1, config::COMPONENT);
        set_config('aiapikey', 'key-for-tests', config::COMPONENT);
    }

    /**
     * The plugin generator.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * A provider that gives the same answer every time.
     *
     * @param string $text Text of the answer
     * @return provider
     */
    private function provider_that_answers(string $text): provider {
        $provider = $this->createMock(provider::class);
        $provider->method('ask')->willReturn(['text' => $text, 'model' => 'model-x', 'tokensin' => 1200, 'tokensout' => 90]);
        return $provider;
    }

    /**
     * A provider that fails every time.
     *
     * @param string $kind One of the kinds of failure
     * @return provider
     */
    private function provider_that_fails(string $kind): provider {
        $provider = $this->createMock(provider::class);
        $provider->method('ask')->willThrowException(new failure($kind, 'HTTP 000 detail'));
        return $provider;
    }

    /**
     * A session is queued once; asking again for one that is done queues it again.
     */
    public function test_queue(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz();
        $session = $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);

        $this->assertSame(1, reviewer::queue([$session->id, $session->id], 'en'));
        $this->assertSame(0, reviewer::queue([$session->id], 'en'));
        $review = reviewer::get((int) $session->id);
        $this->assertSame(reviewer::PENDING, (int) $review->status);
        $this->assertSame('en', $review->lang);
        $this->assertSame('English (en)', reviewer::language_name($review->lang));
        // A language that the site does not have falls back to English.
        $this->assertSame('English (en)', reviewer::language_name('xx_notinstalled'));

        $DB->set_field(config::TABLE_REVIEWS, 'status', reviewer::DONE, ['id' => $review->id]);
        $this->assertSame(1, reviewer::queue([$session->id], 'en'));
        $this->assertSame(1, $DB->count_records(config::TABLE_REVIEWS));
        $this->assertSame(reviewer::PENDING, (int) reviewer::get((int) $session->id)->status);
    }

    /**
     * The daily review takes the sessions that each quiz asks for, once they have ended and settled.
     */
    public function test_queue_daily(): void {
        global $DB;
        $this->resetAfterTest();
        $this->allow_ai();
        $generator = $this->plugin_generator();
        $hourago = time() - HOURSECS;
        $ended = ['state' => 'ended', 'timelastbeat' => $hourago];

        [, $alerts, , , $first] = $generator->create_protected_quiz(['aireview' => config::AI_DAILY_ALERTS]);
        [, $all, , , $second] = $generator->create_protected_quiz(['aireview' => config::AI_DAILY_ALL]);
        [, $manual, , , $third] = $generator->create_protected_quiz(['aireview' => config::AI_MANUAL]);

        $wanted = [];
        $flagged = ['quizid' => $alerts->id, 'userid' => $first->id, 'events' => 'focus_lost'];
        $wanted[] = $generator->create_session($flagged + $ended)->id;
        $generator->create_session(['quizid' => $alerts->id, 'userid' => $first->id] + $ended);
        $wanted[] = $generator->create_session(['quizid' => $all->id, 'userid' => $second->id] + $ended)->id;
        // Still going on, ended a moment ago, ended too long ago, and in a quiz reviewed only on request.
        $generator->create_session(['quizid' => $all->id, 'userid' => $second->id, 'state' => 'active']);
        $generator->create_session(['quizid' => $all->id, 'userid' => $second->id, 'state' => 'ended']);
        $generator->create_session(['quizid' => $all->id, 'userid' => $second->id, 'state' => 'ended',
            'timelastbeat' => time() - 5 * DAYSECS]);
        $generator->create_session(['quizid' => $manual->id, 'userid' => $third->id, 'events' => 'focus_lost'] + $ended);

        $this->assertSame(2, reviewer::queue_daily());
        $queued = $DB->get_fieldset_select(config::TABLE_REVIEWS, 'sessionid', '1 = 1');
        $this->assertEqualsCanonicalizing($wanted, array_map('intval', $queued));
        $this->assertSame(0, reviewer::queue_daily());
    }

    /**
     * Nothing is queued by the daily review while the site does not allow the review with AI.
     */
    public function test_queue_daily_needs_the_site_to_allow_it(): void {
        $this->resetAfterTest();
        $this->allow_ai();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['aireview' => config::AI_DAILY_ALL]);
        $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended',
            'timelastbeat' => time() - HOURSECS]);
        set_config('aienabled', 0, config::COMPONENT);

        $this->assertSame(0, reviewer::queue_daily());
        $this->assertSame(0, config::options_for_quiz((int) $quiz->id)['aireview']);
    }

    /**
     * The opinion of the model is stored with the session.
     */
    public function test_process_stores_the_opinion(): void {
        $this->resetAfterTest();
        $this->allow_ai();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended',
            'events' => 'focus_lost,phone_seen']);
        $generator->create_shot($session, 'camera', 1);
        reviewer::queue([$session->id], 'en');

        $answer = json_encode([
            'verdict' => 'review',
            'confidence' => 70,
            'summary' => 'Picture 1 shows the student alone. <b>The phone</b> cannot be seen.',
            'findings' => [
                ['alert' => 'phone_seen', 'assessment' => 'false_alarm', 'note' => 'No phone in picture 1.'],
                ['alert' => 'focus_lost', 'assessment' => 'confirmed', 'note' => 'It is in the list of events.'],
                ['alert' => 'made up', 'assessment' => 'guilty', 'note' => 'Dropped.'],
            ],
        ]);
        $result = reviewer::process($this->provider_that_answers("Here it is:\n" . $answer . "\nThanks."));

        $this->assertSame(['done' => 1, 'failed' => 0, 'left' => 0], $result);
        $review = reviewer::get((int) $session->id);
        $this->assertSame(reviewer::DONE, (int) $review->status);
        $this->assertSame('review', $review->verdict);
        $this->assertSame(70, (int) $review->confidence);
        $this->assertStringNotContainsString('<b>', $review->summary);
        $this->assertSame('model-x', $review->model);
        $this->assertSame(1, (int) $review->images);
        $this->assertSame(1200, (int) $review->tokensin);
        $findings = json_decode($review->findings, true);
        $this->assertSame(['phone_seen', 'focus_lost'], array_column($findings, 'alert'));
    }

    /**
     * Kinds of failure and what happens to the two sessions that are waiting.
     *
     * @return array[]
     */
    public static function failures(): array {
        return [
            'the service is busy: both wait' => [failure::TEMPORARY, ['done' => 0, 'failed' => 0, 'left' => 2]],
            'the key is wrong: one fails and the run stops' => [failure::CONFIG, ['done' => 0, 'failed' => 1, 'left' => 1]],
            'the answer is useless: both fail' => [failure::ANSWER, ['done' => 0, 'failed' => 2, 'left' => 0]],
        ];
    }

    /**
     * A failure never leaves a session half reviewed, and it says what went wrong without storing any secret.
     *
     * @dataProvider failures
     * @param string $kind Kind of failure
     * @param array $expected What the run reports
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function test_process_failures(string $kind, array $expected): void {
        global $DB;
        $this->resetAfterTest();
        $this->allow_ai();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        foreach ([1, 2] as $unused) {
            $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);
            reviewer::queue([$session->id], 'en');
        }

        $this->assertSame($expected, reviewer::process($this->provider_that_fails($kind)));

        $failed = $DB->get_records(config::TABLE_REVIEWS, ['status' => reviewer::FAILED]);
        $this->assertCount($expected['failed'], $failed);
        foreach ($failed as $review) {
            $this->assertStringStartsWith($kind, $review->error);
            $this->assertStringNotContainsString('key-for-tests', $review->error);
        }
    }

    /**
     * An answer that is not the object asked for is a failure, not an opinion.
     */
    public function test_parse_opinion_rejects_other_answers(): void {
        foreach (['I cannot help with that.', '{"verdict":"guilty","confidence":99}', '{"confidence":'] as $text) {
            try {
                reviewer::parse_opinion($text);
                $this->fail('Accepted: ' . $text);
            } catch (failure $failure) {
                $this->assertSame(failure::ANSWER, $failure->errorcode);
            }
        }
        $opinion = reviewer::parse_opinion('{"verdict":"clean","confidence":250,"summary":"Fine.","findings":"none"}');
        $this->assertSame(100, $opinion['confidence']);
        $this->assertSame([], $opinion['findings']);
    }

    /**
     * The pictures sent are the identity photo, then the flagged ones, then others spread over the exam.
     */
    public function test_choose_shots(): void {
        $shots = [];
        $add = static function (string $kind, int $flagged, int $filesize = 100) use (&$shots): void {
            $id = count($shots) + 1;
            $shots[] = (object) ['id' => $id, 'kind' => $kind, 'flagged' => $flagged, 'filesize' => $filesize,
                'timecreated' => 1000 + $id];
        };
        $add('identity', 0);
        foreach (range(1, 6) as $unused) {
            $add('camera', 0);
        }
        $add('camera', 1);
        $add('screen', 1);
        // Its image was deleted when the pictures expired.
        $add('camera', 1, 0);

        $ids = static fn(array $chosen): array => array_map(static fn($shot) => $shot->id, $chosen);

        $this->assertSame([], reviewer::choose_shots($shots, 0));
        $this->assertSame([1], $ids(reviewer::choose_shots($shots, 1)));
        $this->assertSame([1, 8, 9], $ids(reviewer::choose_shots($shots, 3)));
        $this->assertSame([1, 2, 5, 8, 9], $ids(reviewer::choose_shots($shots, 5)));
        $this->assertSame(range(1, 9), $ids(reviewer::choose_shots($shots, 20)));
    }

    /**
     * What is sent describes the session without saying who the student is.
     */
    public function test_evidence_does_not_identify_the_student(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz] = $generator->create_protected_quiz(['camera' => 1, 'facecheck' => 1]);
        $student = $this->getDataGenerator()->create_user([
            'firstname' => 'Zebedeo',
            'lastname' => 'Quintanilla',
            'username' => 'zquintanilla',
            'email' => 'zquintanilla@example.com',
        ]);
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);
        $generator->create_event($session, 'focus_lost', event_logger::VIOLATION);
        $generator->create_event($session, 'voice', event_logger::WARNING, [
            'duration' => 12000,
            'payload' => '{"level":18,"mouth":0}',
            'questionid' => 'question-5-3',
        ]);
        $generator->create_event($session, 'page_view', event_logger::INFO);
        $generator->create_shot($session, 'camera', 1);
        $generator->create_shot($session, 'camera', 0);
        set_config('aiimages', 1, config::COMPONENT);

        $evidence = reviewer::evidence($session);

        $facts = $evidence['facts'];
        $this->assertSame(['focus_lost', 'voice'], array_column($facts['alerts'], 'type'));
        $this->assertSame(['level' => 18, 'mouth' => 0], $facts['alerts'][1]['data']);
        $this->assertSame(3, $facts['alerts'][1]['question']);
        $this->assertEquals(12.0, $facts['alerts'][1]['lasted_seconds']);
        $this->assertArrayHasKey('voice', $facts['meaning_of_each_alert']);
        $this->assertContains('camera', $facts['supervision_enabled']);
        $this->assertCount(1, $evidence['pictures']);
        $this->assertNotFalse(base64_decode($evidence['pictures'][0]['data'], true));

        $text = json_encode($facts);
        foreach ([$student->firstname, $student->lastname, $student->username, $student->email, $session->ip] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
        $this->assertArrayNotHasKey('userid', $facts);
    }

    /**
     * Deleting a session deletes its review.
     */
    public function test_review_goes_with_the_session(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        $session = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);
        $generator->create_review($session);

        session_manager::delete_where(['id' => $session->id]);

        $this->assertSame(0, $DB->count_records(config::TABLE_REVIEWS));
    }
}
