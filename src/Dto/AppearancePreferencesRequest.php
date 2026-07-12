<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Appearance (client-side theming) preferences. Every field is optional so a
 * PATCH can carry a partial object; a provided value must be one of the allowed
 * choices (Assert\Choice skips nulls, giving true partial-update semantics).
 * The allowed-value lists are the single source of truth for validation.
 */
readonly class AppearancePreferencesRequest
{
    public const THEMES = ['light', 'dark', 'system'];

    public function __construct(
        #[Assert\Choice(choices: self::THEMES)]
        public ?string $theme = null,
    ) {
    }
}
