<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for POST /api/admin/categories.
 */
readonly class CreateCategoryRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $name = '',

        #[Assert\Length(max: 2000)]
        public ?string $description = null,

        /**
         * Optional explicit slug; derived from the name when omitted.
         */
        #[Assert\Length(max: 120)]
        public ?string $slug = null,

        /**
         * Optional parent category id (makes this a subcategory).
         */
        #[Assert\Positive]
        public ?int $parentId = null,
    ) {
    }
}
