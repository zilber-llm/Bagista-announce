<?php

namespace Norea\Announce\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Models\Campaign;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Admin › Marketing › Announcements.
 *
 * Lists products flagged "coming soon" with their notify-me subscriber counts,
 * lets the admin compose and send a release newsletter, and manage the per
 * subscriber "sent" flag.
 */
class AnnouncementController extends Controller
{
    public function __construct(
        protected ProductRepository $productRepository
    ) {}

    public function index()
    {
        $attributeCode = config('announce.attribute_code', 'coming_soon');

        $attributeId = DB::table('attributes')->where('code', $attributeCode)->value('id');

        $productIds = $attributeId
            ? DB::table('product_attribute_values')
                ->where('attribute_id', $attributeId)
                ->where('boolean_value', 1)
                ->pluck('product_id')
                ->all()
            : [];

        $cards = [];

        foreach ($productIds as $pid) {
            $product = $this->productRepository->find($pid);

            if (! $product) {
                continue;
            }

            $total   = DB::table('announce_subscribers')->where('product_id', $pid)->count();
            $pending = DB::table('announce_subscribers')->where('product_id', $pid)->whereNull('notified_at')->count();

            $last = Campaign::where('product_id', $pid)->latest('id')->first();

            $subscribers = DB::table('announce_subscribers')
                ->where('product_id', $pid)
                ->orderByDesc('id')
                ->get(['id', 'email', 'notified_at', 'created_at']);

            $image = product_image()->getProductBaseImage($product);

            $cards[] = [
                'product'         => $product,
                'name'            => $product->name ?: $product->sku,
                'sku'             => $product->sku,
                'image'           => $image['small_image_url'] ?? ($image['medium_image_url'] ?? null),
                'total'           => $total,
                'pending'         => $pending,
                'last'            => $last,
                'subscribers'     => $subscribers,
                'default_subject' => trans('announce::app.mail.subject', ['name' => $product->name]),
                'default_body'    => trans('announce::app.mail.title', ['name' => $product->name])
                                     ."\n\n"
                                     .trans('announce::app.mail.text'),
            ];
        }

        return view('announce::admin.announcements.index', compact('cards'));
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'subject'    => 'required|string|max:255',
            'body'       => 'required|string|max:20000',
        ]);

        $attributeId = DB::table('attributes')
            ->where('code', config('announce.attribute_code', 'coming_soon'))
            ->value('id');

        $isAnnouncement = $attributeId && DB::table('product_attribute_values')
            ->where('attribute_id', $attributeId)
            ->where('product_id', $data['product_id'])
            ->where('boolean_value', 1)
            ->exists();

        if (! $isAnnouncement) {
            session()->flash('error', trans('announce::app.admin.flash.not_announcement'));

            return redirect()->route('announce.admin.index');
        }

        $pending = DB::table('announce_subscribers')
            ->where('product_id', $data['product_id'])
            ->whereNull('notified_at')
            ->count();

        if ($pending === 0) {
            session()->flash('warning', trans('announce::app.admin.flash.no_recipients'));

            return redirect()->route('announce.admin.index');
        }

        $campaign = Campaign::create([
            'product_id'      => $data['product_id'],
            'subject'         => $data['subject'],
            'body'            => $data['body'],
            'locale'          => app()->getLocale() ?: 'en',
            'recipients_mode' => 'new',
            'status'          => 'queued',
        ]);

        SendAnnouncementCampaign::dispatch($campaign->id);

        session()->flash('success', trans('announce::app.admin.flash.sent', ['count' => $pending]));

        return redirect()->route('announce.admin.index');
    }

    /**
     * Commit edits to the "sent" flag of a product's subscribers. Unchecking
     * returns a subscriber to "new" (notified_at = null) so the next newsletter
     * includes them; checking marks as sent without mailing. Existing send
     * dates are preserved when the flag does not actually change.
     */
    public function subscribers(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'ids'        => 'array',
            'ids.*'      => 'integer',
            'sent'       => 'array',
            'sent.*'     => 'integer',
        ]);

        $ids  = array_map('intval', $data['ids'] ?? []);
        $sent = array_map('intval', $data['sent'] ?? []);

        $rows = DB::table('announce_subscribers')
            ->where('product_id', $data['product_id'])
            ->whereIn('id', $ids)
            ->get(['id', 'notified_at']);

        $changed = 0;

        foreach ($rows as $row) {
            $shouldBeSent = in_array($row->id, $sent, true);
            $isSent       = $row->notified_at !== null;

            if ($shouldBeSent === $isSent) {
                continue;
            }

            DB::table('announce_subscribers')->where('id', $row->id)->update([
                'notified_at' => $shouldBeSent ? now() : null,
                'updated_at'  => now(),
            ]);

            $changed++;
        }

        session()->flash('success', trans('announce::app.admin.flash.saved', ['count' => $changed]));

        return redirect()->route('announce.admin.index');
    }
}
