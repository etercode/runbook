<?php

namespace App\Service;

/**
 * A domain-level failure in {@see ContentManager} (e.g. a referenced post or
 * category does not exist). Carries a machine-readable code so callers — the
 * HTTP controllers and the MCP command — can map it to a clean error response.
 */
class ContentException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function categoryNotFound(int $id): self
    {
        return new self('category_not_found', sprintf('Category %d does not exist.', $id));
    }

    public static function slugTaken(string $slug): self
    {
        return new self('category_slug_taken', sprintf('A category with slug "%s" already exists.', $slug));
    }

    public static function selfStep(): self
    {
        return new self('self_step', 'A post cannot be a step of itself.');
    }

    public static function duplicateStep(): self
    {
        return new self('duplicate_step', 'That post is already a step of this guide.');
    }

    public static function stepCycle(): self
    {
        return new self('step_cycle', 'That would create a loop: the post already contains this guide as a step.');
    }

    public static function postNotFound(int $id): self
    {
        return new self('post_not_found', sprintf('Post %d does not exist.', $id));
    }

    public static function categoryCycle(): self
    {
        return new self('category_cycle', 'A category cannot be a descendant of itself.');
    }
}
