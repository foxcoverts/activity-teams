<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->boolean('prices_plus_vat')->default(false)->after('availability');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->boolean('prices_plus_vat')->default(false)->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_items', function (Blueprint $table): void {
            $table->dropColumn('prices_plus_vat');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->dropColumn('prices_plus_vat');
        });
    }
};
