<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Notifications\MerchandiseOrderAcceptedNotification;
use App\Support\ResolveMerchandiseOrderSubmittedInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AcceptMerchandiseOrderAction
{
    public function __invoke(
        MerchandiseOrder $order,
        User $user,
        ?string $acceptanceNote = null,
        ?string $treasurerEmail = null,
    ): MerchandiseOrder {
        $order->loadMissing(['team', 'user', 'lines']);

        if (! $user->can('accept', $order)) {
            throw ValidationException::withMessages([
                'order' => __('You cannot accept this order.'),
            ]);
        }

        if (! $order->canBeReviewed()) {
            throw ValidationException::withMessages([
                'order' => __('This order can no longer be accepted.'),
            ]);
        }

        $subtotal = $order->itemsSubtotal();

        if ((float) $order->order_discount > $subtotal) {
            throw ValidationException::withMessages([
                'order_discount' => __('The order discount cannot be more than the items subtotal.'),
            ]);
        }

        $amountDue = $order->total();

        if ($amountDue > 0) {
            Validator::make(
                ['treasurer_email' => $treasurerEmail],
                ['treasurer_email' => ['required', 'email', 'max:255']],
            )->validate();
        }

        $order = DB::transaction(function () use ($order, $acceptanceNote, $amountDue): MerchandiseOrder {
            foreach ($order->lines as $line) {
                if ($line->accepted_unit_price === null) {
                    $line->update([
                        'accepted_unit_price' => $line->unit_price,
                    ]);
                }
            }

            $order->update([
                'status' => MerchandiseOrderStatus::Accepted,
                'accepted_at' => now(),
                'declined_at' => null,
                'decline_reason' => null,
                'acceptance_note' => filled($acceptanceNote) ? trim($acceptanceNote) : null,
                'amount_due' => number_format($amountDue, 2, '.', ''),
                'paid_at' => $amountDue > 0 ? null : now(),
            ]);

            return $order->refresh()->load(['lines', 'user', 'team']);
        });

        resolve(ResolveMerchandiseOrderSubmittedInbox::class)($order);

        if ($amountDue > 0) {
            resolve(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
                $order,
                $user,
                (string) $treasurerEmail,
            );
        } else {
            $member = $order->user;

            if ($member instanceof User && ! $member->is($user)) {
                $member->notify(new MerchandiseOrderAcceptedNotification($order));
            }
        }

        return $order;
    }
}
