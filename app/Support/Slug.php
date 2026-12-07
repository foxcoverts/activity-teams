<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Slug
{
    public static function make(string $value, string $separator = '-'): string
    {
        return Str::slug($value, $separator, 'en', [
            '@' => 'at',
            '&' => 'and',
        ]);
    }
}
