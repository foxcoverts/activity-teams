<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class BareReturnTag extends Model
{
    /**
     * @return Attribute
     */
    protected function count(): Attribute
    {
        return Attribute::make(get: fn (): int => 1);
    }
}

?>
-----
<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class BareReturnTag extends Model
{
    /**
     * @return \Illuminate\Database\Eloquent\Casts\Attribute<int, never>
     */
    protected function count(): Attribute
    {
        return Attribute::make(get: fn (): int => 1);
    }
}

?>
