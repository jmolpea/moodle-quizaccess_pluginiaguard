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
 * Names, limits and settings shared by the whole plugin.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\local;

/**
 * Names, limits and settings shared by the whole plugin.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string Component name. */
    public const COMPONENT = 'quizaccess_pluginiaguard';

    /** @var string Table with the options of each quiz. */
    public const TABLE_SETTINGS = 'quizaccess_pluginiaguard';

    /** @var string Table with the protected sessions. */
    public const TABLE_SESSIONS = 'quizaccess_pluginiaguard_ses';

    /** @var string Table with what happened in each session. */
    public const TABLE_EVENTS = 'quizaccess_pluginiaguard_evt';

    /** @var string Table with the pictures of each session. */
    public const TABLE_SHOTS = 'quizaccess_pluginiaguard_shot';

    /** @var string File area of the pictures; the item id is the id of the picture. */
    public const FILEAREA = 'capture';

    /** @var string[] Yes/no options of a quiz, as named in its table and (with the plugin prefix) in the quiz form. */
    public const OPTIONS = [
        'lockdown', 'blockscreens', 'camera', 'screen', 'facecheck', 'facematch', 'gaze', 'objects', 'micro', 'sidecam',
        'aitrap', 'watermark', 'showwarnings',
    ];

    /** @var string Table with the reviews made by the AI service. */
    public const TABLE_REVIEWS = 'quizaccess_pluginiaguard_rev';

    /** @var int Review with AI: never. */
    public const AI_OFF = 0;

    /** @var int Review with AI: only the sessions that a teacher chooses. */
    public const AI_MANUAL = 1;

    /** @var int Review with AI: once a day, the sessions that have alerts. */
    public const AI_DAILY_ALERTS = 2;

    /** @var int Review with AI: once a day, every session. */
    public const AI_DAILY_ALL = 3;

    /** @var string[] AI services that the site can use. The last one is any other service, at the address that the site gives. */
    public const AI_PROVIDERS = ['anthropic', 'openai', 'gemini', 'deepseek', 'custom'];

    /** @var string[] Model of each service used when the site does not name one. All of them accept pictures. */
    public const AI_MODELS = [
        'anthropic' => 'claude-opus-5-5',
        'openai' => 'gpt-6.3-astra',
        'gemini' => 'gemini-4-carbon',
        'deepseek' => 'deepseek-flash',
    ];

    /** @var string[] Address of the services that follow the chat completions format of OpenAI. */
    public const AI_ENDPOINTS = [
        'openai' => 'https://api.openai.com/v1',
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'deepseek' => 'https://api.deepseek.com',
    ];

    /** @var int Seconds between two signs of life sent by the browser. */
    public const HEARTBEAT = 15;

    /** @var int Largest picture accepted, in bytes. */
    public const MAX_IMAGE_BYTES = 409600;

    /** @var int Largest width or height accepted for a picture, in pixels. */
    public const MAX_IMAGE_SIDE = 1920;

    /** @var int[][] Whole number settings of the site: name => [factory value, smallest, largest]. */
    public const NUMBERS = [
        'heartbeatgrace' => [90, 45, 600],
        'camerainterval' => [30, 10, 600],
        'screeninterval' => [30, 10, 600],
        'maxshots' => [150, 10, 1000],
        'retentiondays' => [90, 0, 3650],
        'pictureretentiondays' => [7, 0, 3650],
        'matchthreshold' => [50, 20, 90],
        'aiimages' => [6, 0, 20],
        'aimaxperrun' => [200, 1, 5000],
    ];

    /**
     * A whole number setting of the plugin, kept inside its limits.
     *
     * @param string $name Setting name, one of the keys of {@see self::NUMBERS}
     * @return int
     */
    public static function bounded(string $name): int {
        [$default, $min, $max] = self::NUMBERS[$name];
        $value = get_config(self::COMPONENT, $name);
        if ($value === false || $value === '' || !is_numeric($value)) {
            return $default;
        }
        return max($min, min($max, (int) $value));
    }

    /**
     * Seconds without a sign of life after which the attempt pages stop being served.
     *
     * @return int
     */
    public static function heartbeat_grace(): int {
        return self::bounded('heartbeatgrace');
    }

    /**
     * Seconds between two camera pictures.
     *
     * @return int
     */
    public static function camera_interval(): int {
        return self::bounded('camerainterval');
    }

    /**
     * Seconds between two screen pictures.
     *
     * @return int
     */
    public static function screen_interval(): int {
        return self::bounded('screeninterval');
    }

    /**
     * Largest number of pictures of each kind that one session can store.
     *
     * @return int
     */
    public static function max_shots(): int {
        return self::bounded('maxshots');
    }

    /**
     * Days that the evidence of a finished session is kept; 0 keeps it until someone deletes it.
     *
     * @return int
     */
    public static function retention_days(): int {
        return self::bounded('retentiondays');
    }

    /**
     * Days after which the pictures of a session are deleted, while the rest of its evidence stays. Zero: with the session.
     *
     * @return int
     */
    public static function picture_retention_days(): int {
        return self::bounded('pictureretentiondays');
    }

    /**
     * Whether the site allows comparing faces.
     *
     * @return bool
     */
    public static function facematch_allowed(): bool {
        return !empty(get_config(self::COMPONENT, 'allowfacematch'));
    }

    /**
     * Similarity, from 0 to 100, under which two faces are taken as different people.
     *
     * @return int
     */
    public static function match_threshold(): int {
        return self::bounded('matchthreshold');
    }

    /**
     * Whether the site has switched on the review with AI and given what the service needs.
     *
     * @return bool
     */
    public static function ai_ready(): bool {
        if (empty(get_config(self::COMPONENT, 'aienabled'))) {
            return false;
        }
        if (self::ai_provider() !== 'custom') {
            return self::ai_key() !== '';
        }
        // A service of the institution itself may need no key, but it needs an address and a model.
        return self::ai_endpoint() !== '' && self::ai_model() !== '';
    }

    /**
     * The AI service chosen by the site.
     *
     * @return string One of {@see self::AI_PROVIDERS}
     */
    public static function ai_provider(): string {
        $provider = (string) get_config(self::COMPONENT, 'aiprovider');
        return in_array($provider, self::AI_PROVIDERS, true) ? $provider : 'anthropic';
    }

    /**
     * Key of the AI service.
     *
     * @return string
     */
    public static function ai_key(): string {
        return trim((string) get_config(self::COMPONENT, 'aiapikey'));
    }

    /**
     * Model of the AI service: the one that the site names or, without one, the one chosen here for the service.
     *
     * @return string Empty when the site names none and the service is not one of the known ones
     */
    public static function ai_model(): string {
        $model = trim((string) get_config(self::COMPONENT, 'aimodel'));
        return $model === '' ? (self::AI_MODELS[self::ai_provider()] ?? '') : \core_text::substr($model, 0, 100);
    }

    /**
     * Address of the service, for those that follow the OpenAI format. Without the final slash.
     *
     * The known services have a fixed address; the one that the site writes is used only for "another service".
     *
     * @return string Empty when the site chose another service and gave no address
     */
    public static function ai_endpoint(): string {
        $provider = self::ai_provider();
        if (isset(self::AI_ENDPOINTS[$provider])) {
            return self::AI_ENDPOINTS[$provider];
        }
        return $provider === 'custom' ? rtrim(trim((string) get_config(self::COMPONENT, 'aiendpoint')), '/') : '';
    }

    /**
     * Largest number of pictures sent to the AI service with one session. Zero: only the list of events.
     *
     * @return int
     */
    public static function ai_images(): int {
        return self::bounded('aiimages');
    }

    /**
     * Largest number of sessions reviewed in one run of the task.
     *
     * @return int
     */
    public static function ai_max_per_run(): int {
        return self::bounded('aimaxperrun');
    }

    /**
     * Seconds between two stored pictures of the second camera, stretched in long exams so that they last to the end.
     *
     * @param int $timelimit Time limit of the quiz in seconds, or 0 when it has none
     * @return int
     */
    public static function sidecam_interval(int $timelimit): int {
        $base = self::camera_interval();
        if ($timelimit <= 0) {
            return $base;
        }
        return max($base, (int) ceil($timelimit / max(10, self::max_shots() - 20)));
    }

    /**
     * The options of a quiz, from the row of its table, with the dependencies between them applied.
     *
     * @param \stdClass|null $record Row of the settings table, or null when the quiz has none
     * @return array Option name => bool, plus enabled (bool) and maxviolations (int)
     */
    public static function options_from_record(?\stdClass $record): array {
        $options = ['enabled' => !empty($record->enabled)];
        foreach (self::OPTIONS as $name) {
            $options[$name] = $options['enabled'] && !empty($record->{$name});
        }
        $options['facecheck'] = $options['facecheck'] && $options['camera'];
        $options['facematch'] = $options['facematch'] && $options['camera'] && self::facematch_allowed();
        $options['gaze'] = $options['gaze'] && $options['camera'];
        $options['objects'] = $options['objects'] && $options['camera'];
        $options['maxviolations'] = $options['enabled'] ? max(0, (int) ($record->maxviolations ?? 0)) : 0;
        $mode = $options['enabled'] ? (int) ($record->aireview ?? 0) : 0;
        $options['aireview'] = self::ai_ready() ? max(self::AI_OFF, min(self::AI_DAILY_ALL, $mode)) : self::AI_OFF;
        return $options;
    }

    /**
     * The options of a quiz, from the quiz object that the access manager loads (prefixed properties).
     *
     * @param \stdClass $quiz Quiz with the pluginiaguard_* properties
     * @return array See {@see self::options_from_record()}
     */
    public static function quiz_options(\stdClass $quiz): array {
        $record = new \stdClass();
        $record->enabled = $quiz->pluginiaguard_enabled ?? 0;
        $record->maxviolations = $quiz->pluginiaguard_maxviolations ?? 0;
        $record->aireview = $quiz->pluginiaguard_aireview ?? 0;
        foreach (self::OPTIONS as $name) {
            $record->{$name} = $quiz->{'pluginiaguard_' . $name} ?? 0;
        }
        return self::options_from_record($record);
    }

    /**
     * The options of a quiz, read from the database.
     *
     * @param int $quizid Quiz id
     * @return array See {@see self::options_from_record()}
     */
    public static function options_for_quiz(int $quizid): array {
        global $DB;
        $record = $DB->get_record(self::TABLE_SETTINGS, ['quizid' => $quizid]);
        return self::options_from_record($record ?: null);
    }
}
