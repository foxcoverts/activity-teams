<?php

namespace App\Actions;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseLineIssue;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseItemVariant;
use App\Models\User;
use App\Support\MerchandiseLineAvailability;
use App\Support\MerchandisePersonalisation;
use Illuminate\Validation\ValidationException;

class AmendMerchandiseBasketLineAction
{
    /**
     * @param  array<string, mixed>  $personalisationAnswers
     */
    public function __invoke(
        MerchandiseBasketLine $line,
        User $user,
        int $quantity,
        ?string $variantId = null,
        ?array $personalisationAnswers = null,
    ): MerchandiseBasketLine {
        if ((string) $line->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'line' => __('You can only edit your own basket.'),
            ]);
        }

        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => __('Quantity must be at least 1.'),
            ]);
        }

        $line->loadMissing(['item', 'variant', 'team']);

        $issue = MerchandiseLineAvailability::forBasketLine($line);

        if ($issue === MerchandiseLineIssue::Ghost) {
            throw ValidationException::withMessages([
                'line' => __('This item is no longer available. Remove it from your basket.'),
            ]);
        }

        $item = $line->item;
        $variant = $line->variant;

        if ($variantId !== null) {
            $variant = MerchandiseItemVariant::query()
                ->whereKey($variantId)
                ->where('merchandise_item_id', $line->merchandise_item_id)
                ->first();

            if (! $variant instanceof MerchandiseItemVariant
                || $variant->availability !== MerchandiseAvailability::Available
            ) {
                throw ValidationException::withMessages([
                    'variant' => __('Choose an available option.'),
                ]);
            }
        }

        if ($item === null || $variant === null) {
            throw ValidationException::withMessages([
                'line' => __('This item is no longer available. Remove it from your basket.'),
            ]);
        }

        $snapshot = $line->personalisationSnapshot();

        if ($personalisationAnswers !== null) {
            $snapshot = MerchandisePersonalisation::snapshotAnswers(
                $item->personalisationFieldDefinitions(),
                $personalisationAnswers,
            );
        } elseif (! MerchandiseLineAvailability::personalisationIsValid($item, $snapshot)) {
            throw ValidationException::withMessages([
                'personalisation' => __('Personalisation needs updating.'),
            ]);
        }

        $line->update([
            'merchandise_item_variant_id' => $variant->getKey(),
            'item_title' => $item->title,
            'variant_label' => $variant->label,
            'quantity' => $quantity,
            'personalisation' => $snapshot === [] ? null : $snapshot,
        ]);

        return $line->refresh()->load(['item', 'variant']);
    }
}
