<?php

declare(strict_types=1);

namespace App\Notifications\Messages;

use Illuminate\Notifications\Messages\MailMessage as FrameworkMailMessage;

class MailMessage extends FrameworkMailMessage
{
    public $markdown = 'mail.notification';
}
