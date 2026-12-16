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

#[\PHPUnit\Framework\Attributes\CoversClass(capture_store::class)]
/**
 * What the server accepts as a picture and how it stores it.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\local\capture_store
 */
final class capture_store_test extends \advanced_testcase {
    /**
     * The generator of the plugin.
     *
     * @return \quizaccess_pluginiaguard_generator
     */
    private function plugin_generator(): \quizaccess_pluginiaguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('quizaccess_pluginiaguard');
    }

    /**
     * A session to store pictures in.
     *
     * @return \stdClass
     */
    private function session(): \stdClass {
        [, $quiz, , , $student] = $this->plugin_generator()->create_protected_quiz(['camera' => 1]);
        return $this->plugin_generator()->create_session(['quizid' => $quiz->id, 'userid' => $student->id]);
    }

    /**
     * A valid picture is drawn again by the server and stored as a file of the quiz.
     */
    public function test_store_reencodes_and_saves(): void {
        $this->resetAfterTest();
        $session = $this->session();
        // Data after the end of the image must not reach the stored file.
        $original = $this->plugin_generator()->jpeg() . '<?php echo "payload"; ?>';

        $shot = capture_store::store($session, 'camera', 'periodic', $original, 1, 80);

        $file = get_file_storage()->get_file($session->contextid, config::COMPONENT, config::FILEAREA, $shot->id, '/', 'shot.jpg');
        $this->assertNotFalse($file);
        $content = $file->get_content();
        $this->assertStringNotContainsString('payload', $content);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($content)[2]);
        $this->assertEquals($session->userid, $file->get_userid());
        $this->assertSame(0, (int) $shot->flagged);
        $this->assertSame(strlen($content), (int) $shot->filesize);
    }

    /**
     * The image of a picture, or false when it is no longer stored.
     *
     * @param \stdClass $session Session record
     * @param \stdClass $shot Picture record
     * @return \stored_file|bool
     */
    private function image(\stdClass $session, \stdClass $shot) {
        return get_file_storage()->get_file($session->contextid, config::COMPONENT, config::FILEAREA, $shot->id, '/', 'shot.jpg');
    }

    /**
     * Pictures go when their own period ends; what the browser saw in them stays, and so does the session.
     */
    public function test_purge_pictures_deletes_images_and_keeps_records(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        $now = time();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $old = $generator->create_session([
            'quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended', 'timecreated' => $now - 8 * DAYSECS,
        ]);
        $recent = $generator->create_session([
            'quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended', 'timecreated' => $now - 6 * DAYSECS,
        ]);
        $oldshot = $generator->create_shot($old, 'camera', 0);
        $oldscreen = $generator->create_shot($old, 'screen');
        $recentshot = $generator->create_shot($recent, 'camera', 1);

        $this->assertSame(2, capture_store::purge_pictures($now));

        $this->assertFalse($this->image($old, $oldshot));
        $this->assertFalse($this->image($old, $oldscreen));
        $this->assertNotFalse($this->image($recent, $recentshot));
        $kept = $DB->get_record(config::TABLE_SHOTS, ['id' => $oldshot->id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $kept->filesize);
        $this->assertSame(0, (int) $kept->faces);
        $this->assertTrue($DB->record_exists(config::TABLE_SESSIONS, ['id' => $old->id]));

        // The summary still counts the picture without a face, and tells stored pictures from deleted ones.
        $stats = scorer::stats($old);
        $this->assertSame(1, $stats['noface']);
        $this->assertSame(0, $stats['camerashots']);
        $this->assertSame(0, $stats['storedshots']);
        $this->assertSame(2, $stats['deletedshots']);
        $this->assertSame(1, scorer::stats($recent)['storedshots']);

        // Nothing is left to do until more sessions reach the age.
        $this->assertSame(0, capture_store::purge_pictures($now));
        $this->assertSame(1, capture_store::purge_pictures($now + 2 * DAYSECS));
        $this->assertFalse($this->image($recent, $recentshot));
    }

    /**
     * With the period at zero the pictures stay as long as the session, and a shorter period later reaches them.
     */
    public function test_purge_pictures_respects_zero_and_a_shorter_period(): void {
        $this->resetAfterTest();
        $generator = $this->plugin_generator();
        $now = time();
        [, $quiz, , , $student] = $generator->create_protected_quiz(['camera' => 1]);
        $session = $generator->create_session([
            'quizid' => $quiz->id, 'userid' => $student->id, 'state' => 'ended', 'timecreated' => $now - 5 * DAYSECS,
        ]);
        $shot = $generator->create_shot($session, 'identity', 1);

        set_config('pictureretentiondays', 0, config::COMPONENT);
        $this->assertSame(0, capture_store::purge_pictures($now));
        $this->assertNotFalse($this->image($session, $shot));

        set_config('pictureretentiondays', 30, config::COMPONENT);
        $this->assertSame(0, capture_store::purge_pictures($now));
        $this->assertNotFalse($this->image($session, $shot));

        set_config('pictureretentiondays', 2, config::COMPONENT);
        $this->assertSame(1, capture_store::purge_pictures($now));
        $this->assertFalse($this->image($session, $shot));
    }

    /**
     * Things that are not acceptable pictures.
     *
     * @return array[]
     */
    public static function bad_pictures(): array {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        return [
            'empty' => [''],
            'text' => [str_repeat('not a picture ', 20)],
            'png' => [$png . str_repeat('x', 200)],
            'jpeg header only' => ["\xFF\xD8\xFF\xE0" . str_repeat('x', 300)],
            'too big' => ["\xFF\xD8\xFF" . str_repeat('x', config::MAX_IMAGE_BYTES)],
        ];
    }

    /**
     * Anything that is not a JPEG of an accepted size is rejected.
     *
     * @dataProvider bad_pictures
     * @param string $binary What the browser sent
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bad_pictures')]
    public function test_clean_jpeg_rejects(string $binary): void {
        $this->expectException(\moodle_exception::class);
        capture_store::clean_jpeg($binary);
    }

    /**
     * Pictures that are too small or too large in pixels are rejected.
     */
    public function test_clean_jpeg_checks_dimensions(): void {
        $this->expectException(\moodle_exception::class);
        capture_store::clean_jpeg($this->plugin_generator()->jpeg(16, 16));
    }

    /**
     * A session stores at most the number of pictures of each kind that the site allows.
     */
    public function test_store_respects_the_limit(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('maxshots', 10, config::COMPONENT);
        $session = $this->session();
        $jpeg = $this->plugin_generator()->jpeg();
        for ($i = 0; $i < 10; $i++) {
            capture_store::store($session, 'camera', 'periodic', $jpeg, null, null);
        }
        // Another kind has its own count.
        capture_store::store($session, 'screen', 'periodic', $jpeg, null, null);

        try {
            capture_store::store($session, 'camera', 'periodic', $jpeg, null, null);
            $this->fail('The limit was not applied');
        } catch (\moodle_exception $exception) {
            $this->assertSame('errorcapturelimit', $exception->errorcode);
        }
        $this->assertSame(10, $DB->count_records(config::TABLE_SHOTS, ['sessionid' => $session->id, 'kind' => 'camera']));
    }

    /**
     * An unknown kind of picture is rejected.
     */
    public function test_store_rejects_unknown_kind(): void {
        $this->resetAfterTest();
        $session = $this->session();
        $this->expectException(\moodle_exception::class);
        capture_store::store($session, 'audio', 'periodic', $this->plugin_generator()->jpeg(), null, null);
    }

    /**
     * Which pictures are marked for review.
     *
     * @return array[]
     */
    public static function flags(): array {
        return [
            'one face' => ['camera', 'periodic', 1, null, false],
            'no face' => ['camera', 'periodic', 0, null, true],
            'two faces' => ['camera', 'periodic', 2, null, true],
            'not counted' => ['camera', 'periodic', null, null, false],
            'low similarity' => ['camera', 'periodic', 1, 20, true],
            'high similarity' => ['camera', 'periodic', 1, 85, false],
            'screen periodic' => ['screen', 'periodic', null, null, false],
            'screen after incident' => ['screen', 'focus', null, null, true],
            'second camera' => ['sidecam', 'periodic', null, null, false],
        ];
    }

    /**
     * Pictures without one face, with a different face or taken after an incident are marked for review.
     *
     * @dataProvider flags
     * @param string $kind Kind of picture
     * @param string $reason Why it was taken
     * @param int|null $faces Faces counted
     * @param int|null $match Similarity
     * @param bool $expected Whether it is marked
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('flags')]
    public function test_is_flagged(string $kind, string $reason, ?int $faces, ?int $match, bool $expected): void {
        $this->resetAfterTest();
        $this->assertSame($expected, capture_store::is_flagged($kind, $reason, $faces, $match));
    }
}
