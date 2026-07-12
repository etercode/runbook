<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Admin comment list filters.
 */
readonly class CommentAdminQuery
{
    public function __construct(
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 20,

        #[Assert\Range(min: 0)]
        public int $offset = 0,

        #[Assert\Length(max: 200)]
        public ?string $q = null,
    ) {
    }
}
