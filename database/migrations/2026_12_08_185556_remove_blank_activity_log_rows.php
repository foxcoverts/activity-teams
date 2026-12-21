<?php

use App\Actions\RemoveBlankActivityLogRowsAction;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        resolve(RemoveBlankActivityLogRowsAction::class)();
    }
};
