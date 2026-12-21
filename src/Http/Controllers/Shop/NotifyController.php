<?php

namespace Norea\Announce\Http\Controllers\Shop;

use Illuminate\Http\Request;
use Norea\Announce\Http\Requests\NotifyRequest;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Services\SubscriptionService;
use Webkul\Shop\Http\Controllers\Controller;

class NotifyController extends Controller
{
    /** Use the same consent transitions for storefront requests and signed email links. */
    public function __construct(protected SubscriptionService $subscriptions) {}

    /** Look up announcements only for a bounded set of cards on this storefront. */
    public function cardStatus(Request $request, ComingSoon $comingSoon)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:100'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        return response()->json([
            'coming_soon_ids' => array_values($comingSoon->visibleAnnouncementIds(array_map('intval', $data['ids']))),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Acknowledge requests without revealing whether an address is already subscribed. */
    public function store(NotifyRequest $request)
    {
        $this->subscriptions->subscribe($request->validated(), app()->getLocale());

        return response()->json(['message' => trans('announce::app.shop.check-email')]);
    }

    public function confirm(Request $request, int $subscriber)
    {
        $this->subscriptions->confirm($subscriber, (string) $request->query('token'));

        return view('announce::storefront.message', ['message' => trans('announce::app.shop.confirmed')]);
    }

    public function unsubscribe(int $subscriber)
    {
        $this->subscriptions->unsubscribe($subscriber);

        return view('announce::storefront.message', ['message' => trans('announce::app.shop.unsubscribed')]);
    }
}
