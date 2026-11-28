<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_basket_metas', function (Blueprint $table): void {
            $table->timestamp('basket_nudged_at')->nullable()->after('reopen_merchandise_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_basket_metas', function (Blueprint $table): void {
            $table->dropColumn('basket_nudged_at');
        });
    }
};
