<?php

namespace Norea\Announce\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Norea\Announce\Mail\ProductReleasedMail;
use Norea\Announce\Models\Campaign;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Sends an announcement newsletter to the coming-soon subscribers of a single
 * product. One campaign row drives one run; recipients are marked notified so
 * the "only new" mode never mails the same person twice.
 */
class SendAnnouncementCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 3600;

    public function __construct(public int $campaignId) {}

    public function handle(ProductRepository $products): void
    {
        $campaign = Campaign::find($this->campaignId);

        if (! $campaign || $campaign->status !== 'queued') {
            return;
        }

        $product = $products->find($campaign->product_id);

        if (! $product) {
            $campaign->update(['status' => 'failed', 'error' => 'Product not found']);

            return;
        }

        $campaign->update(['status' => 'sending']);

        try {
            // Snapshot recipient ids up front so marking notified_at mid-run
            // never shifts the working set.
            $query = DB::table('announce_subscribers')->where('product_id', $campaign->product_id);

            if ($campaign->recipients_mode === 'new') {
                $query->whereNull('notified_at');
            }

            $ids = $query->orderBy('id')->pluck('id')->all();

            $campaign->update(['total_recipients' => count($ids)]);

            $bodyHtml  = nl2br(e($campaign->body));
            $locale    = $campaign->locale ?: 'en';
            $chunkSize = (int) config('announce.chunk_size', 50);
            $sent      = 0;

            foreach (array_chunk($ids, max(1, $chunkSize)) as $chunk) {
                $rows = DB::table('announce_subscribers')->whereIn('id', $chunk)->get();

                foreach ($rows as $row) {
                    try {
                        Mail::send(new ProductReleasedMail(
                            $product,
                            $locale,
                            $row->email,
                            $campaign->subject,
                            $bodyHtml
                        ));

                        DB::table('announce_subscribers')->where('id', $row->id)->update(['notified_at' => now()]);

                        $sent++;
                    } catch (\Throwable $e) {
                        Log::error('announce: failed for '.$row->email.': '.$e->getMessage());
                    }
                }

                $campaign->update(['sent_count' => $sent]);
            }

            $campaign->update(['status' => 'done', 'sent_count' => $sent]);
        } catch (\Throwable $e) {
            Log::error('announce campaign #'.$campaign->id.' failed: '.$e->getMessage());
            $campaign->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
    }
}
