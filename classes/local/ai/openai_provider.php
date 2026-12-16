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
 * Review with a service that follows the chat completions format of OpenAI: OpenAI itself, Google Gemini and
 * DeepSeek (both offer that format), other companies that do and servers that the institution runs with its own
 * models. The address of each one comes from {@see config::ai_endpoint()}.
 *
 * The request carries only what every such server accepts; the opinion is asked for as JSON in the instructions
 * and checked on arrival.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class openai_provider extends provider {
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
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . $picture['data']]];
        }
        $content[] = ['type' => 'text', 'text' => self::facts_text($evidence)];

        $headers = ['Content-Type: application/json'];
        if (config::ai_key() !== '') {
            $headers[] = 'Authorization: Bearer ' . config::ai_key();
        }
        return [
            'url' => config::ai_endpoint() . '/chat/completions',
            'headers' => $headers,
            'body' => [
                'model' => config::ai_model(),
                'messages' => [
                    ['role' => 'system', 'content' => self::instructions($language)],
                    ['role' => 'user', 'content' => $content],
                ],
            ],
        ];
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
            $detail = is_array($error) ? ($error['type'] ?? '') . ' ' . ($error['message'] ?? '') : (string) $error;
            throw $this->http_failure($status, $detail);
        }
        $choice = is_array($data['choices'][0] ?? null) ? $data['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $text = $message['content'] ?? '';
        if (is_array($text)) {
            // Some servers answer with a list of parts.
            $parts = '';
            foreach ($text as $part) {
                $parts .= is_array($part) ? (string) ($part['text'] ?? '') : '';
            }
            $text = $parts;
        }
        if (!empty($message['refusal']) || trim((string) $text) === '') {
            throw new failure(failure::ANSWER, ($choice['finish_reason'] ?? '') === 'length' ? 'max_tokens' : 'empty');
        }
        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        return [
            'text' => (string) $text,
            'model' => (string) ($data['model'] ?? config::ai_model()),
            'tokensin' => (int) ($usage['prompt_tokens'] ?? 0),
            'tokensout' => (int) ($usage['completion_tokens'] ?? 0),
        ];
    }
}
