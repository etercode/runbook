<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for PATCH /api/admin/posts/{id}. Treated as a full
 * replacement of the editable fields (the admin form sends them all): a null
 * summary/body clears the stored value.
 */
readonly class UpdatePostRequest
{
    /**
     * @param list<int> $categoryIds
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title = '',

        #[Assert\Length(max: 2000)]
        public ?string $summary = null,

        public ?string $body = null,

        public bool $published = true,

        /**
         * Whether the post shows in browse surfaces (feed/search/category).
         */
        public bool $listed = true,

        #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
        public array $categoryIds = [],
    ) {
    }
}
