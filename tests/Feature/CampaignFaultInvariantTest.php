<?php

use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\RawMessage;

uses(TestCase::class);

beforeEach(function () {
    $this->realQueue = Queue::getFacadeRoot();
    Queue::fake();
    $product = $this->announcedProduct();
    $this->campaignProduct = $product;
    $this->data = ['product_id' => $product->id, 'subject' => 'Quality gate', 'body' => 'Synthetic'];
    $this->seedRecipients = function (int $count) use ($product) {
        $now = now();
        Subscriber::insert(array_map(fn ($n) => [
            'product_id' => $product->id, 'email' => "fault-$n@example.test", 'locale' => 'en',
            'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ], range(1, $count)));
    };
});

it('recovers from submission failure at every position in a multibatch campaign', function (int $failurePosition) {
    $count = 2 * (defined(CampaignService::class.'::BATCH_SIZE') ? CampaignService::BATCH_SIZE : 25) + 1;
    ($this->seedRecipients)($count);
    $service = app(CampaignService::class);
    // Fail the actual queue storage write, after Laravel's afterCommit callbacks,
    // rather than mocking dispatch before the transaction (which can roll back safely).
    Queue::swap($this->realQueue);
    $driver = new class(DB::connection(), $failurePosition) extends DatabaseQueue
    {
        public int $calls = 0;

        public array $jobs = [];

        public function __construct($connection, private int $failurePosition)
        {
            parent::__construct($connection, 'jobs', 'announce-mail');
        }

        public function push($job, $data = '', $queue = null)
        {
            $this->jobs[] = $job;

            return parent::push($job, $data, $queue);
        }

        protected function pushToDatabase($queue, $payload, $delay = 0, $attempts = 0)
        {
            if (++$this->calls === $this->failurePosition) {
                throw new RuntimeException('Synthetic submission fault');
            }

            // Use the real queue persistence path on the disposable database.
            return parent::pushToDatabase($queue, $payload, $delay, $attempts);
        }
    };
    Queue::extend('quality_fault', fn () => new class($driver) implements ConnectorInterface
    {
        public function __construct(private DatabaseQueue $driver) {}

        public function connect(array $config)
        {
            return $this->driver;
        }
    });
    config(['queue.connections.quality_fault' => ['driver' => 'quality_fault'], 'queue.default' => 'quality_fault']);
    try {
        try {
            $service->start($this->data);
        } catch (RuntimeException|ValidationException $problem) {
            expect($problem->getMessage())->not->toBeEmpty();
        }
        expect($driver->calls)->toBe($failurePosition, 'Queue never reached the requested fault boundary');
        $campaign = Campaign::where('product_id', $this->campaignProduct->id)->first();
        if ($campaign) {
            expect($campaign->fresh()->active_product_id)->toBeNull('Failed submission left an active campaign lock')
                ->and($campaign->fresh()->status)->toBe('failed');
            $service->assertIdle($this->campaignProduct->id);
            foreach (array_slice($driver->jobs, 0, $failurePosition - 1) as $job) {
                $job->handle($service);
            }
            expect($campaign->fresh()->sent_count)->toBe(0);
        } else {
            // Rolling the whole first submission back is also a valid recovery.
            expect($failurePosition)->toBe(1);
        }
        expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
    } finally {
        config(['queue.default' => 'database']);
        Queue::fake();
    }
    $replacement = $service->start($this->data);
    expect($replacement->total_recipients)->toBe($count);
    Queue::assertPushed(SendAnnouncementCampaign::class, 3);
})->with([1, 2, 3]);

it('preserves accepted recipients across a transport failure at any tested boundary', function (int $position) {
    $count = (defined(CampaignService::class.'::BATCH_SIZE') ? CampaignService::BATCH_SIZE : 25) + 1;
    ($this->seedRecipients)($count);
    $transport = new class($position) extends ArrayTransport
    {
        public int $calls = 0;

        public function __construct(private int $failurePosition)
        {
            parent::__construct();
        }

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            if (++$this->calls === $this->failurePosition) {
                throw new RuntimeException('Synthetic boundary transport fault');
            }

            return parent::send($message, $envelope);
        }
    };
    Mail::mailer()->setSymfonyTransport($transport);
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    expect(fn () => $service->run($campaign->id))->toThrow(RuntimeException::class);
    expect($campaign->fresh()->sent_count)->toBe($position - 1)
        ->and(Delivery::where('campaign_id', $campaign->id)->where('status', 'sent')->count())->toBe($position - 1);
    $service->run($campaign->id);
    $service->run($campaign->id);
    expect($campaign->fresh()->sent_count)->toBe($count)
        ->and($campaign->fresh()->active_product_id)->toBeNull()
        ->and($transport->messages())->toHaveCount($count);
})->with(function () {
    $bound = defined(CampaignService::class.'::BATCH_SIZE') ? CampaignService::BATCH_SIZE : 25;

    return [1, 2, $bound, $bound + 1];
});
