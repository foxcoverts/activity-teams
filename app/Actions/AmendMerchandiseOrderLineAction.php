<?php

namespace App\Actions;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseItemVariant;
use App\Models\MerchandiseOrderLine;
use App\Models\User;
use App\Support\MerchandisePersonalisation;
use App\Support\MerchandiseVat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AmendMerchandiseOrderLineAction
{
    /**
     * @param  array<string, mixed>|null  $personalisationAnswers
     * @return array{line: MerchandiseOrderLine, amount_due_changed: bool}
     */
    public function __invoke(
        MerchandiseOrderLine $line,
        User $user,
        int $quantity,
        ?string $variantId = null,
        ?array $personalisationAnswers = null,
        bool $memberSafeReduceOnly = false,
    ): array {
        $line->loadMissing(['order.team', 'item', 'variant']);
        $order = $line->order;

        if (! $user->can('amendLine', $order)) {
            throw ValidationException::withMessages([
                'line' => __('You cannot edit this order line.'),
            ]);
        }

        if (! $line->canBeAmended()) {
            throw ValidationException::withMessages([
                'line' => __('This line can no longer be changed.'),
            ]);
        }

        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => __('Quantity must be at least 1. Remove the line instead.'),
            ]);
        }

        $isManager = $user->manages($order->team);
        $isOwner = (string) $order->user_id === (string) $user->getKey();

        if ($memberSafeReduceOnly || ($isOwner && ! $isManager)) {
            if ($order->status !== MerchandiseOrderStatus::Approved || $order->isPaid()) {
                throw ValidationException::withMessages([
                    'line' => __('Reopen this order to make that change.'),
                ]);
            }

            if ($variantId !== null && (string) $variantId !== (string) $line->merchandise_item_variant_id) {
                throw ValidationException::withMessages([
                    'variant' => __('Reopen this order to change the option.'),
                ]);
            }

            if ($personalisationAnswers !== null) {
                throw ValidationException::withMessages([
                    'personalisation' => __('Reopen this order to change personalisation.'),
                ]);
            }

            if ($quantity > (int) $line->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => __('Reopen this order to increase the quantity.'),
                ]);
            }

            $line->update(['quantity' => $quantity]);

            $refresh = app(RefreshMerchandiseOrderAmountDueAction::class)($order->refresh());

            return [
                'line' => $line->refresh(),
                'amount_due_changed' => $refresh['amount_due_changed'],
            ];
        }

        // Manager (or unrestricted) edit while Submitted / Approved.
        if (! in_array($order->status, [
            MerchandiseOrderStatus::Submitted,
            MerchandiseOrderStatus::Approved,
        ], true)) {
            throw ValidationException::withMessages([
                'line' => __('This order cannot be edited right now.'),
            ]);
        }

        $item = $line->item;
        $variant = $line->variant;

        if ($variantId !== null) {
            $query = MerchandiseItemVariant::query()
                ->whereKey($variantId)
                ->where('merchandise_item_id', $line->merchandise_item_id);

            $variant = $query->first();

            if (! $variant instanceof MerchandiseItemVariant) {
                throw ValidationException::withMessages([
                    'variant' => __('Choose a valid option.'),
                ]);
            }

            $currentId = (string) $line->merchandise_item_variant_id;

            if ((string) $variant->getKey() !== $currentId
                && $variant->availability !== MerchandiseAvailability::Available
            ) {
                throw ValidationException::withMessages([
                    'variant' => __('Choose an available option.'),
                ]);
            }
        }

        $snapshot = $line->personalisationSnapshot();

        if ($personalisationAnswers !== null && $item !== null) {
            $snapshot = MerchandisePersonalisation::snapshotAnswers(
                $item->personalisationFieldDefinitions(),
                $personalisationAnswers,
            );
        }

        return DB::transaction(function () use ($line, $order, $item, $variant, $quantity, $snapshot, $variantId, $personalisationAnswers): array {
            $attributes = [
                'quantity' => $quantity,
            ];

            if ($variant instanceof MerchandiseItemVariant && $variantId !== null) {
                $attributes['merchandise_item_variant_id'] = $variant->getKey();
                $attributes['variant_label'] = $variant->label;

                if ($item !== null) {
                    $catalogue = round((float) $variant->price + MerchandisePersonalisation::surchargeTotal($snapshot), 2);
                    $unitPrice = MerchandiseVat::memberFacingAmount($catalogue, $line->vatTreatment());
                    $attributes['unit_price'] = number_format($unitPrice, 2, '.', '');

                    if ($order->status === MerchandiseOrderStatus::Submitted
                        || $line->approved_unit_price === null
                        || ! $line->hasUnitDiscount()
                    ) {
                        $attributes['approved_unit_price'] = $attributes['unit_price'];
                    }
                }
            }

            if ($personalisationAnswers !== null) {
                $attributes['personalisation'] = $snapshot === [] ? null : $snapshot;
            }

            if ($item !== null) {
                $attributes['item_title'] = $item->title;
            }

            $line->update($attributes);

            $amountDueChanged = false;

            if ($order->status === MerchandiseOrderStatus::Approved) {
                $refresh = app(RefreshMerchandiseOrderAmountDueAction::class)($order->refresh());
                $amountDueChanged = $refresh['amount_due_changed'];
            }

            return [
                'line' => $line->refresh(),
                'amount_due_changed' => $amountDueChanged,
            ];
        });
    }
}
