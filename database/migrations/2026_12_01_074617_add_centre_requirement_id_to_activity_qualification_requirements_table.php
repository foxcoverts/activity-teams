<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_qualification_requirements', function (Blueprint $table): void {
            $table->ulid('activity_audience_centre_requirement_id')
                ->nullable()
                ->after('activity_audience_id');

            $table->foreign('activity_audience_centre_requirement_id', 'aqr_centre_req_fk')
                ->references('id')
                ->on('activity_audience_centre_requirements')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activity_qualification_requirements', function (Blueprint $table): void {
            $table->dropForeign('aqr_centre_req_fk');
            $table->dropColumn('activity_audience_centre_requirement_id');
        });
    }
};
