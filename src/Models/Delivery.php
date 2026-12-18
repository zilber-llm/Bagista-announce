<?php

namespace Norea\Announce\Models;

use Illuminate\Database\Eloquent\Model;
use Norea\Announce\Contracts\Delivery as DeliveryContract;

class Delivery extends Model implements DeliveryContract
{
    protected $table = 'announce_deliveries';

    protected $fillable = ['campaign_id', 'subscriber_id', 'status', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
