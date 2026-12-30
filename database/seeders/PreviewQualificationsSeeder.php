<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Qualification;
use App\Models\User;
use Illuminate\Database\Seeder;

class PreviewQualificationsSeeder extends Seeder
{
    public function run(): void
    {
        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();
        $bobClimbs = User::query()->where('email', 'bob.climbs@example.com')->firstOrFail();
        $daveWardens = User::query()->where('email', 'dave.wardens@example.com')->firstOrFail();
        $erinClimbs = User::query()->where('email', 'erin.climbs@example.com')->firstOrFail();

        $this->ensureQualification($climbingManager, 'mountain_training', [
            'award' => 'Rock Climbing Instructor',
        ]);
        $this->ensureQualification($climbingManager, 'mountain_training', [
            'award' => 'Climbing Wall Development Instructor',
        ]);
        $this->ensureQualification($climbingManager, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Natural Lead Climbing',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct and supervise top rope climbs, lead climbs and abseils on single pitch rock and artificial walls.',
        ], now()->addYears(3)->toDateString());
        $this->ensureQualification($climbingManager, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Natural Lead Climbing',
            'permit_type' => 'supervisory',
            'restrictions' => 'Instruct and supervise top rope climbs, lead climbs and abseils on single pitch rock and artificial walls.',
        ], now()->addYears(3)->toDateString());
        $this->ensureQualification($bobClimbs, 'mountain_training', [
            'award' => 'Indoor Climbing Assistant',
        ]);
        $this->ensureQualification($bobClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct a single top-rope climb on artificial walls.',
        ], now()->addYear()->toDateString());
        $this->ensureQualification($daveWardens, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct two climbs or a single abseil on artificial walls.',
        ], now()->addYears(2)->toDateString());
        $this->ensureQualification($erinClimbs, 'mountain_training', [
            'award' => 'Climbing Wall Instructor',
        ]);
        $this->ensureQualification($erinClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct two climbs or a single abseil on artificial walls.',
        ], now()->addYears(2)->toDateString());
        $this->ensureQualification($erinClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'supervisory',
            'restrictions' => 'Supervise three climbs at Fox Coverts Campsite.',
        ], now()->addYears(2)->toDateString());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ensureQualification(User $user, string $kind, array $payload, mixed $expiresOn = null): void
    {
        $query = Qualification::query()
            ->whereBelongsTo($user)
            ->where('kind', $kind);

        foreach ($payload as $key => $value) {
            $query->where('payload->'.$key, $value);
        }

        if ($expiresOn !== null) {
            $query->whereFuture('expires_on');
        }

        if ($query->exists()) {
            return;
        }

        Qualification::record($user, $kind, $payload, $expiresOn);
    }
}
