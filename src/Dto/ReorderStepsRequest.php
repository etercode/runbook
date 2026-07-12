<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Incoming payload for PATCH /api/admin/posts/{id}/steps/order. The child-post
 * ids in the desired order.
 */
readonly class ReorderStepsRequest
{
    /**
     * @param list<int> $postIds
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
        public array $postIds = [],
    ) {
    }
}
