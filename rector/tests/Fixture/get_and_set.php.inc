<?php

namespace App\Rector\Tests\Fixture;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class GetAndSet extends Model
{
    protected function startsAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?DateTimeImmutable => $value === null ? null : new DateTimeImmutable($value),
            set: fn (?DateTimeImmutable $value): ?string => $value?->format('c'),
        );
    }
}

?>
-----
<?php

namespace App\Rector\Tests\Fixture;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class GetAndSet extends Model
{
    /**
     * @return \Illuminate\Database\Eloquent\Casts\Attribute<\DateTimeImmutable|null, \DateTimeImmutable|null>
     */
    protected function startsAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?DateTimeImmutable => $value === null ? null : new DateTimeImmutable($value),
            set: fn (?DateTimeImmutable $value): ?string => $value?->format('c'),
        );
    }
}

?>
