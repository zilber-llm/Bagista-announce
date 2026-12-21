<?php

namespace Norea\Announce\Http\Controllers\Admin;

use Norea\Announce\DataGrids\SubscriberDataGrid;
use Norea\Announce\Http\Requests\CampaignRequest;
use Norea\Announce\Http\Requests\SubscribersRequest;
use Norea\Announce\Repositories\AnnouncementProductRepository;
use Norea\Announce\Repositories\CampaignRepository;
use Norea\Announce\Repositories\SubscriberRepository;
use Norea\Announce\Services\CampaignService;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Product\Repositories\ProductRepository;

class AnnouncementController extends Controller
{
    public function __construct(
        protected ProductRepository $products,
        protected CampaignRepository $campaigns,
        protected SubscriberRepository $subscribers,
        protected CampaignService $service,
        protected AnnouncementProductRepository $announcements,
    ) {}

    public function index()
    {
        $cards = $this->announcements->announcedPage();
        $ids = $cards->getCollection()->modelKeys();
        $counts = $this->subscribers->eligibleCounts($ids);
        $campaigns = $this->campaigns->latestForProducts($ids);

        $cards->through(fn ($product) => [
            'product' => $product,
            'pending' => (int) ($counts[$product->id] ?? 0),
            'last' => $campaigns->get($product->id),
        ]);

        return view('announce::admin.announcements.index', compact('cards'));
    }

    public function send(CampaignRequest $request)
    {
        $campaign = $this->service->start($request->validated());
        session()->flash('success', trans('announce::app.admin.flash.sent', ['count' => $campaign->total_recipients]));

        return redirect()->route('admin.marketing.announcements.index');
    }

    public function subscribers(int $product)
    {
        $this->products->findOrFail($product);

        if (request()->ajax()) {
            return datagrid(SubscriberDataGrid::class)->process();
        }

        $subscriber = request()->filled('subscriber')
            ? $this->subscribers->forProduct($product)->findOrFail(request()->integer('subscriber'))
            : null;

        return view('announce::admin.announcements.subscribers', compact('product', 'subscriber'));
    }

    public function updateSubscribers(SubscribersRequest $request)
    {
        $this->service->setSent($request->validated());
        session()->flash('success', trans('announce::app.admin.saved'));

        return redirect()->route('admin.marketing.announcements.subscribers', $request->integer('product_id'));
    }
}
