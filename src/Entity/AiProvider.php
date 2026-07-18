<?php

namespace App\Entity;

use App\Entity\Traits\TimestampableTrait;
use App\Repository\AiProviderRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Configured AI provider (Gemini / DeepSeek). API keys are stored encrypted.
 */
#[ORM\Entity(repositoryClass: AiProviderRepository::class)]
#[ORM\Table(name: 'ai_providers')]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_ai_provider_name', columns: ['name'])]
class AiProvider
{
    use TimestampableTrait;

    public const GEMINI = 'gemini';
    public const DEEPSEEK = 'deepseek';
    public const NAMES = [self::GEMINI, self::DEEPSEEK];

    public const CATALOG = [
        self::GEMINI => [
            'label' => 'Google Gemini',
            'models' => ['gemini-3.5-flash', 'gemini-3.1-flash-lite', 'gemini-2.5-flash', 'gemini-2.5-pro'],
            'defaultModel' => 'gemini-3.5-flash',
        ],
        self::DEEPSEEK => [
            'label' => 'DeepSeek',
            'models' => ['deepseek-v4-flash', 'deepseek-v4-pro', 'deepseek-chat', 'deepseek-reasoner'],
            'defaultModel' => 'deepseek-v4-flash',
        ],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $name = '';

    #[ORM\Column(length: 80)]
    private string $model = '';

    /** Base64(nonce + ciphertext) from SecretBox; null when unset. */
    #[ORM\Column(name: 'api_key_enc', type: Types::TEXT, nullable: true)]
    private ?string $apiKeyEnc = null;

    #[ORM\Column]
    private bool $active = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getApiKeyEnc(): ?string
    {
        return $this->apiKeyEnc;
    }

    public function setApiKeyEnc(?string $apiKeyEnc): static
    {
        $this->apiKeyEnc = $apiKeyEnc;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function hasApiKey(): bool
    {
        return null !== $this->apiKeyEnc && '' !== $this->apiKeyEnc;
    }
}
