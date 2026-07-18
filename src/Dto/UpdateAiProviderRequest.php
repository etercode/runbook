<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * PATCH /api/admin/ai-providers/{name} — set model and/or API key.
 * Omit apiKey (or send null) to leave the stored key unchanged; send "" to clear.
 */
readonly class UpdateAiProviderRequest
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Length(max: 80)]
        public ?string $model = null,

        #[Assert\Length(max: 500)]
        public ?string $apiKey = null,

        public ?bool $active = null,
    ) {
    }
}
