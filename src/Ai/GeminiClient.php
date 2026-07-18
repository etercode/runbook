<?php

namespace App\Ai;

/**
 * Google Gemini generateContent client (JSON MIME mode).
 */
final class GeminiClient extends JsonAiClient
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public function providerName(): string
    {
        return 'gemini';
    }

    public function generateJson(
        string $apiKey,
        string $model,
        string $systemInstruction,
        string $userContent,
        float $temperature = 0.4,
        int $maxOutputTokens = 8192,
        bool $disableThinking = true,
    ): array {
        $apiKey = trim($apiKey);
        if ('' === $apiKey) {
            throw new \RuntimeException('Gemini API key is not configured.');
        }

        $model = $this->normalizeModel($model);
        $generationConfig = [
            'responseMimeType' => 'application/json',
            'temperature' => $temperature,
            // Force the keys TodoHelpService expects (models often drop topics).
            'responseSchema' => [
                'type' => 'OBJECT',
                'properties' => [
                    'title' => ['type' => 'STRING'],
                    'summary' => ['type' => 'STRING'],
                    'body' => ['type' => 'STRING'],
                    'categoryIds' => [
                        'type' => 'ARRAY',
                        'items' => ['type' => 'INTEGER'],
                    ],
                    'newTopics' => [
                        'type' => 'ARRAY',
                        'items' => ['type' => 'STRING'],
                    ],
                ],
                'required' => ['title', 'summary', 'body', 'categoryIds', 'newTopics'],
            ],
        ];
        if ($maxOutputTokens > 0) {
            $generationConfig['maxOutputTokens'] = $maxOutputTokens;
        }
        if ($disableThinking) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $body = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userContent]]],
            ],
            'generationConfig' => $generationConfig,
        ];

        $raw = $this->post(
            self::BASE.'/models/'.rawurlencode($model).':generateContent',
            $apiKey,
            $body,
        );

        $rawText = $raw['candidates'][0]['content']['parts'][0]['text'] ?? null;

        return $this->decodeJsonText(\is_string($rawText) ? $rawText : null);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function post(string $url, string $key, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: '.$key,
            ],
            CURLOPT_POSTFIELDS => json_encode($body, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (false === $response) {
            throw new \RuntimeException('Gemini request failed: '.$error);
        }

        $decoded = json_decode((string) $response, true);
        if (!\is_array($decoded)) {
            throw new \RuntimeException('Gemini response could not be parsed.');
        }
        if ($status < 200 || $status >= 300) {
            $message = $decoded['error']['message'] ?? ('HTTP '.$status);
            throw new \RuntimeException('Gemini API error ('.$status.'): '.(string) $message);
        }

        return $decoded;
    }

    private function normalizeModel(string $model): string
    {
        $model = trim($model);

        return '' !== $model && preg_match('/^[a-z0-9.\-]+$/i', $model)
            ? $model
            : 'gemini-3.5-flash';
    }
}
