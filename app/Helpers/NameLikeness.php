<?php

declare(strict_types=1);

namespace App\Helpers;

class NameLikeness
{
    /** How alike two folded given names have to be, as a percentage. */
    public const int THRESHOLD = 60;

    /** The given names a person is compared on, folded: the first and middle names, else what they are called. */
    public static function givenNames(
        ?string $firstName,
        ?string $middleName,
        ?string $nickname,
        ?string $maidenName,
        string $locale,
    ): string {
        $parts = collect([$firstName, $middleName])->filter()->implode(' ');

        if ($parts === '') {
            $parts = (string) ($nickname ?? $maidenName ?? '');
        }

        return $parts === '' ? '' : LocaleCollation::foldForSearch($parts, $locale);
    }

    /** `similar_text` rather than a Levenshtein distance, which is capped at 255 bytes. */
    public static function score(string $one, string $two): int
    {
        if ($one === $two) {
            return 100;
        }

        if ($one === '' || $two === '') {
            return 0;
        }

        if (str_starts_with($one, $two) || str_starts_with($two, $one)) {
            return 100;
        }

        similar_text($one, $two, $percent);

        return (int) round($percent);
    }

    public static function isLikely(string $one, string $two): bool
    {
        return self::score($one, $two) >= self::THRESHOLD;
    }
}
