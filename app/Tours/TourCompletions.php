<?php

namespace App\Tours;

use App\Models\User;
use App\Models\UserTourCompletion;
use Illuminate\Support\Collection;

final class TourCompletions
{
    public function hasFinished(User $user, string $tourKey): bool
    {
        return UserTourCompletion::query()
            ->where('user_id', $user->getKey())
            ->where('tour_key', $tourKey)
            ->exists();
    }

    /**
     * @return Collection<string, UserTourCompletion>
     */
    public function forUser(User $user): Collection
    {
        return UserTourCompletion::query()
            ->where('user_id', $user->getKey())
            ->get()
            ->keyBy('tour_key');
    }

    public function complete(User $user, string $tourKey): void
    {
        UserTourCompletion::query()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
                'tour_key' => $tourKey,
            ],
            [
                'completed_at' => now(),
                'skipped_at' => null,
            ],
        );
    }

    public function skip(User $user, string $tourKey): void
    {
        UserTourCompletion::query()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
                'tour_key' => $tourKey,
            ],
            [
                'completed_at' => null,
                'skipped_at' => now(),
            ],
        );
    }

    public function forget(User $user, string $tourKey): void
    {
        UserTourCompletion::query()
            ->where('user_id', $user->getKey())
            ->where('tour_key', $tourKey)
            ->delete();
    }
}
