<?php

namespace App\Support;

use App\Models\Task;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

class TaskMailThread
{
    public static function headers(Task $task): Headers
    {
        return new Headers(
            references: [self::reference($task)],
        );
    }

    public static function subject(Task $task, string $kind): string
    {
        $task->loadMissing(['venue']);

        $subject = __(':kind: :summary', [
            'kind' => $kind,
            'summary' => $task->summary,
        ]);

        $venue = $task->location?->name ?? $task->venue?->name;

        if (filled($venue)) {
            $subject .= __(' at :venue', ['venue' => $venue]);
        }

        if ($task->due_at !== null) {
            $subject .= __(', due :due', [
                'due' => localDate($task->due_at, config('app.timezone'))->isoFormat('ddd D MMM YYYY HH:mm'),
            ]);
        }

        return $subject;
    }

    public static function reference(Task $task): string
    {
        return sprintf(
            'task-%s-sequence-%s@%s',
            $task->getKey(),
            $task->sequence,
            Str::afterLast($task->uid, '@'),
        );
    }
}
