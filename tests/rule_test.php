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

use mod_quiz\quiz_settings;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\session_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/pluginiaguard/rule.php');
require_once($CFG->dirroot . '/course/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_pluginiaguard::class)]
/**
 * The access rule: when the quiz serves the attempt and when it does not.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard
 */
final class rule_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * The rule of a quiz for a user.
     *
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return \quizaccess_pluginiaguard|null
     */
    private function rule(int $quizid, int $userid): ?\quizaccess_pluginiaguard {
        return \quizaccess_pluginiaguard::make(quiz_settings::create($quizid, $userid), time(), false);
    }

    /**
     * Deletes a course module, with the function that each version of Moodle has for it.
     *
     * @param \stdClass $course The course
     * @param \stdClass $cm The course module
     * @return void
     */
    private function delete_module(\stdClass $course, \stdClass $cm): void {
        $actions = \core_courseformat\formatactions::cm($course->id);
        if (method_exists($actions, 'delete')) {
            $actions->delete($cm->id);
        } else {
            course_delete_module($cm->id);
        }
    }

    /**
     * Duplicates a course module, with the function that each version of Moodle has for it.
     *
     * @param \stdClass $course The course
     * @param \stdClass $cm The course module
     * @return \cm_info The copy
     */
    private function duplicate_module(\stdClass $course, \stdClass $cm): \cm_info {
        $actions = \core_courseformat\formatactions::cm($course->id);
        if (method_exists($actions, 'duplicate')) {
            return $actions->duplicate($cm->id);
        }
        return duplicate_module($course, get_fast_modinfo($course)->get_cm($cm->id));
    }

    /**
     * The options chosen in the quiz form are saved, loaded with the quiz and deleted with it.
     */
    public function test_settings_are_saved_loaded_and_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz, $cm, , $student] = $this->plugin_generator()->create_protected_quiz([
            'camera' => 1,
            'facecheck' => 1,
            'facematch' => 1,
            'maxviolations' => 4,
        ]);

        $record = $DB->get_record(config::TABLE_SETTINGS, ['quizid' => $quiz->id], '*', MUST_EXIST);
        $this->assertSame(1, (int) $record->camera);
        $this->assertSame(1, (int) $record->facecheck);
        $this->assertSame(4, (int) $record->maxviolations);
        // The site does not allow comparing faces, so the quiz cannot switch it on.
        $this->assertSame(0, (int) $record->facematch);

        $options = config::quiz_options(quiz_settings::create($quiz->id, $student->id)->get_quiz());
        $this->assertTrue($options['enabled']);
        $this->assertTrue($options['camera']);
        $this->assertFalse($options['facematch']);
        $this->assertSame(4, $options['maxviolations']);

        $session = $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);
        $this->delete_module($course, $cm);
        $this->assertFalse($DB->record_exists(config::TABLE_SETTINGS, ['quizid' => $quiz->id]));
        $this->assertFalse($DB->record_exists(config::TABLE_SESSIONS, ['id' => $session->id]));
    }

    /**
     * A quiz without the option, or a user who is exempt, gets no rule.
     */
    public function test_rule_applies_only_when_enabled_and_not_exempt(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        [$course, $quiz, , $context, $student] = $this->plugin_generator()->create_protected_quiz();
        $plain = $generator->create_module('quiz', ['course' => $course->id]);

        $this->setUser($student);
        $this->assertNull($this->rule($plain->id, $student->id));
        $this->assertInstanceOf(\quizaccess_pluginiaguard::class, $this->rule($quiz->id, $student->id));

        $roleid = $generator->create_role();
        assign_capability('quizaccess/pluginiaguard:exempt', CAP_ALLOW, $roleid, $context->id);
        $generator->role_assign($roleid, $student->id, $context->id);
        $this->assertNull($this->rule($quiz->id, $student->id));
    }

    /**
     * The attempt is served only with a live session, and never to a page loaded outside the frame.
     */
    public function test_preflight_is_required_without_a_live_session(): void {
        $this->resetAfterTest();
        [, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz();
        $this->setUser($student);
        $rule = $this->rule($quiz->id, $student->id);

        $this->assertTrue($rule->is_preflight_check_required(null));

        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'setup',
        ]);
        $this->assertTrue($rule->is_preflight_check_required(null));

        session_manager::make_ready($session, config::options_for_quiz((int) $quiz->id));
        $this->assertFalse($rule->is_preflight_check_required(null));

        try {
            $_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
            $this->assertTrue($rule->is_preflight_check_required(null));
        } finally {
            unset($_SERVER['HTTP_SEC_FETCH_DEST']);
        }
    }

    /**
     * Going on with an attempt that already existed binds the waiting session to it.
     */
    public function test_preflight_binds_an_existing_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        [, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz();
        $this->setUser($student);
        $session = $this->plugin_generator()->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
        ]);
        $rule = $this->rule($quiz->id, $student->id);

        $this->assertFalse($rule->is_preflight_check_required(321));

        $stored = $DB->get_record(config::TABLE_SESSIONS, ['id' => $session->id]);
        $this->assertEquals(321, $stored->attemptid);
        $this->assertSame(session_manager::ACTIVE, (int) $stored->state);
        $this->assertTrue($rule->is_preflight_check_required(999));
    }

    /**
     * The form before the attempt passes only with the secret of a live session of the same user and quiz.
     */
    public function test_validate_preflight_check(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        [, $otherquiz, , , $otherstudent] = $generator->create_protected_quiz();
        $this->setUser($student);
        $rule = $this->rule($quiz->id, $student->id);

        $good = $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ready']);
        $stale = $generator->create_session([
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'state' => 'ready',
            'timelastbeat' => time() - HOURSECS,
        ]);
        $foreign = $generator->create_session(['quizid' => $otherquiz->id, 'userid' => $student->id, 'state' => 'ready']);
        $notmine = $generator->create_session(['quizid' => $quiz->id, 'userid' => $otherstudent->id, 'state' => 'ready']);

        $this->assertSame([], $rule->validate_preflight_check(['pluginiaguardtoken' => $good->token], [], [], null));
        foreach (['', 'abc', $stale->token, $foreign->token, $notmine->token] as $token) {
            $errors = $rule->validate_preflight_check(['pluginiaguardtoken' => $token], [], [], null);
            $this->assertArrayHasKey('pluginiaguardnotice', $errors);
        }
        $this->assertArrayHasKey('pluginiaguardnotice', $rule->validate_preflight_check([], [], [], null));
    }

    /**
     * A locked session stops its user; other users are not affected.
     */
    public function test_prevent_access_when_locked(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        [$course, $quiz, , , $student] = $generator->create_protected_quiz();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'locked']);

        $this->setUser($student);
        $this->assertIsString($this->rule($quiz->id, $student->id)->prevent_access());

        $this->setUser($other);
        $this->assertFalse($this->rule($quiz->id, $other->id)->prevent_access());
    }

    /**
     * The quiz page tells students about the rule and gives teachers the links to the reports.
     */
    public function test_description_links_for_teachers_only(): void {
        $this->resetAfterTest();
        [$course, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($student);
        $this->assertCount(1, $this->rule($quiz->id, $student->id)->description());

        $this->setUser($teacher);
        $description = $this->rule($quiz->id, $teacher->id)->description();
        $this->assertCount(2, $description);
        $this->assertStringContainsString('report.php', $description[1]);
        $this->assertStringContainsString('live.php', $description[1]);
    }

    /**
     * Duplicating a quiz copies its options but not its sessions.
     */
    public function test_backup_and_restore_keep_the_options(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz, $cm, , $student] = $this->plugin_generator()->create_protected_quiz([
            'screen' => 1,
            'aitrap' => 1,
            'lockdown' => 0,
            'maxviolations' => 7,
        ]);
        $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended']);

        $copy = $this->duplicate_module($course, $cm);

        $record = $DB->get_record(config::TABLE_SETTINGS, ['quizid' => $copy->instance], '*', MUST_EXIST);
        $this->assertSame(1, (int) $record->enabled);
        $this->assertSame(1, (int) $record->screen);
        $this->assertSame(1, (int) $record->aitrap);
        $this->assertSame(0, (int) $record->lockdown);
        $this->assertSame(7, (int) $record->maxviolations);
        $this->assertSame(0, $DB->count_records(config::TABLE_SESSIONS, ['quizid' => $copy->instance]));
    }
}
