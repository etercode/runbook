<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Client heartbeat for live presence.
 */
readonly class PresenceHeartbeatRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 500)]
        public string $path = '/',
    ) {
    }
}
