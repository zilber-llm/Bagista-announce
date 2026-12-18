<?php

namespace Norea\Announce\Repositories;

use Norea\Announce\Contracts\Subscriber;
use Webkul\Core\Eloquent\Repository;

class SubscriberRepository extends Repository
{
    public function model(): string
    {
        return Subscriber::class;
    }
}
