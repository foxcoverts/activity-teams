<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('personal_data_acknowledgements', function (Blueprint $table): void {
            $table->uuid('client_event_id')->nullable()->after('acknowledged_at');
            $table->unique(['viewer_id', 'client_event_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('personal_data_acknowledgements', function (Blueprint $table): void {
            $table->dropUnique(['viewer_id', 'client_event_id']);
            $table->dropColumn('client_event_id');
        });
    }
};
