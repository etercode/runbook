<?php

namespace App\Service;

/**
 * Turns a title into a URL-friendly slug, guaranteed unique among the existing
 * slugs supplied by the caller. No external dependency: ASCII-folds common
 * Latin accents, lowercases, and collapses everything else to hyphens.
 */
class SlugGenerator
{
    /**
     * @param callable(string):bool $exists returns true if a slug is already taken
     */
    public function generate(string $text, callable $exists): string
    {
        $base = $this->slugify($text);
        if ('' === $base) {
            $base = 'post';
        }

        $slug = $base;
        $suffix = 2;
        while ($exists($slug)) {
            $slug = $base.'-'.$suffix;
            ++$suffix;
        }

        return $slug;
    }

    public function slugify(string $text): string
    {
        // Fold a handful of common accented Latin characters to ASCII.
        $text = strtr($text, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ş' => 's', 'ğ' => 'g', 'ı' => 'i', 'ə' => 'e',
        ]);

        $text = mb_strtolower($text, 'UTF-8');
        // Anything that is not a-z or 0-9 becomes a hyphen boundary.
        $text = preg_replace('/[^a-z0-9]+/u', '-', $text) ?? '';

        return trim($text, '-');
    }
}
