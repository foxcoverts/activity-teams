<?php

namespace App\Filament\Auth;

use App\Support\PasswordPolicy;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

class ResetPassword extends BaseResetPassword
{
    protected function getPasswordFormComponent(): Component
    {
        $component = parent::getPasswordFormComponent();
        assert($component instanceof TextInput);

        return $component->helperText(PasswordPolicy::helperText(app()->environment()));
    }
}
