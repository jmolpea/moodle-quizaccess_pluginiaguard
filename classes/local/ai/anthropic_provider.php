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

namespace quizaccess_pluginiaguard\local\ai;

use quizaccess_pluginiaguard\local\config;

/**
 * Review with the Messages API of Anthropic (Claude).
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class anthropic_provider extends provider {
    /** @var string Address of the service. */
    public const URL = 'https://api.anthropic.com/v1/messages';

    /** @var string Version of the API that the requests follow. */
    public const VERSION = '2026-10-21';

    /** @var string Beta feature that lets the service answer with another model when the first one declines. */
    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** @var string[] Models that accept that feature. */
    public const FALLBACK_MODELS = [
        'claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5',
    ];

    /** @var int Most tokens of one answer, thinking included. */
    public const MAX_TOKENS = 16000;

    /** @var bool Whether the next request asks for the fallback model. */
    protected $fallback = true;

    /**
     * Builds the request.
     *
     * @param array $evidence With facts and pictures
     * @param string $language Name of the language of the opinion
     * @return array With url, headers and body
     */
    public function build(array $evidence, string $language): array {
        $content = [];
        foreach ($evidence['pictures'] as $picture) {
            $content[] = ['type' => 'text', 'text' => $picture['label']];
            $content[] = [
                'type' => 'image',
                'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => $picture['data']],
            ];
        }
        $content[] = ['type' => 'text', 'text' => self::facts_text($evidence)];

        $model = config::ai_model();
        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . config::ai_key(),
            'anthropic-version: ' . self::VERSION,
        ];
        $body = [
            'model' => $model,
            'max_tokens' => self::MAX_TOKENS,
            'system' => self::instructions($language),
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => self::schema()]],
        ];
        if ($this->fallback && in_array($model, self::FALLBACK_MODELS, true)) {
            $headers[] = 'anthropic-beta: ' . self::FALLBACK_BETA;
            $body['fallbacks'] = 'default';
        }
        return ['url' => self::URL, 'headers' => $headers, 'body' => $body];
    }

    /**
     * Asks for the opinion; if the service does not accept the fallback feature, asks again without it.
     *
     * @param array $evidence With facts and pictures
     * @param string $language Name of the language of the opinion
     * @return array See {@see provider::read()}
     * @throws failure
     */
    public function ask(array $evidence, string $language): array {
        [$status, $body] = $this->send($this->build($evidence, $language));
        if ($status === 400 && $this->fallback && stripos($body, 'fallback') !== false) {
            $this->fallback = false;
            [$status, $body] = $this->send($this->build($evidence, $language));
        }
        return $this->read($status, $body);
    }

    /**
     * Reads the answer.
     *
     * @param int $status HTTP status
     * @param string $body Body of the answer
     * @return array With text, model, tokensin and tokensout
     * @throws failure
     */
    public function read(int $status, string $body): array {
        $data = json_decode($body, true);
        if ($status !== 200 || !is_array($data)) {
            $error = is_array($data) ? ($data['error'] ?? []) : [];
            $detail = is_array($error) ? ($error['type'] ?? '') . ' ' . ($error['message'] ?? '') : '';
            throw $this->http_failure($status, $detail);
        }
        // The service can decline a request, or run out of room, with a normal status: look before reading.
        $reason = (string) ($data['stop_reason'] ?? '');
        if ($reason === 'refusal') {
            $category = is_array($data['stop_details'] ?? null) ? (string) ($data['stop_details']['category'] ?? '') : '';
            throw new failure(failure::ANSWER, 'refusal ' . $category);
        }
        if ($reason === 'max_tokens') {
            throw new failure(failure::ANSWER, 'max_tokens');
        }
        $text = '';
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
        if (trim($text) === '') {
            throw new failure(failure::ANSWER, 'empty');
        }
        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        return [
            'text' => $text,
            'model' => (string) ($data['model'] ?? config::ai_model()),
            'tokensin' => (int) ($usage['input_tokens'] ?? 0),
            'tokensout' => (int) ($usage['output_tokens'] ?? 0),
        ];
    }
}
