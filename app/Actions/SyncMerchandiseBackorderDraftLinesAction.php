<?php

namespace App\Actions;

use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplier;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SyncMerchandiseBackorderDraftLinesAction
{
    public function __construct(
        private readonly EnsureMerchandiseBackorderDraftAction $ensureDraft,
    ) {}

    /**
     * @param  list<string>|Collection<int, string>  $selectedLineIds
     */
    public function __invoke(
        MerchandiseBackorder $backorder,
        User $user,
        array|Collection $selectedLineIds,
    ): MerchandiseBackorder {
        $backorder->loadMissing(['team', 'supplier']);

        if (! $user->can('update', $backorder)) {
            throw ValidationException::withMessages([
                'backorder' => __('You cannot change this backorder.'),
            ]);
        }

        if (! $backorder->isDraft()) {
            throw ValidationException::withMessages([
                'backorder' => __('Sent backorders cannot be changed.'),
            ]);
        }

        $team = $backorder->team;
        $supplier = $backorder->supplier;
        $selectedIds = collect($selectedLineIds)->filter()->unique()->values();

        $candidates = MerchandiseOrderLine::query()
            ->boardCandidatesForSupplier($team, $supplier)
            ->with(['item', 'backorder'])
            ->get()
            ->keyBy(fn (MerchandiseOrderLine $line): string => $line->getKey());

        foreach ($selectedIds as $lineId) {
            if (! $candidates->has($lineId)) {
                throw ValidationException::withMessages([
                    'lines' => __('One or more selected lines cannot be added to this backorder.'),
                ]);
            }
        }

        return DB::transaction(function () use ($backorder, $candidates, $selectedIds): MerchandiseBackorder {
            foreach ($candidates as $line) {
                $shouldInclude = $selectedIds->contains($line->getKey());
                $isOnThisDraft = $line->merchandise_backorder_id === $backorder->getKey();

                if ($shouldInclude && ! $isOnThisDraft) {
                    if (filled($line->merchandise_backorder_id)) {
                        throw ValidationException::withMessages([
                            'lines' => __('A line is already on another backorder.'),
                        ]);
                    }

                    $line->update([
                        'merchandise_backorder_id' => $backorder->getKey(),
                    ]);

                    continue;
                }

                if (! $shouldInclude && $isOnThisDraft) {
                    $line->update([
                        'merchandise_backorder_id' => null,
                    ]);
                }
            }

            $backorder = $backorder->fresh(['lines', 'supplier', 'team']) ?? $backorder;

            if ($backorder->lines->isEmpty()) {
                $backorder->delete();
            }

            return $backorder;
        });
    }

    /**
     * Ensure a draft exists, then sync selection (creates draft only when including lines).
     *
     * @param  list<string>|Collection<int, string>  $selectedLineIds
     */
    public function syncForSupplier(
        Team $team,
        MerchandiseSupplier $supplier,
        User $user,
        array|Collection $selectedLineIds,
    ): ?MerchandiseBackorder {
        $selectedIds = collect($selectedLineIds)
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();

        $draft = MerchandiseBackorder::draftFor($team, $supplier);

        if ($selectedIds->isEmpty()) {
            if (! $draft instanceof MerchandiseBackorder) {
                return null;
            }

            ($this)($draft, $user, []);

            return MerchandiseBackorder::draftFor($team, $supplier);
        }

        $draft ??= ($this->ensureDraft)($team, $supplier, $user);

        return ($this)($draft, $user, $selectedIds->values()->all());
    }
}
