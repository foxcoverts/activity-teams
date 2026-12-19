<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->string('via')->default('app')->after('author_id');
            $table->foreignUlid('inbound_mail_id')->nullable()->after('via')->constrained('inbound_mails')->nullOnDelete();
            $table->string('parser_version')->nullable()->after('inbound_mail_id');
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inbound_mail_id');
            $table->dropColumn(['via', 'parser_version']);
        });
    }
};
