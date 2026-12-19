<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_histories', function (Blueprint $table): void {
            $table->foreignUlid('merchandise_order_line_id')
                ->nullable()
                ->after('merchandise_item_variant_id')
                ->constrained('merchandise_order_lines')
                ->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1)->after('merchandise_order_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_histories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('merchandise_order_line_id');
            $table->dropColumn('quantity');
        });
    }
};
