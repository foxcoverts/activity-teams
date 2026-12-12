<?php

namespace App\Console\Commands;

use App\Actions\RemoveBlankActivityLogRowsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('activitylog:remove-blank')]
#[Description('Remove auto-logged activity rows that have no attribute changes')]
class RemoveBlankActivityLogRowsCommand extends Command
{
    public function handle(RemoveBlankActivityLogRowsAction $remove): int
    {
        $count = $remove();

        $this->info(__('Removed :count blank activity row(s).', ['count' => $count]));

        return self::SUCCESS;
    }
}
