<?php

namespace Norea\Announce\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

class AnnouncementMailer
{
    /**
     * Send synchronously inside the worker and restore its previous locale.
     *
     * @throws \RuntimeException If the mail transport does not acknowledge the message.
     */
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
