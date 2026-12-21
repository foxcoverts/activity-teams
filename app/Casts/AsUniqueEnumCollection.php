<?php

namespace App\Casts;

use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

class AsUniqueEnumCollection implements Castable
{
    /**
     * @param  array{class-string}  $arguments
     * @return CastsAttributes<Collection<int, UnitEnum>, iterable<UnitEnum|int|string>|null>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        return new class($arguments) implements CastsAttributes
        {
            /**
             * @param  array{class-string}  $arguments
             */
            public function __construct(protected array $arguments) {}

            /**
             * @return Collection<int, UnitEnum>
             */
            public function get(Model $model, string $key, mixed $value, array $attributes): Collection
            {
                if (! isset($attributes[$key]) || $attributes[$key] === '') {
                    return collect();
                }

                $enumClass = $this->arguments[0];

                return collect(explode(',', $attributes[$key]))->map(fn ($value): mixed => is_subclass_of($enumClass, BackedEnum::class)
                    ? $enumClass::from($value)
                    : constant($enumClass.'::'.$value))->sort()->unique();
            }

            /**
             * @return array<string, string>
             */
            public function set(Model $model, string $key, mixed $value, array $attributes): array
            {
                if ($value === null || empty($value)) {
                    return [$key => ''];
                }

                $storable = [];
                foreach ($value as $enum) {
                    $storable[] = $enum instanceof BackedEnum ? $enum->value : $enum;
                }

                return [$key => implode(',', array_unique($storable))];
            }
        };
    }

    public static function of(string $class): string
    {
        return static::class.':'.$class;
    }
}
