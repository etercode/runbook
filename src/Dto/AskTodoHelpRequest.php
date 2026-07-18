<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/admin/todos/{id}/ask-help
 */
readonly class AskTodoHelpRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 4000)]
        public string $prompt = '',
    ) {
    }
}
