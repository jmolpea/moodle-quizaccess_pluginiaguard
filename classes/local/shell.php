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
 * Data of the secure exam page.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

use mod_quiz\quiz_settings;

/**
 * Builds what the template and the script of the secure exam page need.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shell {
    /**
     * Data for the template of the secure exam page.
     *
     * @param quiz_settings $quizobj The quiz
     * @param array $options Options of the quiz, see {@see config::options_from_record()}
     * @param \stdClass $user The user who takes the exam
     * @param \moodle_page $page The page, used to build the address of the profile picture
     * @return array
     */
    public static function template_data(quiz_settings $quizobj, array $options, \stdClass $user, \moodle_page $page): array {
        $quiz = $quizobj->get_quiz();
        $viewurl = $quizobj->view_url()->out(false);

        $profileurl = '';
        if ($options['facematch'] && !empty($user->picture)) {
            $picture = new \user_picture($user);
            $picture->size = 200;
            $profileurl = $picture->get_url($page)->out(false);
        }

        $script = [
            'cmid' => (int) $quizobj->get_cmid(),
            'starturl' => $quizobj->start_attempt_url()->out(false),
            'viewurl' => $viewurl,
            'options' => $options,
            'heartbeat' => config::HEARTBEAT,
            'camerainterval' => config::camera_interval(),
            'screeninterval' => config::screen_interval(),
            'maxshots' => config::max_shots(),
            'maxbytes' => config::MAX_IMAGE_BYTES,
            'timelimit' => (int) ($quiz->timelimit ?? 0),
            'threshold' => config::match_threshold(),
            'faceurl' => (new \moodle_url('/mod/quiz/accessrule/pluginiaguard/thirdparty/faceapi'))->out(false),
            'objectsurl' => (new \moodle_url('/mod/quiz/accessrule/pluginiaguard/thirdparty/cocossd'))->out(false),
            'profileurl' => $profileurl,
            'watermark' => fullname($user),
            'traptext' => get_string('aitrap_text', config::COMPONENT, '{CANARY}'),
        ];

        $data = [
            'quizname' => format_string($quiz->name, true, ['context' => $quizobj->get_context()]),
            'viewurl' => $viewurl,
            'config' => json_encode($script),
            'retentiondays' => config::retention_days(),
            'hasretention' => config::retention_days() > 0,
            'pictureretentiondays' => config::picture_retention_days(),
            'haspictureretention' => self::pictures_go_first($options),
            'haschecks' => $options['camera'] || $options['screen'] || $options['blockscreens'] || $options['sidecam']
                || $options['micro'],
            'canhide' => $options['camera'] || $options['screen'] || $options['blockscreens'] || $options['micro']
                || $options['lockdown'],
            'aireview' => !empty($options['aireview']),
            'hasmaxviolations' => $options['maxviolations'] > 0,
            'maxviolations' => $options['maxviolations'],
        ];
        foreach (config::OPTIONS as $name) {
            $data[$name] = $options[$name];
        }
        return $data;
    }

    /**
     * Whether to tell the student that the pictures are deleted before the rest of what is recorded.
     *
     * @param array $options Options of the quiz
     * @return bool
     */
    protected static function pictures_go_first(array $options): bool {
        $days = config::picture_retention_days();
        $alldays = config::retention_days();
        $takes = $options['camera'] || $options['screen'] || $options['sidecam'];
        return $takes && $days > 0 && ($alldays <= 0 || $days < $alldays);
    }
}
