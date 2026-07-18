<?php

namespace App\Ai;

/**
 * DeepSeek chat completions client (OpenAI-compatible JSON mode).
 */
final class DeepSeekClient extends JsonAiClient
{
    private const ENDPOINT = 'https://api.deepseek.com/chat/completions';

    public function providerName(): string
    {
        return 'deepseek';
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
            throw new \RuntimeException('DeepSeek API key is not configured.');
        }

        $model = $this->normalizeModel($model);
        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userContent],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => $temperature,
            'stream' => false,
        ];
        if ($maxOutputTokens > 0) {
            $body['max_tokens'] = $maxOutputTokens;
        }
        if ($disableThinking) {
            $body['thinking'] = ['type' => 'disabled'];
        }

        $raw = $this->post($apiKey, $body);
        $rawText = $raw['choices'][0]['message']['content'] ?? null;

        return $this->decodeJsonText(\is_string($rawText) ? $rawText : null);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function post(string $key, array $body): array
    {
        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer '.$key,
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
            throw new \RuntimeException('DeepSeek request failed: '.$error);
        }

        $decoded = json_decode((string) $response, true);
        if (!\is_array($decoded)) {
            throw new \RuntimeException('DeepSeek response could not be parsed.');
        }
        if ($status < 200 || $status >= 300) {
            $message = $decoded['error']['message'] ?? ('HTTP '.$status);
            throw new \RuntimeException('DeepSeek API error ('.$status.'): '.(string) $message);
        }

        return $decoded;
    }

    private function normalizeModel(string $model): string
    {
        $model = trim($model);

        return '' !== $model && preg_match('/^[a-z0-9.\-]+$/i', $model)
            ? $model
            : 'deepseek-v4-flash';
    }
}
