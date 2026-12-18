<?php

namespace Norea\Announce\Mail;

use Illuminate\Mail\Mailable;

class ProductReleasedMail extends Mailable
{
    /** The campaign worker passes the product and signed recipient-specific unsubscribe URL. */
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
