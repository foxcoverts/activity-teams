<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->timestamp('overdue_notified_at', 6)->nullable()->after('completed_at');
        });

        DB::table('tasks')
            ->whereIn('status', ['needs-action', 'in-process'])
            ->whereNull('completed_at')
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now())
            ->update(['overdue_notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('overdue_notified_at');
        });
    }
};
