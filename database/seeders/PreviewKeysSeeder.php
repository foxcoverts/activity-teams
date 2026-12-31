<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Key;
use App\Models\Lock;
use App\Models\User;
use Illuminate\Database\Seeder;

class PreviewKeysSeeder extends Seeder
{
    public function run(): void
    {
        $campsiteClimbingLock = Lock::query()->where('name', 'Campsite Climbing')->firstOrFail();
        $campsiteWardenLock = Lock::query()->where('name', 'Campsite Warden')->firstOrFail();

        $climbingManagerKey = $this->seedKey("Adam's Climbing Key", [$campsiteClimbingLock]);
        $climbingSpareKey = $this->seedKey('Climbing Spare Key', [$campsiteClimbingLock]);
        $wardenManagerKey = $this->seedKey("Charlie's Warden Key", [$campsiteWardenLock]);
        $daveWardenKey = $this->seedKey("Dave's Warden Key", [$campsiteWardenLock]);

        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();
        $erinClimbs = User::query()->where('email', 'erin.climbs@example.com')->firstOrFail();
        $wardenManager = User::query()->where('email', 'charlie.wardens@example.com')->firstOrFail();
        $daveWardens = User::query()->where('email', 'dave.wardens@example.com')->firstOrFail();

        $climbingManagerKey->update(['holder_id' => $climbingManager->id]);
        $climbingSpareKey->update(['holder_id' => $erinClimbs->id]);
        $wardenManagerKey->update(['holder_id' => $wardenManager->id]);
        $daveWardenKey->update(['holder_id' => $daveWardens->id]);
    }

    /**
     * @param  Lock[]  $locks
     */
    private function seedKey(string $name, array $locks): Key
    {
        $key = Key::query()->updateOrCreate(['name' => $name]);
        $key->locks()->syncWithoutDetaching($locks);

        return $key;
    }
}
