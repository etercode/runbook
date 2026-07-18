<?php

namespace App\Ai;

/**
 * Shared JSON decoding for AI clients (tolerates ```json fences).
 */
abstract class JsonAiClient implements AiClientInterface
{
    /**
     * @return array<string, mixed>
     */
    protected function decodeJsonText(?string $text): array
    {
        if (!\is_string($text) || '' === trim($text)) {
            throw new \RuntimeException(ucfirst($this->providerName()).' returned an empty response.');
        }

        $decoded = json_decode($text, true);
        if (!\is_array($decoded)) {
            $stripped = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/', '', trim($text));
            $decoded = json_decode((string) $stripped, true);
        }
        if (!\is_array($decoded)) {
            throw new \RuntimeException(ucfirst($this->providerName()).' returned invalid JSON.');
        }

        return $decoded;
    }
}
