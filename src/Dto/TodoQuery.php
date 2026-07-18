<?php

namespace App\Dto;

use App\Entity\Todo;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query string for GET /api/todos. Optional status filter + pagination.
 */
readonly class TodoQuery
{
    public function __construct(
        #[Assert\Choice(choices: Todo::STATUSES)]
        public ?string $status = null,

        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 20,

        #[Assert\Range(min: 0)]
        public int $offset = 0,
    ) {
    }
}
