<?php

declare(strict_types=1);

namespace App\Tours;

final class TourTarget
{
    /**
     * @return array{data-tour: string}
     */
    public static function attributes(string $key): array
    {
        return ['data-tour' => $key];
    }
}
