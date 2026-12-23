<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One character as a person sees it, which has to be an emoji. It can be made
 * of several code points, such as a flag or a skin tone.
 */
class SingleEmoji implements ValidationRule
{
    private const int MAX_CODE_POINTS = 20;

    private const string PATTERN = '/^(?=.*[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}\x{20E3}])\X$/Dsu';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) > self::MAX_CODE_POINTS || preg_match(self::PATTERN, $value) !== 1) {
            $fail('field.emoji_invalid')->translate();
        }
    }
}
