<?php

namespace App\Support;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseLineIssue;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseItemVariant;
use App\Models\MerchandiseOrderLine;

final class MerchandiseLineAvailability
{
    public static function forBasketLine(MerchandiseBasketLine $line): ?MerchandiseLineIssue
    {
        $line->loadMissing(['item', 'variant']);

        return self::classify(
            $line->item,
            $line->variant,
            $line->personalisationSnapshot(),
            (string) $line->team_id,
        );
    }

    public static function forOrderLine(MerchandiseOrderLine $line): ?MerchandiseLineIssue
    {
        $line->loadMissing(['item', 'variant', 'order']);

        return self::classify(
            $line->item,
            $line->variant,
            $line->personalisationSnapshot(),
            (string) $line->order?->team_id,
        );
    }

    /**
     * @param  list<array{key: string, label: string, value: string, surcharge?: ?string}>  $personalisation
     */
    public static function classify(
        ?MerchandiseItem $item,
        ?MerchandiseItemVariant $variant,
        array $personalisation,
        ?string $teamId,
    ): ?MerchandiseLineIssue {
        if (! $item instanceof MerchandiseItem
            || ! $variant instanceof MerchandiseItemVariant
            || ($teamId !== null && (string) $item->team_id !== $teamId)
            || $item->availability !== MerchandiseAvailability::Available
        ) {
            return MerchandiseLineIssue::Ghost;
        }

        if ($variant->merchandise_item_id !== $item->getKey()
            || $variant->availability !== MerchandiseAvailability::Available
        ) {
            return MerchandiseLineIssue::VariantUnavailable;
        }

        if (! self::personalisationIsValid($item, $personalisation)) {
            return MerchandiseLineIssue::PersonalisationInvalid;
        }

        return null;
    }

    /**
     * @param  list<array{key: string, label: string, value: string, surcharge?: ?string}>  $personalisation
     */
    public static function personalisationIsValid(MerchandiseItem $item, array $personalisation): bool
    {
        $fields = $item->personalisationFieldDefinitions();
        $answers = collect($personalisation)
            ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['value']])
            ->all();

        foreach ($fields as $field) {
            $value = trim((string) ($answers[$field['key']] ?? ''));

            if ($field['required'] && $value === '') {
                return false;
            }
        }

        $allowedKeys = collect($fields)->pluck('key')->all();

        foreach (array_keys($answers) as $key) {
            if (! in_array($key, $allowedKeys, true)) {
                return false;
            }
        }

        return true;
    }

    public static function displayTitle(MerchandiseBasketLine|MerchandiseOrderLine $line): string
    {
        if ($line instanceof MerchandiseBasketLine) {
            return $line->item_title
                ?? $line->item?->title
                ?? __('Unavailable item');
        }

        return $line->item_title !== ''
            ? $line->item_title
            : __('Unavailable item');
    }

    public static function displayVariantLabel(MerchandiseBasketLine|MerchandiseOrderLine $line): string
    {
        if ($line instanceof MerchandiseBasketLine) {
            return $line->variant_label
                ?? $line->variant?->label
                ?? __('Unavailable option');
        }

        return $line->variant_label !== ''
            ? $line->variant_label
            : __('Unavailable option');
    }
}
