<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->string('amending_from')->nullable()->after('status');
            $table->timestamp('resubmitted_at')->nullable()->after('rejected_at');
            $table->string('prior_review_status')->nullable()->after('resubmitted_at');
        });

        Schema::table('merchandise_basket_lines', function (Blueprint $table): void {
            $table->string('item_title')->nullable()->after('merchandise_item_variant_id');
            $table->string('variant_label')->nullable()->after('item_title');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_orders', function (Blueprint $table): void {
            $table->dropColumn(['amending_from', 'resubmitted_at', 'prior_review_status']);
        });

        Schema::table('merchandise_basket_lines', function (Blueprint $table): void {
            $table->dropColumn(['item_title', 'variant_label']);
        });
    }
};
