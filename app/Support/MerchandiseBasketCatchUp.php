<?php

namespace App\Support;

use App\Enums\TeamFeature;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseBasketStaleNotification;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MerchandiseBasketCatchUp
{
    public function record(): void
    {
        foreach ($this->dueBaskets() as $row) {
            $user = $row['user'];
            $team = $row['team'];
            $meta = MerchandiseBasketMeta::forTeamUser($team, $user);

            if (! $user->isCurrentMemberOf($team) || ! $team->featureEnabled(TeamFeature::Shop)) {
                continue;
            }

            $user->notify(new MerchandiseBasketStaleNotification($meta->fresh()));
            $meta->markNudged();
        }
    }

    /**
     * @return Collection<int, string>
     */
    public function candidateUserIds(): Collection
    {
        return $this->dueBasketQuery()
            ->pluck('user_id')
            ->unique()
            ->filter()
            ->values();
    }

    /**
     * @return list<array{team: Team, user: User, last_updated_at: string}>
     */
    private function dueBaskets(): array
    {
        $rows = $this->dueBasketQuery()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $teams = Team::query()->whereKey($rows->pluck('team_id')->unique()->all())->get()->keyBy('id');
        $users = User::query()->whereKey($rows->pluck('user_id')->unique()->all())->get()->keyBy('id');

        $due = [];

        foreach ($rows as $row) {
            $team = $teams->get($row->team_id);
            $user = $users->get($row->user_id);

            if (! $team instanceof Team || ! $user instanceof User) {
                continue;
            }

            $due[] = [
                'team' => $team,
                'user' => $user,
                'last_updated_at' => (string) $row->getAttribute('last_updated_at'),
            ];
        }

        return $due;
    }

    /**
     * @return EloquentBuilder<MerchandiseBasketLine>
     */
    private function dueBasketQuery(): EloquentBuilder
    {
        $threshold = now()->subHours(12);

        return MerchandiseBasketLine::query()
            ->select([
                'merchandise_basket_lines.team_id',
                'merchandise_basket_lines.user_id',
                DB::raw('MAX(merchandise_basket_lines.updated_at) as last_updated_at'),
            ])
            ->whereHas(
                'team',
                fn (Builder $query) => $query->whereFeatureIsEnabled(TeamFeature::Shop),
            )
            ->leftJoin('merchandise_basket_metas as meta', function ($join): void {
                $join->on('meta.team_id', '=', 'merchandise_basket_lines.team_id')
                    ->on('meta.user_id', '=', 'merchandise_basket_lines.user_id');
            })
            ->groupBy('merchandise_basket_lines.team_id', 'merchandise_basket_lines.user_id')
            ->havingRaw('MAX(merchandise_basket_lines.updated_at) <= ?', [$threshold])
            ->havingRaw(
                '(MAX(meta.basket_nudged_at) IS NULL OR MAX(merchandise_basket_lines.updated_at) > MAX(meta.basket_nudged_at))'
            );
    }
}
