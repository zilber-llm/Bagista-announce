<?php

namespace Norea\Announce\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

class AnnouncementMailer
{
    /** Send inside the worker and restore locale even if the transport fails. */
    public function send(string $email, string $locale, Mailable $mail): void
    {
        $previous = app()->getLocale();

        try {
            app()->setLocale($locale);
            $sender = core()->getSenderEmailDetails();
            $result = Mail::to($email)->sendNow($mail->from($sender['email'], $sender['name'])->locale($locale));

            if (! $result) {
                throw new \RuntimeException('Mail transport did not acknowledge the message.');
            }
        } finally {
            app()->setLocale($previous);
        }
    }
}
