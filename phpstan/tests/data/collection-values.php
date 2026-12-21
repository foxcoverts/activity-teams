<?php

declare(strict_types=1);

namespace App\PHPStan\Tests\Data;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

use function PHPStan\Testing\assertType;

/**
 * @param  Collection<string, int>  $scores
 * @param  EloquentCollection<int, User>  $users
 * @param  LazyCollection<int, string>  $lines
 */
function collectionValues(Collection $scores, EloquentCollection $users, LazyCollection $lines): void
{
    assertType('list<int>', $scores->values()->all());
    assertType('list<App\Models\User>', $users->values()->all());
    assertType('list<string>', $lines->values()->all());
    assertType('list<string>', $users->map(fn (User $user): string => $user->name)->values()->all());

    assertType('array<string, int>', $scores->all());
    assertType('array<int, App\Models\User>', $users->all());
}
