<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->string('default_booking_start', 100)->default('next Saturday 10:00')->after('mail_from_local');
            $table->unsignedSmallInteger('default_booking_duration')->default(120)->comment('Whole minutes')->after('default_booking_start');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->dropColumn(['default_booking_start', 'default_booking_duration']);
        });
    }
};
