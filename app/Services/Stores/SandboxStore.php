<?php

namespace App\Services\Stores;

use App\Contracts\Store;
use App\Data\Order;
use App\Data\OrderItem;
use App\Data\PreparedRefund;
use App\Data\Shipment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** A small fictional shop, so everything runs without a Shopify account. */
class SandboxStore implements Store
{
    public function findOrder(string $number): ?Order
    {
        $number = '#'.ltrim(trim($number), '#');
        $order = collect($this->data()['orders'])->firstWhere('number', $number);

        if ($order === null) {
            return null;
        }

        $refunds = DB::table('sandbox_refunds')->where('order_id', $number)->get();
        $day = fn (?int $ago): ?Carbon => $ago === null ? null : now()->startOfDay()->subDays($ago)->addHours(12);
        $catalog = $this->data()['products'];

        return new Order(
            id: $number,
            number: $number,
            email: $order['email'],
            placedAt: $day($order['placed']) ?? now(),
            paymentStatus: $refunds->isEmpty() ? $order['payment'] : 'PARTIALLY_REFUNDED',
            fulfillmentStatus: $order['fulfillment'],
            cancelled: $order['cancelled'] ?? false,
            currency: 'USD',
            total: array_sum(array_map(fn (string $sku, int $qty) => $catalog[$sku]['price'] * $qty, array_keys($order['items']), $order['items'])),
            refunded: (int) $refunds->sum('amount'),
            items: array_map(fn (string $sku, int $quantity) => new OrderItem(
                id: $sku,
                sku: $sku,
                title: $catalog[$sku]['title'],
                quantity: $quantity,
                refundable: $quantity - (int) $refunds->sum(fn (object $r) => json_decode($r->quantities, true)[$sku] ?? 0),
                unitPrice: $catalog[$sku]['price'],
                finalSale: $catalog[$sku]['final_sale'] ?? false,
                giftCard: $catalog[$sku]['gift_card'] ?? false,
            ), array_keys($order['items']), $order['items']),
            shipments: array_map(fn (array $s) => new Shipment(
                status: isset($s['delivered']) ? 'DELIVERED' : ($s['status'] ?? 'IN_TRANSIT'),
                shippedAt: $day($s['shipped']) ?? now(),
                deliveredAt: $day($s['delivered'] ?? null),
                estimatedAt: $day($s['estimated'] ?? null),
                carrier: 'UPS',
                trackingNumber: $s['tracking'],
                trackingUrl: 'https://track.example/'.$s['tracking'],
            ), $order['shipments']),
        );
    }

    public function prepareRefund(Order $order, array $quantities, string $note): PreparedRefund
    {
        $amount = 0;

        foreach ($order->items as $item) {
            $amount += $item->unitPrice * ($quantities[$item->id] ?? 0);
        }

        return new PreparedRefund($amount, $order->currency, ['orderId' => $order->id, 'quantities' => $quantities, 'amount' => $amount, 'note' => $note]);
    }

    public function refund(array $input, string $key): string
    {
        DB::table('sandbox_refunds')->insertOrIgnore([
            'key' => $key,
            'order_id' => $input['orderId'],
            'quantities' => json_encode($input['quantities']),
            'amount' => $input['amount'],
        ]);

        return 'sandbox-'.DB::table('sandbox_refunds')->where('key', $key)->value('id');
    }

    public function lowStock(int $threshold): array
    {
        $low = array_filter($this->data()['products'], fn (array $p) => isset($p['stock']) && $p['stock'] <= $threshold);

        return array_values(array_map(fn (string $sku, array $p) => ['sku' => $sku, 'title' => $p['title'], 'quantity' => $p['stock']], array_keys($low), $low));
    }

    /** @return array{products: array<string, array<string, mixed>>, orders: list<array<string, mixed>>} */
    private function data(): array
    {
        return once(fn () => File::json(database_path('sandbox/shop.json'), JSON_THROW_ON_ERROR));
    }
}
