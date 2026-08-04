<?php

namespace Norea\Announce\Models;

use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    protected $table = 'announce_subscribers';

    protected $guarded = [];

    protected $casts = [
        'notified_at' => 'datetime',
    ];
}
