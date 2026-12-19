<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->foreignUlid('merchandise_backorder_id')
                ->nullable()
                ->after('merchandise_item_variant_id')
                ->constrained('merchandise_backorders')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('merchandise_backorder_id');
        });
    }
};
