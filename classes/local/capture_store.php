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

/**
 * Stores the pictures of a protected session.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

/**
 * Validates, cleans and stores the pictures of a session, and gives access to them.
 *
 * A picture is accepted only if it is a JPEG of a sensible size, and it is drawn again on the server before it is
 * stored, so nothing other than the image itself reaches the file area.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capture_store {
    /** @var string[] Kinds of picture. */
    public const KINDS = ['camera', 'screen', 'sidecam', 'identity'];

    /** @var string[] Reasons for taking a picture. */
    public const REASONS = [
        'periodic', 'start', 'focus', 'face', 'screens', 'fullscreen', 'clipboard', 'manual', 'gaze', 'phone', 'person',
        'voice',
    ];

    /** @var string[] Reasons that mark a camera picture for review whatever the faces counted in it. */
    public const CAMERA_ALERTS = ['gaze', 'phone', 'person', 'voice'];

    /** @var int Largest number of identity pictures of one session. */
    public const MAX_IDENTITY = 5;

    /**
     * Stores one picture.
     *
     * @param \stdClass $session Session record
     * @param string $kind One of {@see self::KINDS}
     * @param string $reason One of {@see self::REASONS}
     * @param string $binary The picture, as received
     * @param int|null $faces Faces counted by the browser, or null if it did not count
     * @param int|null $match Similarity with the reference face from 0 to 100, or null if not compared
     * @return \stdClass The stored picture record
     */
    public static function store(
        \stdClass $session,
        string $kind,
        string $reason,
        string $binary,
        ?int $faces,
        ?int $match
    ): \stdClass {
        global $DB;

        if (!in_array($kind, self::KINDS, true)) {
            throw new \moodle_exception('errorcapturekind', config::COMPONENT);
        }
        if (!in_array($reason, self::REASONS, true)) {
            $reason = 'periodic';
        }
        $limit = $kind === 'identity' ? self::MAX_IDENTITY : config::max_shots();
        $conditions = ['sessionid' => $session->id, 'kind' => $kind];
        if ($DB->count_records(config::TABLE_SHOTS, $conditions) >= $limit) {
            throw new \moodle_exception('errorcapturelimit', config::COMPONENT);
        }

        $clean = self::clean_jpeg($binary);

        $record = new \stdClass();
        $record->sessionid = $session->id;
        $record->kind = $kind;
        $record->reason = $reason;
        $record->timecreated = time();
        $record->faces = $faces === null ? null : max(0, min(99, $faces));
        $record->matchscore = $match === null ? null : max(0, min(100, $match));
        $record->flagged = self::is_flagged($kind, $reason, $record->faces, $record->matchscore) ? 1 : 0;
        $record->filesize = strlen($clean);

        $transaction = $DB->start_delegated_transaction();
        $record->id = $DB->insert_record(config::TABLE_SHOTS, $record);
        get_file_storage()->create_file_from_string([
            'contextid' => $session->contextid,
            'component' => config::COMPONENT,
            'filearea' => config::FILEAREA,
            'itemid' => $record->id,
            'filepath' => '/',
            'filename' => 'shot.jpg',
            'userid' => $session->userid,
        ], $clean);
        if ($kind === 'sidecam') {
            $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', $record->timecreated, ['id' => $session->id]);
        }
        $transaction->allow_commit();

        return $record;
    }

    /**
     * Records that the second camera is still sending, without keeping the picture.
     *
     * @param \stdClass $session Session record; its timesidecam is updated
     * @param string $binary The picture, as received: it must still be a valid picture
     * @return void
     */
    public static function touch_sidecam(\stdClass $session, string $binary): void {
        global $DB;
        self::clean_jpeg($binary);
        $session->timesidecam = time();
        $DB->set_field(config::TABLE_SESSIONS, 'timesidecam', $session->timesidecam, ['id' => $session->id]);
    }

    /**
     * Whether a picture deserves the attention of the teacher.
     *
     * @param string $kind Kind of picture
     * @param string $reason Reason for taking it
     * @param int|null $faces Faces counted, or null
     * @param int|null $match Similarity from 0 to 100, or null
     * @return bool
     */
    public static function is_flagged(string $kind, string $reason, ?int $faces, ?int $match): bool {
        if ($kind === 'camera' || $kind === 'identity') {
            if (($faces !== null && $faces !== 1) || in_array($reason, self::CAMERA_ALERTS, true)) {
                return true;
            }
            return $match !== null && $match < config::match_threshold();
        }
        if ($kind === 'screen') {
            return !in_array($reason, ['periodic', 'start'], true);
        }
        return false;
    }

    /**
     * Checks that some data is a JPEG picture of an accepted size and draws it again.
     *
     * @param string $binary The picture, as received
     * @return string The picture, encoded again by the server
     */
    public static function clean_jpeg(string $binary): string {
        $size = strlen($binary);
        if ($size < 100 || $size > config::MAX_IMAGE_BYTES || substr($binary, 0, 3) !== "\xFF\xD8\xFF") {
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }

        $image = false;
        set_error_handler(static function (): bool {
            // A damaged picture is rejected below; its warnings are not shown.
            return true;
        });
        try {
            $info = getimagesizefromstring($binary);
            if ($info && $info[2] === IMAGETYPE_JPEG) {
                $image = imagecreatefromstring($binary);
            }
        } finally {
            restore_error_handler();
        }
        if (!$image) {
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if ($width < 32 || $height < 32 || $width > config::MAX_IMAGE_SIDE || $height > config::MAX_IMAGE_SIDE) {
            imagedestroy($image);
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }

        ob_start();
        imagejpeg($image, null, 72);
        $clean = (string) ob_get_clean();
        imagedestroy($image);
        if ($clean === '') {
            throw new \moodle_exception('errorcaptureinvalid', config::COMPONENT);
        }
        return $clean;
    }

    /**
     * The pictures of a session, oldest first.
     *
     * @param int $sessionid Session id
     * @param string|null $kind Only this kind, or null for all
     * @return \stdClass[]
     */
    public static function get_shots(int $sessionid, ?string $kind = null): array {
        global $DB;
        $conditions = ['sessionid' => $sessionid];
        if ($kind !== null) {
            $conditions['kind'] = $kind;
        }
        return $DB->get_records(config::TABLE_SHOTS, $conditions, 'timecreated ASC, id ASC');
    }

    /**
     * The image of a stored picture.
     *
     * @param \stdClass $session Session record
     * @param \stdClass $shot Picture record
     * @return string|null The JPEG, or null when the image is no longer kept
     */
    public static function content(\stdClass $session, \stdClass $shot): ?string {
        if ((int) $shot->filesize === 0) {
            return null;
        }
        $file = get_file_storage()->get_file(
            $session->contextid,
            config::COMPONENT,
            config::FILEAREA,
            $shot->id,
            '/',
            'shot.jpg'
        );
        return $file ? $file->get_content() : null;
    }

    /**
     * Deletes the pictures of the sessions that started longer ago than the retention period of the pictures.
     *
     * Only the image goes. Its record stays, with a size of zero, because the summary and the score of the session
     * count on what the browser saw in each picture.
     *
     * @param int|null $now Current time, for tests
     * @return int Number of pictures deleted
     */
    public static function purge_pictures(?int $now = null): int {
        global $DB;
        $days = config::picture_retention_days();
        if ($days <= 0) {
            return 0;
        }
        $cutoff = ($now ?? time()) - $days * DAYSECS;
        // Sessions up to this start time were dealt with in earlier runs.
        $done = (int) get_config(config::COMPONENT, 'picturespurgedto');
        if ($cutoff <= $done) {
            return 0;
        }
        $sql = "SELECT sh.id, s.contextid
                  FROM {" . config::TABLE_SHOTS . "} sh
                  JOIN {" . config::TABLE_SESSIONS . "} s ON s.id = sh.sessionid
                 WHERE s.timecreated > :done AND s.timecreated <= :cutoff AND sh.filesize > 0
              ORDER BY sh.id ASC";
        $fs = get_file_storage();
        $total = 0;
        do {
            $shots = $DB->get_records_sql($sql, ['done' => $done, 'cutoff' => $cutoff], 0, 500);
            foreach ($shots as $shot) {
                $fs->delete_area_files($shot->contextid, config::COMPONENT, config::FILEAREA, $shot->id);
                $DB->set_field(config::TABLE_SHOTS, 'filesize', 0, ['id' => $shot->id]);
                $total++;
            }
        } while (count($shots) === 500);
        set_config('picturespurgedto', $cutoff, config::COMPONENT);
        return $total;
    }

    /**
     * Address of a picture. It is served only to users who can see the report of the quiz.
     *
     * @param int $contextid Module context id of the quiz
     * @param int $shotid Picture id
     * @return \moodle_url
     */
    public static function url(int $contextid, int $shotid): \moodle_url {
        return \moodle_url::make_pluginfile_url($contextid, config::COMPONENT, config::FILEAREA, $shotid, '/', 'shot.jpg');
    }
}
