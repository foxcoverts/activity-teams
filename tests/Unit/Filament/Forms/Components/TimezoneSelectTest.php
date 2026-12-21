<?php

declare(strict_types=1);

namespace Tests\Unit\Filament\Forms\Components;

use App\Filament\Forms\Components\TimezoneSelect;
use App\Support\Timezones;
use Tests\TestCase;

final class TimezoneSelectTest extends TestCase
{
    public function test_options_come_from_timezones_groups(): void
    {
        // Offset/DST label cases live in TimezonesTest; this only wires the field.
        $this->assertSame(
            Timezones::groups(),
            TimezoneSelect::make('timezone')->getOptions(),
        );
    }
}
