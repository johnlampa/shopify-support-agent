<?php

namespace App\Services;

use App\Contracts\Store;
use App\Data\Order;

class OrderLookup
{
    public function __construct(private Store $store) {}

    /**
     * The form cannot prove who is writing. Orders are only used when the email matches, and replies only
     * go to that address, so order details never reach anyone but the buyer.
     */
    public function forCustomer(string $number, string $email): ?Order
    {
        $order = $this->store->findOrder($number);

        return $order?->belongsTo($email) ? $order : null;
    }
}
