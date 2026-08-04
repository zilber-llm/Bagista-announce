<?php

return [
    'menu' => [
        'title' => 'Announcements',
    ],

    'admin' => [
        'title'            => 'Announcements',
        'heading'          => 'Announcements — “Notify me” newsletter',
        'intro'            => 'Products flagged as an announcement (the “Coming soon” switch on the product) are listed here, each with how many people subscribed to be notified. Click “Compose newsletter”, edit the message and send — it goes only to subscribers you have not notified yet.',
        'empty'            => 'No products are marked as an announcement. Enable the “Coming soon” switch on a product.',
        'subscribed'       => 'Subscribed',
        'new'              => 'New',
        'last_campaign'    => 'Last newsletter',
        'compose'          => 'Compose newsletter',
        'modal_send_title' => 'Release newsletter: :name',
        'recipients'       => 'Recipients: :count new',
        'also_sent'        => '(:count already received and will not get it again)',
        'subject'          => 'Subject',
        'body'             => 'Message',
        'body_hint'        => 'Plain text: line breaks are preserved. The store email layout (header, logo, action button) is added automatically.',
        'send_btn'         => 'Send to :count recipients',
        'subs_open'        => 'Open subscriber list',
        'subs_title'       => 'Subscribers: :name',
        'subs_hint'        => 'Uncheck “Sent” to return an address to the new list — it will be included in the next newsletter. Checking marks it as sent without emailing. Click “Save” to apply.',
        'col_date'         => 'Date',
        'col_email'        => 'E-mail',
        'col_sent'         => 'Sent',
        'save'             => 'Save',

        'status' => [
            'queued'  => 'queued',
            'sending' => 'sending…',
            'done'    => 'sent',
            'failed'  => 'failed',
        ],

        'flash' => [
            'sent'             => 'Newsletter queued: :count recipients. Status updates on this page in a few seconds.',
            'no_recipients'    => 'No new recipients — everyone has already been notified.',
            'not_announcement' => 'This product is not an announcement — nothing was sent.',
            'saved'            => 'Saved. Records changed: :count.',
        ],
    ],

    'shop' => [
        'soon_badge'       => 'Coming soon',
        'soon_text'        => 'This product is coming soon. Leave your e-mail and we will let you know as soon as it is available.',
        'soon_placeholder' => 'Your e-mail',
        'soon_button'      => 'Notify me',
        'soon_done'        => 'Thanks! We will let you know when it is out.',
        'soon_invalid'     => 'Please enter a valid e-mail.',
        'soon_error'       => 'Something went wrong. Please try again.',
    ],

    'mail' => [
        'subject' => '“:name” is now available!',
        'title'   => '“:name” is out!',
        'text'    => 'You asked to be notified — it is now available in our store. Click below to open it.',
        'button'  => 'View the product',
    ],
];
