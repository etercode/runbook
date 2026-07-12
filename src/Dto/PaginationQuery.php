<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Generic limit/offset pagination query parameters.
 */
readonly class PaginationQuery
{
    public function __construct(
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 20,

        #[Assert\Range(min: 0)]
        public int $offset = 0,
    ) {
    }
}
