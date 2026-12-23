<?php

namespace App\Data;

use Illuminate\Support\Carbon;

final readonly class Shipment
{
    public function __construct(
        public string $status,
        public Carbon $shippedAt,
        public ?Carbon $deliveredAt = null,
        public ?Carbon $estimatedAt = null,
        public ?string $carrier = null,
        public ?string $trackingNumber = null,
        public ?string $trackingUrl = null,
    ) {}
}
