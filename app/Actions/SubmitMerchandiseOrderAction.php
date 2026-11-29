<?php

namespace App\Actions;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseLineIssue;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseOrderAmountDueChangedNotification;
use App\Notifications\MerchandiseOrderSubmittedNotification;
use App\Support\MerchandiseLineAvailability;
use App\Support\MerchandiseOrderLineFingerprint;
use App\Support\MerchandiseReopenDiff;
use App\Support\ResolveMerchandiseBasketStaleInbox;
use App\Support\ResolveMerchandiseOrderDeclinedInbox;
use App\Support\ResolveMerchandiseOrderSubmittedInbox;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitMerchandiseOrderAction
{
    /**
     * @return array{order: MerchandiseOrder, outcome: string}
     */
    public function __invoke(Team $team, User $user): array
    {
        if (! $team->featureEnabled(TeamFeature::Shop) || ! $user->isCurrentMemberOf($team)) {
            throw ValidationException::withMessages([
                'basket' => __('You cannot submit an order for this team.'),
            ]);
        }

        $lines = MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->with(['item', 'variant'])
            ->oldest()
            ->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'basket' => __('Your basket is empty.'),
            ]);
        }

        foreach ($lines as $line) {
            if (MerchandiseLineAvailability::forBasketLine($line) instanceof MerchandiseLineIssue) {
                throw ValidationException::withMessages([
                    'basket' => __('One or more basket items need attention before you can submit. Fix or remove them and try again.'),
                ]);
            }

            $item = $line->item;
            $variant = $line->variant;

            if ($item === null
                || $variant === null
                || $item->availability !== MerchandiseAvailability::Available
                || $variant->availability !== MerchandiseAvailability::Available
                || $item->team_id !== $team->getKey()
            ) {
                throw ValidationException::withMessages([
                    'basket' => __('One or more basket items are no longer available. Remove them and try again.'),
                ]);
            }
        }

        $reopenId = MerchandiseBasketMeta::reopenOrderId($team, $user);

        $result = filled($reopenId)
            ? $this->submitReopened($team, $user, $lines, $reopenId)
            : [
                'order' => $this->createNewOrder($team, $user, $lines),
                'outcome' => 'created',
            ];

        resolve(ResolveMerchandiseBasketStaleInbox::class)($team, $user);

        return $result;
    }

    /**
     * @param  Collection<int, MerchandiseBasketLine>  $lines
     * @return array{order: MerchandiseOrder, outcome: string}
     */
    private function submitReopened(Team $team, User $user, $lines, string $reopenId): array
    {
        $order = MerchandiseOrder::query()
            ->whereKey($reopenId)
            ->where('team_id', $team->getKey())
            ->where('user_id', $user->getKey())
            ->with('lines')
            ->first();

        if (! $order instanceof MerchandiseOrder || $order->status !== MerchandiseOrderStatus::Amending) {
            MerchandiseBasketMeta::clearReopenOrder($team, $user);

            throw ValidationException::withMessages([
                'basket' => __('That reopened order is no longer available. Clear your basket or continue as a new order.'),
            ]);
        }

        $classification = MerchandiseReopenDiff::classify($order, $lines);
        $prior = $order->amendingFromStatus() ?? MerchandiseOrderStatus::Submitted;

        // Declined identical still resubmits: the member is confirming the order
        // after a manager query (e.g. sizes were correct). Restoring Declined
        // would leave nobody able to accept.
        if (
            $classification === MerchandiseReopenDiff::Identical
            && $prior !== MerchandiseOrderStatus::Declined
        ) {
            DB::transaction(function () use ($team, $user, $order, $prior): void {
                $order->update([
                    'status' => $prior,
                    'amending_from' => null,
                ]);

                MerchandiseBasketLine::query()->forTeamUser($team, $user)->delete();
                MerchandiseBasketMeta::clearReopenOrder($team, $user);
            });

            return [
                'order' => $order->refresh()->load(['lines', 'user', 'team']),
                'outcome' => 'unchanged',
            ];
        }

        if ($classification === MerchandiseReopenDiff::SafeOnly && $prior === MerchandiseOrderStatus::Accepted) {
            $amountDueChanged = false;

            $order = DB::transaction(function () use ($team, $user, $order, $lines, &$amountDueChanged): MerchandiseOrder {
                $this->applySafeBasketReductions($order, $lines);

                $order->update([
                    'status' => MerchandiseOrderStatus::Accepted,
                    'amending_from' => null,
                ]);

                $refresh = resolve(RefreshMerchandiseOrderAmountDueAction::class)($order->refresh());
                $amountDueChanged = $refresh['amount_due_changed'];

                MerchandiseBasketLine::query()->forTeamUser($team, $user)->delete();
                MerchandiseBasketMeta::clearReopenOrder($team, $user);

                return $refresh['order'];
            });

            if ($amountDueChanged && $order->treasurerInvoiceNeedsUpdate() && $order->isUnpaid()) {
                $this->notifyManagersOfAmountDueChange($order);
            }

            return [
                'order' => $order,
                'outcome' => 'safe_applied',
            ];
        }

        $order = DB::transaction(function () use ($team, $user, $order, $lines, $prior): MerchandiseOrder {
            $this->rewriteOrderLinesFromBasket($order, $lines);

            $attributes = [
                'status' => MerchandiseOrderStatus::Submitted,
                'amending_from' => null,
                'submitted_at' => now(),
                'cancelled_at' => null,
                'decline_reason' => null,
                'declined_at' => null,
                'acceptance_note' => null,
                'order_discount' => '0.00',
                'amount_due' => '0.00',
                'paid_at' => null,
            ];

            if (in_array($prior, [MerchandiseOrderStatus::Accepted, MerchandiseOrderStatus::Declined], true)) {
                $attributes['resubmitted_at'] = now();
                $attributes['prior_review_status'] = $prior->value;
                $attributes['accepted_at'] = null;
            }

            $order->update($attributes);

            MerchandiseBasketLine::query()->forTeamUser($team, $user)->delete();
            MerchandiseBasketMeta::clearReopenOrder($team, $user);

            return $order->refresh()->load(['lines', 'user', 'team']);
        });

        resolve(ResolveMerchandiseOrderSubmittedInbox::class)($order);

        if ($prior === MerchandiseOrderStatus::Declined) {
            resolve(ResolveMerchandiseOrderDeclinedInbox::class)($order);
        }

        $this->notifyManagers($order);

        return [
            'order' => $order,
            'outcome' => 'resubmitted',
        ];
    }

    /**
     * @param  Collection<int, MerchandiseBasketLine>  $lines
     */
    private function createNewOrder(Team $team, User $user, $lines): MerchandiseOrder
    {
        $order = DB::transaction(function () use ($team, $user, $lines): MerchandiseOrder {
            $order = MerchandiseOrder::query()->create([
                'team_id' => $team->getKey(),
                'user_id' => $user->getKey(),
                'status' => MerchandiseOrderStatus::Submitted,
                'submitted_at' => now(),
            ]);

            $this->rewriteOrderLinesFromBasket($order, $lines);

            MerchandiseBasketLine::query()
                ->forTeamUser($team, $user)
                ->delete();

            MerchandiseBasketMeta::clearReopenOrder($team, $user);

            return $order->load(['lines', 'user', 'team']);
        });

        $this->notifyManagers($order);

        return $order;
    }

    /**
     * @param  Collection<int, MerchandiseBasketLine>  $lines
     */
    private function applySafeBasketReductions(MerchandiseOrder $order, $lines): void
    {
        $order->loadMissing('lines');

        /** @var array<string, int> $basketQty */
        $basketQty = [];

        foreach ($lines as $line) {
            $fingerprint = MerchandiseOrderLineFingerprint::forBasketLine($line);
            $basketQty[$fingerprint] = ($basketQty[$fingerprint] ?? 0) + (int) $line->quantity;
        }

        foreach ($order->lines as $line) {
            $fingerprint = MerchandiseOrderLineFingerprint::forOrderLine($line);
            $qty = $basketQty[$fingerprint] ?? 0;

            if ($qty < 1) {
                $line->delete();

                continue;
            }

            if ($qty !== (int) $line->quantity) {
                $line->update(['quantity' => $qty]);
            }

            unset($basketQty[$fingerprint]);
        }
    }

    /**
     * @param  Collection<int, MerchandiseBasketLine>  $lines
     */
    private function rewriteOrderLinesFromBasket(MerchandiseOrder $order, $lines): void
    {
        $order->lines()->delete();

        foreach ($lines->values() as $index => $line) {
            $unitPrice = number_format($line->unitPrice(), 2, '.', '');

            MerchandiseOrderLine::query()->create([
                'merchandise_order_id' => $order->getKey(),
                'merchandise_item_id' => $line->merchandise_item_id,
                'merchandise_item_variant_id' => $line->merchandise_item_variant_id,
                'item_title' => $line->item_title ?? $line->item?->title ?? __('Unavailable item'),
                'variant_label' => $line->variant_label ?? $line->variant?->label ?? __('Unavailable option'),
                'unit_price' => $unitPrice,
                'vat_treatment' => $line->vatTreatment(),
                'accepted_unit_price' => $unitPrice,
                'quantity' => $line->quantity,
                'personalisation' => $line->personalisation,
                'sort' => $index,
            ]);
        }
    }

    private function notifyManagers(MerchandiseOrder $order): void
    {
        foreach ($this->notifiableManagers($order) as $manager) {
            $manager->notify(new MerchandiseOrderSubmittedNotification($order));
        }
    }

    private function notifyManagersOfAmountDueChange(MerchandiseOrder $order): void
    {
        foreach ($this->notifiableManagers($order) as $manager) {
            $manager->notify(new MerchandiseOrderAmountDueChangedNotification($order));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function notifiableManagers(MerchandiseOrder $order): Collection
    {
        $team = $order->team;

        if (! $team instanceof Team) {
            return collect();
        }

        $member = $order->user;

        return $team->managers()
            ->where('users.suspended', false)
            ->whereNotNull('users.password')
            ->whereNotNull('users.email_verified_at')
            ->get()
            ->reject(fn (User $manager): bool => $member instanceof User && $manager->is($member))
            ->values();
    }
}
