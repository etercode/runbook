<?php

namespace App\Entity;

use App\Entity\Traits\TimestampableTrait;
use App\Repository\AiSettingsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Singleton AI app settings (system prompts, etc.). Row id is always 1.
 */
#[ORM\Entity(repositoryClass: AiSettingsRepository::class)]
#[ORM\Table(name: 'ai_settings')]
#[ORM\HasLifecycleCallbacks]
class AiSettings
{
    use TimestampableTrait;

    public const SINGLETON_ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::SINGLETON_ID;

    /**
     * Custom Ask-help system prompt. Null means use the built-in default.
     */
    #[ORM\Column(name: 'ask_help_system_prompt', type: Types::TEXT, nullable: true)]
    private ?string $askHelpSystemPrompt = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function getAskHelpSystemPrompt(): ?string
    {
        return $this->askHelpSystemPrompt;
    }

    public function setAskHelpSystemPrompt(?string $askHelpSystemPrompt): static
    {
        if (null === $askHelpSystemPrompt) {
            $this->askHelpSystemPrompt = null;

            return $this;
        }

        $trimmed = trim($askHelpSystemPrompt);
        $this->askHelpSystemPrompt = '' === $trimmed ? null : $trimmed;

        return $this;
    }
}
