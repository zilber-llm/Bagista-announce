<?php

namespace Norea\Announce\Repositories;

use Norea\Announce\Contracts\Campaign;
use Webkul\Core\Eloquent\Repository;

class CampaignRepository extends Repository
{
    public function model(): string
    {
        return Campaign::class;
    }
}
