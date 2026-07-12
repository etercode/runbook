<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for POST /api/admin/posts/{id}/steps. A step is a reference
 * to another post, so either:
 *  - pass `childPostId` to add an existing post as a step, or
 *  - pass `title` (+ optional summary/body/categoryIds) to create a new post
 *    and add it as a step in one call.
 */
readonly class AddStepRequest
{
    /**
     * @param list<int> $categoryIds
     */
    public function __construct(
        #[Assert\Positive]
        public ?int $childPostId = null,

        #[Assert\Length(max: 200)]
        public ?string $title = null,

        #[Assert\Length(max: 2000)]
        public ?string $summary = null,

        public ?string $body = null,

        #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
        public array $categoryIds = [],

        /**
         * Optional 1-based insert position; appended to the end when omitted.
         */
        #[Assert\Positive]
        public ?int $position = null,

        /**
         * Optional guide-specific note (Markdown) shown above this step.
         */
        public ?string $note = null,
    ) {
    }
}
