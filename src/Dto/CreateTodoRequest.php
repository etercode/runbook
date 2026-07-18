<?php

namespace App\Dto;

use App\Entity\Todo;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for POST /api/todos.
 */
readonly class CreateTodoRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $name = '',

        #[Assert\Length(max: 5000)]
        public ?string $description = null,

        #[Assert\Choice(choices: Todo::STATUSES)]
        public ?string $status = null,
    ) {
    }
}
