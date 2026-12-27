<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bridge for local databases that already ran the pre-rename create migrations.
 * Fresh installs create the final table names directly and skip this.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('merchandise_supplier_orders') && ! Schema::hasTable('merchandise_backorders')) {
            Schema::rename('merchandise_supplier_orders', 'merchandise_backorders');
        }

        if (Schema::hasColumn('merchandise_order_lines', 'merchandise_supplier_order_id')
            && ! Schema::hasColumn('merchandise_order_lines', 'merchandise_backorder_id')) {
            Schema::table('merchandise_order_lines', function (Blueprint $table): void {
                $table->renameColumn('merchandise_supplier_order_id', 'merchandise_backorder_id');
            });
        }

        if (Schema::hasTable('issued_merchandise') && ! Schema::hasTable('merchandise_histories')) {
            Schema::rename('issued_merchandise', 'merchandise_histories');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('merchandise_histories') && ! Schema::hasTable('issued_merchandise')) {
            Schema::rename('merchandise_histories', 'issued_merchandise');
        }

        if (Schema::hasColumn('merchandise_order_lines', 'merchandise_backorder_id')
            && ! Schema::hasColumn('merchandise_order_lines', 'merchandise_supplier_order_id')) {
            Schema::table('merchandise_order_lines', function (Blueprint $table): void {
                $table->renameColumn('merchandise_backorder_id', 'merchandise_supplier_order_id');
            });
        }

        if (Schema::hasTable('merchandise_backorders') && ! Schema::hasTable('merchandise_supplier_orders')) {
            Schema::rename('merchandise_backorders', 'merchandise_supplier_orders');
        }
    }
};
