<?php

declare(strict_types=1);

namespace App\PHPStan\Tests\Data;

use function PHPStan\Testing\assertType;

function translations(bool $flag, string $dynamic): void
{
    assertType('string', __('Saved.'));
    assertType('string', __('Welcome, :name.', ['name' => 'Sam']));
    assertType('string', trans('Saved.'));
    assertType('string', __($flag ? 'Saved.' : 'Deleted.'));

    assertType('(array|string)', __('validation'));
    assertType('(array|string)', __('validation.required'));
    assertType('(array|string)', __('filament-actions::create.single.label'));
    assertType('(array|string)', __($flag ? 'Saved.' : 'auth'));
    assertType('(array|string)', __($dynamic));
    assertType('null', __());
}
