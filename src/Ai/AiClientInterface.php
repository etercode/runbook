<?php

namespace App\Ai;

/**
 * Pluggable AI provider that returns decoded JSON from a system + user prompt.
 */
interface AiClientInterface
{
    /**
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on transport / API / parse failure
     */
    public function generateJson(
        string $apiKey,
        string $model,
        string $systemInstruction,
        string $userContent,
        float $temperature = 0.4,
        int $maxOutputTokens = 8192,
        bool $disableThinking = true,
    ): array;

    public function providerName(): string;
}
