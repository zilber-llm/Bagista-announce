<?php

namespace Norea\Announce\Models;

use Illuminate\Database\Eloquent\Model;
use Norea\Announce\Contracts\Campaign as CampaignContract;

class Campaign extends Model implements CampaignContract
{
    protected $table = 'announce_campaigns';

    protected $fillable = ['product_id', 'active_product_id', 'subject', 'body', 'locale', 'recipients_mode', 'total_recipients', 'sent_count', 'status', 'error'];

    protected $casts = [];
}
