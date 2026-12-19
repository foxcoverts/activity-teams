<?php

use App\Support\Weather\BookingDebriefWeatherMapper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_debriefs', function (Blueprint $table): void {
            $table->string('weather')->nullable()->change();
        });

        DB::table('booking_debriefs')
            ->orderBy('id')
            ->select(['id', 'weather'])
            ->each(function (object $row): void {
                DB::table('booking_debriefs')
                    ->where('id', $row->id)
                    ->update([
                        'weather' => BookingDebriefWeatherMapper::toCondition(
                            is_string($row->weather) ? $row->weather : null,
                        )?->value,
                    ]);
            });
    }

    public function down(): void
    {
        DB::table('booking_debriefs')->whereNull('weather')->update(['weather' => 'Unknown']);

        Schema::table('booking_debriefs', function (Blueprint $table): void {
            $table->string('weather')->nullable(false)->change();
        });
    }
};
