<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\DebriefCatchUp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendDebriefCatchUp implements ShouldQueue
{
    use Queueable;

    public function handle(DebriefCatchUp $debriefs): void
    {
        $debriefs->sendAll();
    }
}
