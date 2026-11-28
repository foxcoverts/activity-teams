<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MerchandiseBasketMeta;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MerchandiseBasketMeta>
 */
class MerchandiseBasketMetaFactory extends Factory
{
    protected $model = MerchandiseBasketMeta::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory()->withShop(),
            'user_id' => User::factory(),
            'reopen_merchandise_order_id' => null,
        ];
    }
}
