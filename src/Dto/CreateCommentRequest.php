<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for POST /api/posts/{id}/comments.
 */
readonly class CreateCommentRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(min: 1, max: 5000)]
        public string $body = '',

        #[Assert\Positive]
        public ?int $parentId = null,
    ) {
    }
}
