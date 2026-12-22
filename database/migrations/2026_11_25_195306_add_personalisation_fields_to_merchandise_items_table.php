<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->json('personalisation_fields')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->dropColumn('personalisation_fields');
        });
    }
};
