<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query parameters for GET /api/posts. Validated automatically via
 * #[MapQueryString]. All fields optional; sensible defaults for pagination.
 */
readonly class PostQuery
{
    public function __construct(
        /**
         * Free-text search over title and summary.
         */
        #[Assert\Length(max: 100)]
        public ?string $q = null,

        /**
         * Restrict to a single category by its slug.
         */
        #[Assert\Length(max: 120)]
        public ?string $category = null,

        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 20,

        #[Assert\Range(min: 0)]
        public int $offset = 0,
    ) {
    }
}
