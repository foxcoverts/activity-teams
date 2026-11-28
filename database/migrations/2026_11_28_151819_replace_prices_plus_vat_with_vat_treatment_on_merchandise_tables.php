<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->string('vat_treatment')->default('no_vat')->after('availability');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->string('vat_treatment')->default('no_vat')->after('unit_price');
        });

        DB::table('merchandise_items')
            ->where('prices_plus_vat', true)
            ->update(['vat_treatment' => 'plus_vat']);

        DB::table('merchandise_order_lines')
            ->where('prices_plus_vat', true)
            ->update(['vat_treatment' => 'plus_vat']);

        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->dropColumn('prices_plus_vat');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->dropColumn('prices_plus_vat');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->boolean('prices_plus_vat')->default(false)->after('availability');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->boolean('prices_plus_vat')->default(false)->after('unit_price');
        });

        DB::table('merchandise_items')
            ->where('vat_treatment', 'plus_vat')
            ->update(['prices_plus_vat' => true]);

        DB::table('merchandise_order_lines')
            ->where('vat_treatment', 'plus_vat')
            ->update(['prices_plus_vat' => true]);

        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->dropColumn('vat_treatment');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->dropColumn('vat_treatment');
        });
    }
};
