<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondToTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');
        $user = $this->user();

        return $user !== null
            && $task instanceof Task
            && $user->can('respondAsAssignee', $task)
            && ! $task->isCancelled();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'response' => ['required', Rule::in([
                TaskAttendeeStatus::Accepted->value,
                TaskAttendeeStatus::Tentative->value,
                TaskAttendeeStatus::Declined->value,
            ])],
        ];
    }
}
