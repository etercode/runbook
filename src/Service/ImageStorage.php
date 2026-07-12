<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores uploaded images under public/uploads (served statically by nginx).
 * Validates type and size; returns the stored filename. No image processing —
 * the file is saved as-is with a random name and a safe extension.
 */
class ImageStorage
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /** Allowed MIME type => file extension. */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @throws ImageStorageException on an invalid upload
     *
     * @return string the stored filename (e.g. "ab12….png")
     */
    public function store(UploadedFile $file): string
    {
        if (!$file->isValid()) {
            throw new ImageStorageException('upload_failed', 'The upload failed. It may be too large.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new ImageStorageException('file_too_large', 'Images must be 5 MB or smaller.');
        }

        $mime = (string) $file->getMimeType();
        if (!isset(self::ALLOWED[$mime])) {
            throw new ImageStorageException('unsupported_type', 'Only JPEG, PNG, WebP and GIF images are allowed.');
        }

        $name = bin2hex(random_bytes(16)).'.'.self::ALLOWED[$mime];
        $dir = $this->projectDir.'/public/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ImageStorageException('storage_failed', 'Could not store the image.');
        }

        $file->move($dir, $name);

        return $name;
    }
}
