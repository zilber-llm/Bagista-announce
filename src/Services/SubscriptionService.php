<?php

namespace Norea\Announce\Services;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Repositories\SubscriberRepository;

class SubscriptionService
{
    public function __construct(protected SubscriberRepository $subscribers) {}

    /** Keep duplicate requests private and avoid sending repeat confirmation mail. */
    public function subscribe(array $data, string $locale): void
    {
        $model = $this->subscribers->getModel();
        $model->getConnection()->transaction(function () use ($model, $data, $locale) {
            Event::dispatch('announce.subscription.before', [$data]);

            $subscriber = $model->newQuery()->firstOrCreate([
                'product_id' => $data['product_id'], 'email' => $data['email'],
            ], ['locale' => $locale]);
            $subscriber = $model->newQuery()->lockForUpdate()->findOrFail($subscriber->id);

            if ($subscriber->confirmed_at && ! $subscriber->unsubscribed_at) {
                return;
            }

            if ($subscriber->confirmation_sent_at?->gt(now()->subDay())) {
                return;
            }

            $token = bin2hex(random_bytes(32));
            $subscriber->update([
                'locale' => $locale, 'confirmation_token' => hash('sha256', $token),
                'confirmation_sent_at' => now(),
            ]);

            $confirm = URL::temporarySignedRoute('shop.announce.confirm', now()->addDays(2), [
                'subscriber' => $subscriber->id, 'token' => $token,
            ]);
            SendConfirmation::dispatch($subscriber->id, $confirm)->afterCommit();
            Event::dispatch('announce.subscription.after', [$subscriber]);
        });
    }

    public function confirm(int $id, string $token): void
    {
        $model = $this->subscribers->getModel();
        $model->getConnection()->transaction(function () use ($model, $id, $token) {
            $subscriber = $model->newQuery()->lockForUpdate()->findOrFail($id);
            abort_unless($subscriber->confirmation_token && hash_equals($subscriber->confirmation_token, hash('sha256', $token)), 403);
            $subscriber->update([
                'confirmed_at' => now(), 'unsubscribed_at' => null, 'confirmation_token' => null,
            ]);
        });
    }

    public function unsubscribe(int $id): void
    {
        $this->subscribers->update([
            'unsubscribed_at' => now(), 'confirmation_token' => null,
        ], $id);
    }
}
