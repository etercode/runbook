<?php

namespace App\Dto;

/**
 * Incoming payload for PATCH /api/admin/users/{id}: grant or revoke admin.
 */
readonly class UpdateUserRequest
{
    public function __construct(
        public bool $admin = false,
    ) {
    }
}
