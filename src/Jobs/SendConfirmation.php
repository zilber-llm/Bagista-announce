<?php

namespace Norea\Announce\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Norea\Announce\Mail\ConfirmSubscriptionMail;
use Norea\Announce\Repositories\SubscriberRepository;
use Norea\Announce\Services\AnnouncementMailer;

class SendConfirmation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 60;

    public function __construct(public int $subscriberId, public string $confirmUrl) {}

    public function handle(SubscriberRepository $subscribers, AnnouncementMailer $mailer): void
    {
        $subscriber = $subscribers->find($this->subscriberId);

        if (! $subscriber || ! $subscriber->confirmation_token) {
            return;
        }

        $mailer->send($subscriber->email, $subscriber->locale ?: 'en', new ConfirmSubscriptionMail(
            $this->confirmUrl,
            URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]),
        ));
    }
}
