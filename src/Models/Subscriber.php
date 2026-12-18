<?php

namespace Norea\Announce\Models;

use Illuminate\Database\Eloquent\Model;
use Norea\Announce\Contracts\Subscriber as SubscriberContract;

class Subscriber extends Model implements SubscriberContract
{
    protected $table = 'announce_subscribers';

    protected $fillable = ['product_id', 'email', 'name', 'locale', 'notified_at', 'confirmed_at', 'unsubscribed_at', 'confirmation_sent_at', 'confirmation_token'];

    protected $casts = ['notified_at' => 'datetime', 'confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime', 'confirmation_sent_at' => 'datetime'];
}
