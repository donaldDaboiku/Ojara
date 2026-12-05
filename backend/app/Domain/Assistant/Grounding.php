<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

class Grounding
{
    /**
     * @param  array<string, mixed>  $source
     */
    public static function holds(string $text, array $source): bool
    {
        $encoded = json_encode($source);
        if (! is_string($encoded)) {
            return false;
        }
        if (preg_match_all('/\d+(?:\.\d+)?/', $text, $matches) < 1) {
            return true;
        }
        foreach ($matches[0] as $number) {
            if (! str_contains($encoded, $number)) {
                return false;
            }
        }

        return true;
    }
}
