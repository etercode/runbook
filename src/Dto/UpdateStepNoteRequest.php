<?php

namespace App\Dto;

/**
 * Incoming payload for PATCH /api/admin/posts/{id}/steps/{childId}. Sets (or
 * clears, with null/empty) the guide-specific note on a step.
 */
readonly class UpdateStepNoteRequest
{
    public function __construct(
        public ?string $note = null,
    ) {
    }
}
