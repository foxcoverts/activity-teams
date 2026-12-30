<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PreviewUsersSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'johnny.admin@example.com'],
            [
                'name' => 'Johnny Admin',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'is_system_admin' => true,
                'privacy_notice_accepted_at' => now(),
            ]
        );
        User::query()->firstOrCreate(
            ['email' => 'adam.climbs@example.com'],
            [
                'name' => 'Adam Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        User::query()->firstOrCreate(
            ['email' => 'bob.climbs@example.com'],
            [
                'name' => 'Bob Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        User::query()->firstOrCreate(
            ['email' => 'erin.climbs@example.com'],
            [
                'name' => 'Erin Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        User::query()->firstOrCreate(
            ['email' => 'charlie.wardens@example.com'],
            [
                'name' => 'Charlie Wardens',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
            ]
        );
        User::query()->firstOrCreate(
            ['email' => 'dave.wardens@example.com'],
            [
                'name' => 'Dave Wardens',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
    }
}
