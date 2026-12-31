<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Local preview dataset. Every account uses the password `password`.
 *
 * - johnny.admin@example.com — Johnny Admin, system admin
 * - adam.climbs@example.com — Adam Climbs, Climbing Team manager
 * - bob.climbs@example.com — Bob Climbs, Climbing Team member
 * - erin.climbs@example.com — Erin Climbs, Climbing Team member
 * - charlie.wardens@example.com — Charlie Wardens, Warden Team manager
 * - dave.wardens@example.com — Dave Wardens, Warden Team member and Climbing Team member
 *
 * Run with `php artisan db:seed --class=PreviewSeeder`.
 */
class PreviewSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PreviewCatalogSeeder::class,
            PreviewUsersSeeder::class,
            PreviewTeamsSeeder::class,
            PreviewQualificationsSeeder::class,
            PreviewKeysSeeder::class,
            PreviewNewsSeeder::class,
            PreviewDocumentSeeder::class,
            PreviewBookingsSeeder::class,
            PreviewDebriefSeeder::class,
            PreviewTasksSeeder::class,
        ]);
    }
}
