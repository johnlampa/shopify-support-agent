<?php

namespace App\Data;

final readonly class OrderItem
{
    public function __construct(
        public string $id,
        public string $sku,
        public string $title,
        public int $quantity,
        public int $refundable,
        public int $unitPrice,
        public bool $finalSale = false,
        public bool $giftCard = false,
    ) {}
}
