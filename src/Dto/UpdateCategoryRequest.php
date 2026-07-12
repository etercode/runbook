<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for PATCH /api/admin/categories/{id}. Full replace of the
 * editable fields: name, description (null clears), and parent (null = top-level).
 */
readonly class UpdateCategoryRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $name = '',

        #[Assert\Length(max: 2000)]
        public ?string $description = null,

        #[Assert\Positive]
        public ?int $parentId = null,
    ) {
    }
}
