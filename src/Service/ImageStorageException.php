<?php

namespace App\Service;

/**
 * An invalid image upload (wrong type, too large, or a storage failure).
 * Carries a machine-readable code for the HTTP response.
 */
class ImageStorageException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
