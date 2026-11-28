<?php

namespace App\Filament\Support;

use App\Enums\MerchandiseAvailability;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseItemOptionAxis;
use App\Models\MerchandiseItemOptionValue;
use App\Models\MerchandiseItemVariant;
use App\Models\MerchandiseOrderLine;
use App\Support\MerchandisePersonalisation;
use App\Support\MerchandiseVariantOptions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

final class MerchandiseLineEditSchema
{
    /**
     * @return array<int, Hidden|Select|TextInput>
     */
    public static function components(
        MerchandiseItem $item,
        ?string $currentVariantId,
        bool $includePersonalisation = true,
        bool $quantityOnly = false,
        ?int $maxQuantity = null,
    ): array {
        $item->loadMissing(['optionAxes.values', 'variants.optionValues.axis']);

        $fields = [
            TextInput::make('quantity')
                ->label(__('Quantity'))
                ->numeric()
                ->required()
                ->minValue(1)
                ->maxValue($maxQuantity)
                ->rule($maxQuantity !== null ? "max:{$maxQuantity}" : null)
                ->helperText($maxQuantity !== null
                    ? __('You can reduce the quantity without reopening. Increase it by reopening the order.')
                    : null),
        ];

        if ($quantityOnly) {
            return $fields;
        }

        if ($item->hasOptionAxes()) {
            foreach ($item->optionAxes as $axis) {
                $axisId = (string) $axis->getKey();

                $fields[] = Select::make('option_value_ids.'.$axisId)
                    ->label($axis->name)
                    ->options(fn (Get $get): array => self::axisOptions(
                        $item,
                        $axis,
                        self::filledOptionValueIds(is_array($get('option_value_ids')) ? $get('option_value_ids') : []),
                        $currentVariantId,
                    ))
                    ->required()
                    ->live()
                    ->selectablePlaceholder(false)
                    ->afterStateUpdated(function (Set $set, Get $get) use ($item, $axis): void {
                        $clear = false;
                        $selected = is_array($get('option_value_ids')) ? $get('option_value_ids') : [];

                        foreach ($item->optionAxes as $candidate) {
                            $candidateId = (string) $candidate->getKey();

                            if ($clear) {
                                unset($selected[$candidateId]);
                                $set('option_value_ids.'.$candidateId, null);
                            }

                            if ($candidateId === (string) $axis->getKey()) {
                                $clear = true;
                            }
                        }

                        self::autoSelectSoleOptionValues($item, $set, $get, $selected);
                    });
            }
        } else {
            $fields[] = Select::make('merchandise_item_variant_id')
                ->label(__('Option'))
                ->options(fn (): array => self::variantOptions($item, $currentVariantId))
                ->required()
                ->selectablePlaceholder(false)
                ->searchable();
        }

        if ($includePersonalisation) {
            foreach ($item->personalisationFieldDefinitions() as $field) {
                $fields[] = TextInput::make('personalisation.'.$field['key'])
                    ->label(MerchandisePersonalisation::displayLabel($field, $item->vat_treatment))
                    ->required($field['required'])
                    ->maxLength(255);
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function resolvedVariantId(MerchandiseItem $item, array $data, ?string $fallbackVariantId = null): ?string
    {
        $item->loadMissing(['optionAxes.values', 'variants.optionValues']);

        if ($item->hasOptionAxes()) {
            $selected = self::filledOptionValueIds(
                is_array($data['option_value_ids'] ?? null) ? $data['option_value_ids'] : [],
            );

            $variant = MerchandiseVariantOptions::resolveVariant($item, $selected);

            return $variant instanceof MerchandiseItemVariant
                ? (string) $variant->getKey()
                : $fallbackVariantId;
        }

        $id = $data['merchandise_item_variant_id'] ?? $fallbackVariantId;

        return filled($id) ? (string) $id : null;
    }

    /**
     * @param  array<string, string>  $selectedValueIdsByAxisId
     * @return array<string, string>
     */
    public static function axisOptions(
        MerchandiseItem $item,
        MerchandiseItemOptionAxis $axis,
        array $selectedValueIdsByAxisId,
        ?string $currentVariantId,
    ): array {
        $available = MerchandiseVariantOptions::availableValuesForAxis(
            $item,
            $axis,
            $selectedValueIdsByAxisId,
            availableOnly: true,
        )->mapWithKeys(fn (MerchandiseItemOptionValue $value): array => [
            (string) $value->getKey() => $value->label,
        ])->all();

        $currentValueId = $selectedValueIdsByAxisId[(string) $axis->getKey()] ?? null;

        if (blank($currentValueId) && filled($currentVariantId)) {
            $currentVariant = $item->variants->firstWhere(
                fn (MerchandiseItemVariant $variant): bool => (string) $variant->getKey() === $currentVariantId,
            );

            $currentValueId = $currentVariant?->optionValues
                ->first(fn (MerchandiseItemOptionValue $value): bool => (string) $value->merchandise_item_option_axis_id === (string) $axis->getKey())
                ?->getKey();

            $currentValueId = filled($currentValueId) ? (string) $currentValueId : null;
        }

        if (filled($currentValueId) && ! array_key_exists($currentValueId, $available)) {
            $value = $axis->values->firstWhere(
                fn (MerchandiseItemOptionValue $candidate): bool => (string) $candidate->getKey() === $currentValueId,
            );

            if (! $value instanceof MerchandiseItemOptionValue && filled($currentVariantId)) {
                $currentVariant = $item->variants->firstWhere(
                    fn (MerchandiseItemVariant $variant): bool => (string) $variant->getKey() === $currentVariantId,
                );
                $value = $currentVariant?->optionValues->first(
                    fn (MerchandiseItemOptionValue $candidate): bool => (string) $candidate->getKey() === $currentValueId,
                );
            }

            if ($value instanceof MerchandiseItemOptionValue) {
                $variantForValue = $item->variants->first(function (MerchandiseItemVariant $variant) use ($value): bool {
                    return $variant->optionValues->contains(
                        fn (MerchandiseItemOptionValue $candidate): bool => (string) $candidate->getKey() === (string) $value->getKey(),
                    );
                });

                $availability = $variantForValue?->availability instanceof MerchandiseAvailability
                    ? $variantForValue->availability->getLabel()
                    : __('Unavailable');

                $available = [
                    (string) $value->getKey() => __(':label / :availability', [
                        'label' => $value->label,
                        'availability' => $availability,
                    ]),
                    ...$available,
                ];
            }
        }

        return $available;
    }

    /**
     * @return array<string, string>
     */
    public static function variantOptions(MerchandiseItem $item, ?string $currentVariantId): array
    {
        $item->loadMissing('variants');

        $options = $item->variants
            ->filter(fn (MerchandiseItemVariant $variant): bool => $variant->availability === MerchandiseAvailability::Available)
            ->mapWithKeys(fn (MerchandiseItemVariant $variant): array => [
                (string) $variant->getKey() => $variant->label,
            ])
            ->all();

        if (filled($currentVariantId) && ! array_key_exists($currentVariantId, $options)) {
            $current = $item->variants->firstWhere(
                fn (MerchandiseItemVariant $variant): bool => (string) $variant->getKey() === $currentVariantId,
            );

            if ($current instanceof MerchandiseItemVariant) {
                $availability = $current->availability instanceof MerchandiseAvailability
                    ? $current->availability->getLabel()
                    : __('Unavailable');

                $options = [
                    $currentVariantId => __(':label / :availability', [
                        'label' => $current->label,
                        'availability' => $availability,
                    ]),
                    ...$options,
                ];
            } elseif (filled($currentVariantId)) {
                $options = [
                    $currentVariantId => __('Unavailable option'),
                    ...$options,
                ];
            }
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fillFromBasketLine(MerchandiseBasketLine $line): array
    {
        $line->loadMissing(['item.optionAxes', 'variant.optionValues']);

        $answers = collect($line->personalisationSnapshot())
            ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['value']])
            ->all();

        return [
            'quantity' => $line->quantity,
            'merchandise_item_variant_id' => (string) $line->merchandise_item_variant_id,
            'option_value_ids' => self::optionValueIdsForVariant($line->item, $line->variant),
            'personalisation' => $answers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fillFromOrderLine(MerchandiseOrderLine $line): array
    {
        $line->loadMissing(['item.optionAxes', 'variant.optionValues']);

        $answers = collect($line->personalisationSnapshot())
            ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['value']])
            ->all();

        return [
            'quantity' => $line->quantity,
            'merchandise_item_variant_id' => (string) $line->merchandise_item_variant_id,
            'option_value_ids' => self::optionValueIdsForVariant($line->item, $line->variant),
            'personalisation' => $answers,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function optionValueIdsForVariant(?MerchandiseItem $item, ?MerchandiseItemVariant $variant): array
    {
        if ($item === null || $variant === null || ! $item->hasOptionAxes()) {
            return [];
        }

        $variant->loadMissing('optionValues');

        $ids = [];

        foreach ($item->optionAxes as $axis) {
            $value = $variant->optionValues->first(
                fn (MerchandiseItemOptionValue $candidate): bool => (string) $candidate->merchandise_item_option_axis_id === (string) $axis->getKey(),
            );

            if ($value instanceof MerchandiseItemOptionValue) {
                $ids[(string) $axis->getKey()] = (string) $value->getKey();
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function personalisationAnswers(array $data): array
    {
        $personalisation = $data['personalisation'] ?? [];

        return is_array($personalisation) ? $personalisation : [];
    }

    /**
     * @param  array<string, mixed>  $optionValueIds
     * @return array<string, string>
     */
    private static function filledOptionValueIds(array $optionValueIds): array
    {
        return collect($optionValueIds)
            ->filter(fn (mixed $valueId): bool => filled($valueId))
            ->mapWithKeys(fn (mixed $valueId, mixed $axisId): array => [
                (string) $axisId => (string) $valueId,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $selected
     */
    private static function autoSelectSoleOptionValues(MerchandiseItem $item, Set $set, Get $get, ?array $selected = null): void
    {
        $selected = self::filledOptionValueIds(
            $selected ?? (is_array($get('option_value_ids')) ? $get('option_value_ids') : []),
        );

        foreach ($item->optionAxes as $axis) {
            $axisId = (string) $axis->getKey();
            $available = MerchandiseVariantOptions::availableValuesForAxis(
                $item,
                $axis,
                $selected,
                availableOnly: true,
            );
            $current = $selected[$axisId] ?? null;

            if (filled($current) && $available->contains(
                fn (MerchandiseItemOptionValue $value): bool => (string) $value->getKey() === (string) $current,
            )) {
                continue;
            }

            if ($available->count() === 1) {
                $selected[$axisId] = (string) $available->first()->getKey();
                $set('option_value_ids.'.$axisId, $selected[$axisId]);
            }
        }
    }
}
