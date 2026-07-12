<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores uploaded images and videos under public/uploads (served statically
 * by nginx). Validates type and size; returns the stored filename.
 */
class ImageStorage
{
    private const IMAGE_MAX_BYTES = 5 * 1024 * 1024;
    private const VIDEO_MAX_BYTES = 50 * 1024 * 1024;

    /** Allowed image MIME type => file extension. */
    private const IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /** Allowed video MIME type => file extension. */
    private const VIDEOS = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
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

        $mime = (string) $file->getMimeType();
        if (isset(self::IMAGES[$mime])) {
            return $this->storeTyped($file, self::IMAGES[$mime], self::IMAGE_MAX_BYTES, 'Images must be 5 MB or smaller.');
        }
        if (isset(self::VIDEOS[$mime])) {
            return $this->storeTyped($file, self::VIDEOS[$mime], self::VIDEO_MAX_BYTES, 'Videos must be 50 MB or smaller.');
        }

        throw new ImageStorageException(
            'unsupported_type',
            'Only JPEG, PNG, WebP, GIF images or MP4, WebM, MOV videos are allowed.',
        );
    }

    /**
     * @throws ImageStorageException
     */
    private function storeTyped(UploadedFile $file, string $ext, int $maxBytes, string $tooLargeMessage): string
    {
        if ($file->getSize() > $maxBytes) {
            throw new ImageStorageException('file_too_large', $tooLargeMessage);
        }

        $name = bin2hex(random_bytes(16)).'.'.$ext;
        $dir = $this->projectDir.'/public/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ImageStorageException('storage_failed', 'Could not store the file.');
        }

        $file->move($dir, $name);

        return $name;
    }
}
