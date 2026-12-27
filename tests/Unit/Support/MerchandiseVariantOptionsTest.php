<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\MerchandiseItemOptionAxis;
use App\Models\MerchandiseItemOptionValue;
use App\Support\MerchandiseVariantOptions;
use Illuminate\Support\Collection;
use Tests\TestCase;

final class MerchandiseVariantOptionsTest extends TestCase
{
    public function test_combination_value_id_sets_are_empty_without_axes(): void
    {
        $this->assertSame([], MerchandiseVariantOptions::combinationValueIdSets(collect()));
    }

    public function test_combination_key_sorts_value_ids(): void
    {
        $this->assertSame('a|b|c', MerchandiseVariantOptions::combinationKey(['c', 'a', 'b']));
        $this->assertSame('a|b|c', MerchandiseVariantOptions::combinationKey(['a', 'b', 'c']));
    }

    public function test_combination_value_id_sets_are_a_cartesian_product_in_axis_order(): void
    {
        $sizeS = $this->value('size-s', 'S');
        $sizeM = $this->value('size-m', 'M');
        $colourRed = $this->value('colour-red', 'Red');
        $colourBlue = $this->value('colour-blue', 'Blue');

        $size = $this->axis('size', [$sizeS, $sizeM]);
        $colour = $this->axis('colour', [$colourRed, $colourBlue]);

        $this->assertSame([
            ['size-s', 'colour-red'],
            ['size-s', 'colour-blue'],
            ['size-m', 'colour-red'],
            ['size-m', 'colour-blue'],
        ], MerchandiseVariantOptions::combinationValueIdSets(collect([$size, $colour])));
    }

    /**
     * @param  list<MerchandiseItemOptionValue>  $values
     */
    private function axis(string $id, array $values): MerchandiseItemOptionAxis
    {
        $axis = new MerchandiseItemOptionAxis;
        $axis->forceFill(['id' => $id, 'label' => $id]);
        $axis->setRelation('values', new Collection($values));

        return $axis;
    }

    private function value(string $id, string $label): MerchandiseItemOptionValue
    {
        $value = new MerchandiseItemOptionValue;
        $value->forceFill([
            'id' => $id,
            'label' => $label,
            'sort' => 0,
        ]);

        return $value;
    }
}
