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

use mod_quiz\quiz_settings;

#[\PHPUnit\Framework\Attributes\CoversClass(shell::class)]
/**
 * What the student reads before accepting the exam.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\shell
 */
final class shell_test extends \advanced_testcase {
    /**
     * The page says that everything stays on the site only when no AI service may review the sessions.
     */
    public function test_where_the_data_goes(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \quizaccess_pluginiaguard_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
        [, $quiz, , , $student] = $generator->create_protected_quiz();
        $PAGE->set_url('/mod/quiz/accessrule/pluginiaguard/session.php');
        $quizobj = quiz_settings::create($quiz->id);
        $options = config::options_from_record(null);
        $onlyhere = get_string('consent_data', 'quizaccess_pluginiaguard');
        $withai = get_string('consent_data_ai', 'quizaccess_pluginiaguard');

        $options['aireview'] = config::AI_OFF;
        $data = shell::template_data($quizobj, $options, $student, $PAGE);
        $html = $OUTPUT->render_from_template('quizaccess_pluginiaguard/shell', $data);
        $this->assertStringContainsString($onlyhere, $html);
        $this->assertStringNotContainsString($withai, $html);

        $options['aireview'] = config::AI_DAILY_ALL;
        $data = shell::template_data($quizobj, $options, $student, $PAGE);
        $html = $OUTPUT->render_from_template('quizaccess_pluginiaguard/shell', $data);
        $this->assertStringContainsString($withai, $html);
        $this->assertStringNotContainsString($onlyhere, $html);
    }
}
