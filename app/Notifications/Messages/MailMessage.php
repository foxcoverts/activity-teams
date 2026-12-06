<?php

namespace App\Notifications\Messages;

use Illuminate\Notifications\Messages\MailMessage as FrameworkMailMessage;

class MailMessage extends FrameworkMailMessage
{
    public $markdown = 'mail.notification';
}
