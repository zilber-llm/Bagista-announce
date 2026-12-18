<?php

namespace Norea\Announce\Repositories;

use Norea\Announce\Contracts\Delivery;
use Webkul\Core\Eloquent\Repository;

class DeliveryRepository extends Repository
{
    public function model(): string
    {
        return Delivery::class;
    }
}
