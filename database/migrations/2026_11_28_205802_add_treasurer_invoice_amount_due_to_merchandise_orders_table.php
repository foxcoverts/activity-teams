<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->decimal('treasurer_invoice_amount_due', 10, 2)->nullable()->after('treasurer_invoice_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->dropColumn('treasurer_invoice_amount_due');
        });
    }
};
