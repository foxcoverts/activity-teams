<?php

declare(strict_types=1);

namespace Tests\Unit\Filament\Support\Forms;

use App\Filament\Support\Forms\GroupedEnumOptions;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GroupedEnumOptionsTest extends TestCase
{
    public function test_int_and_string_values_that_would_be_identical_in_the_select_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Duplicate grouped option value [0]');

        new GroupedEnumOptions(['First' => Numbered::class, 'Second' => Named::class]);
    }

    public function test_a_standalone_value_cannot_shadow_an_enum_option(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Duplicate grouped option value [0]');

        new GroupedEnumOptions(['First' => Numbered::class, 0 => 'None']);
    }

    public function test_unbacked_enum_groups_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('must be backed');

        new GroupedEnumOptions(['First' => Unbacked::class]);
    }
}

enum Numbered: int
{
    case Zero = 0;
}

enum Named: string
{
    case Zero = '0';
}

enum Unbacked
{
    case First;
}
