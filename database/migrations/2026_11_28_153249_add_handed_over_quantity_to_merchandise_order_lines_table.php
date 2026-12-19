<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->unsignedInteger('handed_over_quantity')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->dropColumn('handed_over_quantity');
        });
    }
};
