<?php

namespace App\Service;

use App\Ai\DeepSeekClient;
use App\Ai\GeminiClient;
use App\Entity\AiProvider;
use App\Repository\AiProviderRepository;

/**
 * Resolves the active AI provider from the DB and runs a JSON generation call.
 */
class AiGateway
{
    public function __construct(
        private readonly AiProviderRepository $providers,
        private readonly SecretBox $secrets,
        private readonly GeminiClient $gemini,
        private readonly DeepSeekClient $deepseek,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function generateJson(string $systemInstruction, string $userContent): array
    {
        $provider = $this->providers->findActive();
        if (null === $provider) {
            throw new \RuntimeException('No active AI provider. Configure one in Studio → AI providers.');
        }
        if (!$provider->hasApiKey()) {
            throw new \RuntimeException(sprintf('Active provider "%s" has no API key.', $provider->getName()));
        }

        $apiKey = $this->secrets->decrypt($provider->getApiKeyEnc());
        if (null === $apiKey || '' === $apiKey) {
            throw new \RuntimeException(sprintf('Active provider "%s" API key could not be decrypted.', $provider->getName()));
        }

        $client = match ($provider->getName()) {
            AiProvider::DEEPSEEK => $this->deepseek,
            AiProvider::GEMINI => $this->gemini,
            default => throw new \RuntimeException(sprintf('Unknown provider "%s".', $provider->getName())),
        };

        return $client->generateJson(
            $apiKey,
            $provider->getModel(),
            $systemInstruction,
            $userContent,
        );
    }

    public function activeProvider(): ?AiProvider
    {
        return $this->providers->findActive();
    }
}
