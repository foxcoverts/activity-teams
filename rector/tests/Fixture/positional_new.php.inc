<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class PositionalNew extends Model
{
    protected function count(): Attribute
    {
        return new Attribute(fn (): int => 1);
    }
}

?>
-----
<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class PositionalNew extends Model
{
    /**
     * @return \Illuminate\Database\Eloquent\Casts\Attribute<int, never>
     */
    protected function count(): Attribute
    {
        return new Attribute(fn (): int => 1);
    }
}

?>
