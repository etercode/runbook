<?php

namespace App\Dto;

use App\Entity\Todo;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for PATCH /api/todos/{id}. Every field is optional so a
 * partial update can change name, description, and/or status alone.
 */
readonly class UpdateTodoRequest
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Length(max: 200)]
        public ?string $name = null,

        #[Assert\Length(max: 5000)]
        public ?string $description = null,

        #[Assert\Choice(choices: Todo::STATUSES)]
        public ?string $status = null,
    ) {
    }
}
