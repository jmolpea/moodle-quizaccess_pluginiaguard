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

namespace quizaccess_pluginiaguard;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * The sessions follow what happens to the attempts of the quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\observer
 */
final class observer_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * Adds a short answer question to a quiz.
     *
     * @param \stdClass $quiz The quiz
     * @param \context_module $context Its context
     * @return void
     */
    private function add_question(\stdClass $quiz, \context_module $context): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $question = $generator->create_question('shortanswer', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Starts an attempt of a user, the way the quiz does.
     *
     * @param \stdClass $quiz The quiz
     * @param \stdClass $user The user
     * @return quiz_attempt
     */
    private function start_attempt(\stdClass $quiz, \stdClass $user): quiz_attempt {
        $quizobj = quiz_settings::create($quiz->id, $user->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $now = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $user->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return quiz_attempt::create($attempt->id);
    }

    /**
     * Answers the only question of an attempt and submits it.
     *
     * @param quiz_attempt $attemptobj The attempt
     * @param string $answer Text of the answer
     * @return void
     */
    private function submit(quiz_attempt $attemptobj, string $answer): void {
        $now = time();
        $attemptobj->process_submitted_actions($now, false, [1 => ['answer' => $answer]]);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit($now, false);
        } else {
            $attemptobj->process_finish($now, false);
        }
    }

    /**
     * A new attempt takes the session that was waiting for it; submitting the attempt ends the session.
     */
    public function test_session_follows_the_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz();
        $this->add_question($quiz, $context);
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
        ]);

        $attemptobj = $this->start_attempt($quiz, $student);
        $stored = $DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id]);
        $this->assertEquals($attemptobj->get_attemptid(), $stored->attemptid);
        $this->assertSame(session_manager::ACTIVE, (int) $stored->state);

        $this->submit($attemptobj, 'frog');
        $stored = $DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id]);
        $this->assertSame(session_manager::ENDED, (int) $stored->state);
        $this->assertSame('submitted', $stored->endreason);
        $this->assertSame(100, (int) $stored->score);
    }

    /**
     * An answer that contains the hidden word meant for AI assistants flags the session.
     */
    public function test_trap_word_in_an_answer_is_a_violation(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz(['aitrap' => 1]);
        $this->add_question($quiz, $context);
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
            'canary' => 'zamoreli',
        ]);

        $this->submit($this->start_attempt($quiz, $student), 'A frog, said the Zamoreli elder.');

        $stored = $DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id]);
        $this->assertTrue($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $session->id, 'eventtype' => 'canary_hit']));
        $this->assertSame(1, (int) $stored->violations);
        $this->assertSame('likely', $stored->bot);
        $this->assertSame(60, (int) $stored->score);
    }

    /**
     * The word of the trap drawn as a picture flags the session too, and the event says which trap it was.
     */
    public function test_picture_trap_word_in_an_answer(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz(['aitrap' => 1]);
        $this->add_question($quiz, $context);
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
            'canary' => 'zamoreli',
            'canaryimage' => 'quvandor',
        ]);

        $this->submit($this->start_attempt($quiz, $student), 'A frog, as the quvandor tale says.');

        $event = $DB->get_record(config::TABLE_EVENTS, ['sessionid' => $session->id, 'eventtype' => 'canary_hit']);
        $this->assertNotEmpty($event);
        $this->assertSame('image', json_decode($event->payload, true)['tag']);
        $this->assertSame('likely', $DB->get_field(config::TABLE_SESSIONS, 'bot', ['id' => $session->id]));
    }

    /**
     * An answer without the word leaves the session clean.
     */
    public function test_answer_without_the_trap_word(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz(['aitrap' => 1]);
        $this->add_question($quiz, $context);
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
            'canary' => 'zamoreli',
        ]);

        $this->submit($this->start_attempt($quiz, $student), 'frog');

        $this->assertFalse($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $session->id, 'eventtype' => 'canary_hit']));
        $this->assertSame('none', $DB->get_field(config::TABLE_SESSIONS, 'bot', ['id' => $session->id]));
    }

    /**
     * Deleting an attempt deletes its sessions, as it deletes its answers.
     */
    public function test_deleting_the_attempt_deletes_its_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz();
        $this->add_question($quiz, $context);
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
        ]);
        $attemptobj = $this->start_attempt($quiz, $student);

        $this->setAdminUser();
        quiz_delete_attempt($attemptobj->get_attempt(), $quiz);

        $this->assertFalse($DB->record_exists(config::TABLE_SESSIONS, ['id' => $session->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_EVENTS, ['sessionid' => $session->id]));
    }
}
