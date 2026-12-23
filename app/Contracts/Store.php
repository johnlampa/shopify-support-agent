<?php

namespace App\Contracts;

use App\Data\Order;
use App\Data\PreparedRefund;
use App\Exceptions\StoreRejected;

interface Store
{
    public function findOrder(string $number): ?Order;

    /**
     * Ask the store what a refund would come to, without making it.
     *
     * @param  array<string, int>  $quantities  item ID => quantity
     *
     * @throws StoreRejected
     */
    public function prepareRefund(Order $order, array $quantities, string $note): PreparedRefund;

    /**
     * Make a prepared refund and return its ID. Repeating a call with the same key must not refund twice.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws StoreRejected
     */
    public function refund(array $input, string $key): string;

    /** @return list<array{sku: string, title: string, quantity: int}> */
    public function lowStock(int $threshold): array;
}
