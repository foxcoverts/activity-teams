<?php

namespace App\Actions;

use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseSupplier;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnsureMerchandiseBackorderDraftAction
{
    public function __invoke(
        Team $team,
        MerchandiseSupplier $supplier,
        User $user,
    ): MerchandiseBackorder {
        if ($supplier->team_id !== $team->getKey()) {
            throw ValidationException::withMessages([
                'supplier' => __('This supplier does not belong to the team.'),
            ]);
        }

        if (! $user->can('create', MerchandiseBackorder::class)) {
            throw ValidationException::withMessages([
                'backorder' => __('You cannot manage backorders for this team.'),
            ]);
        }

        $existing = MerchandiseBackorder::draftFor($team, $supplier);

        if ($existing instanceof MerchandiseBackorder) {
            return $existing;
        }

        return DB::transaction(function () use ($team, $supplier): MerchandiseBackorder {
            $locked = MerchandiseBackorder::draftFor($team, $supplier);

            if ($locked instanceof MerchandiseBackorder) {
                return $locked;
            }

            return MerchandiseBackorder::query()->create([
                'team_id' => $team->getKey(),
                'merchandise_supplier_id' => $supplier->getKey(),
                'open_draft_key' => MerchandiseBackorder::draftKeyFor($team, $supplier),
            ]);
        });
    }
}
