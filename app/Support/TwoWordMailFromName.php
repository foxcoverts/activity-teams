<?php

namespace App\Support;

use App\Models\Team;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TwoWordMailFromName implements ValidationRule
{
    public bool $implicit = true;

    public function __construct(private readonly string $fallbackName) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value) && blank($this->fallbackName)) {
            return;
        }

        $team = new Team([
            'name' => $this->fallbackName,
            'mail_from_name' => filled($value) ? (string) $value : null,
        ]);

        if ($team->mailFromNameIsThin()) {
            $fail(__('Use at least two words. Mail uses this name, or the team name when it is blank.'));
        }
    }
}
