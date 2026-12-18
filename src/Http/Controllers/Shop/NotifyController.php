<?php

namespace Norea\Announce\Http\Controllers\Shop;

use Illuminate\Http\Request;
use Norea\Announce\Http\Requests\NotifyRequest;
use Norea\Announce\Services\SubscriptionService;
use Webkul\Shop\Http\Controllers\Controller;

class NotifyController extends Controller
{
    public function __construct(protected SubscriptionService $subscriptions) {}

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
