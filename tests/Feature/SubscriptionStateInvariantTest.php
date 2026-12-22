<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

// Deterministic generated traces; the seed/trace is printed by Pest on failure.
dataset('consent state traces', function () {
    $alphabet = ['request', 'confirm', 'unsubscribe', 'replay'];
    foreach ($alphabet as $a) {
        foreach ($alphabet as $b) {
            yield "$a-$b" => [[$a, $b]];
        }
    }
});

it('maintains explicit consent and token single-use across generated action sequences', function (array $trace) {
    Queue::fake();
    $product = $this->announcedProduct();
    $data = ['product_id' => $product->id, 'email' => 'state-'.$product->id.'@example.test'];
    $this->postJson(route('shop.announce.notify'), $data)->assertOk();
    $subscriber = Subscriber::where('product_id', $product->id)->where('email', $data['email'])->sole();
    $first = Queue::pushed(SendConfirmation::class)->first()->confirmUrl;
    $current = $first;
    $active = false;
    $pending = true;
    $optedOut = false;
    $mailCount = 1;

    foreach ($trace as $action) {
        switch ($action) {
            case 'request':
                // Remain inside the cooldown to prove repeat requests cannot create duplicate mail.
                $this->postJson(route('shop.announce.notify'), $data)->assertOk();
                if ($optedOut && ! $pending) {
                    $pending = true;
                    $mailCount++;
                    $current = Queue::pushed(SendConfirmation::class)->last()->confirmUrl;
                }
                break;
            case 'confirm':
                $this->get($current)->assertStatus($pending ? 200 : 403);
                if ($pending) {
                    $pending = false;
                    $active = true;
                    $optedOut = false;
                }
                break;
            case 'unsubscribe':
                $this->get(URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]))->assertOk();
                if (! $optedOut) {
                    $pending = false;
                }
                $optedOut = true;
                $active = false;
                break;
            case 'replay':
                $accepted = $pending && $current === $first;
                $this->get($first)->assertStatus($accepted ? 200 : 403);
                if ($accepted) {
                    $pending = false;
                    $active = true;
                    $optedOut = false;
                }
                break;
        }

        $actual = $subscriber->fresh();
        expect($actual->confirmed_at !== null && $actual->unsubscribed_at === null)->toBe($active)
            ->and($actual->confirmation_token !== null)->toBe($pending)
            ->and($actual->unsubscribed_at !== null)->toBe($optedOut)
            ->and(Subscriber::where('product_id', $product->id)->where('email', $data['email'])->count())->toBe(1);
        Queue::assertPushed(SendConfirmation::class, $mailCount);
    }
})->with('consent state traces');
