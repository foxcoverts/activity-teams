<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->renameColumn('approved_at', 'accepted_at');
            $table->renameColumn('rejected_at', 'declined_at');
            $table->renameColumn('approval_note', 'acceptance_note');
            $table->renameColumn('rejection_reason', 'decline_reason');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->renameColumn('approved_unit_price', 'accepted_unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->renameColumn('accepted_at', 'approved_at');
            $table->renameColumn('declined_at', 'rejected_at');
            $table->renameColumn('acceptance_note', 'approval_note');
            $table->renameColumn('decline_reason', 'rejection_reason');
        });

        Schema::table('merchandise_order_lines', function (Blueprint $table): void {
            $table->renameColumn('accepted_unit_price', 'approved_unit_price');
        });
    }
};
