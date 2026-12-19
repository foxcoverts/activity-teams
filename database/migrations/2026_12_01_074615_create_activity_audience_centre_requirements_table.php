<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_audience_centre_requirements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('activity_audience_id');
            $table->timestamps();

            $table->unique('activity_audience_id', 'aa_centre_req_audience_unique');
            $table->foreign('activity_audience_id', 'aa_centre_req_audience_fk')
                ->references('id')
                ->on('activity_audiences')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_audience_centre_requirements');
    }
};
