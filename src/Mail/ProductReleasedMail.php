<?php

namespace Norea\Announce\Mail;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Webkul\Shop\Mail\Mailable;

/**
 * "Your awaited product is now available" — sent to coming-soon subscribers.
 *
 * Extends the Bagisto shop Mailable so it uses the store's configured mailer
 * and sender. When $subjectOverride / $bodyHtml are provided (admin newsletter)
 * they take precedence over the default template text.
 */
class ProductReleasedMail extends Mailable
{
    public function __construct(
        public $product,
        public string $mailLocale,
        public string $email,
        public ?string $subjectOverride = null,
        public ?string $bodyHtml = null
    ) {}

    public function envelope(): Envelope
    {
        app()->setLocale($this->mailLocale);

        return new Envelope(
            to: [new Address($this->email)],
            subject: $this->subjectOverride ?: trans('announce::app.mail.subject', ['name' => $this->product->name]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'announce::emails.released',
            with: [
                'product'  => $this->product,
                'locale'   => $this->mailLocale,
                'bodyHtml' => $this->bodyHtml,
            ],
        );
    }
}
