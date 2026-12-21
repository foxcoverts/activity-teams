<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class SetOnly extends Model
{
    /**
     * @throws InvalidArgumentException
     */
    protected function body(): Attribute
    {
        return Attribute::set(function (string $value): array {
            return ['body' => $value];
        });
    }
}

?>
-----
<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class SetOnly extends Model
{
    /**
     * @throws InvalidArgumentException
     * @return \Illuminate\Database\Eloquent\Casts\Attribute<never, string>
     */
    protected function body(): Attribute
    {
        return Attribute::set(function (string $value): array {
            return ['body' => $value];
        });
    }
}

?>
