<?php

namespace Norea\Announce\Http\Controllers\Admin;

use Norea\Announce\DataGrids\SubscriberDataGrid;
use Norea\Announce\Http\Requests\CampaignRequest;
use Norea\Announce\Http\Requests\SubscribersRequest;
use Norea\Announce\Repositories\CampaignRepository;
use Norea\Announce\Repositories\SubscriberRepository;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Services\ComingSoon;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Product\Repositories\ProductRepository;

class AnnouncementController extends Controller
{
    public function __construct(
        protected ProductRepository $products,
        protected CampaignRepository $campaigns,
        protected SubscriberRepository $subscribers,
        protected CampaignService $service,
        protected ComingSoon $comingSoon,
    ) {}

    public function index()
    {
        $cards = [];

        foreach ($this->comingSoon->productIds() as $id) {
            if ($product = $this->products->find($id)) {
                $cards[] = [
                    'product' => $product,
                    'pending' => $this->service->eligible($id)->count(),
                    'last' => $this->campaigns->getModel()->newQuery()->where('product_id', $id)->latest('id')->first(),
                ];
            }
        }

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
            ? $this->subscribers->getModel()->newQuery()->where('product_id', $product)->findOrFail(request()->integer('subscriber'))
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
