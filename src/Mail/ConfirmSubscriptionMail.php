<?php

namespace Norea\Announce\Mail;

use Illuminate\Mail\Mailable;

class ConfirmSubscriptionMail extends Mailable
{
    public function __construct(public string $confirmUrl, public string $unsubscribeUrl) {}

    public function build(): static
    {
        return $this->subject(trans('announce::app.mail.confirm-subject'))->view('announce::emails.confirm');
    }
}
