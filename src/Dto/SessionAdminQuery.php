<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Admin session list filters.
 */
readonly class SessionAdminQuery
{
    public function __construct(
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 30,

        #[Assert\Range(min: 0)]
        public int $offset = 0,

        public bool $activeOnly = false,
    ) {
    }
}
