<?php

namespace Norea\Announce\Mail;

use Illuminate\Mail\Mailable;

/** A synchronous mailable: the campaign job owns queuing and transport status. */
class ProductReleasedMail extends Mailable
{
    public function __construct(
        public $product,
        public string $subjectText,
        public string $bodyText,
        public string $unsubscribeUrl,
    ) {}

    public function build(): static
    {
        return $this->subject($this->subjectText)->view('announce::emails.released');
    }
}
