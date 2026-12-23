<?php

namespace App\Data;

use App\Support\Money;
use Illuminate\Support\Carbon;

final readonly class Order
{
    /**
     * @param  list<OrderItem>  $items
     * @param  list<Shipment>  $shipments
     */
    public function __construct(
        public string $id,
        public string $number,
        public ?string $email,
        public Carbon $placedAt,
        public string $paymentStatus,
        public string $fulfillmentStatus,
        public bool $cancelled,
        public string $currency,
        public int $total,
        public int $refunded,
        public array $items,
        public array $shipments,
    ) {}

    public function belongsTo(string $email): bool
    {
        return $this->email !== null && strcasecmp(trim($this->email), trim($email)) === 0;
    }

    public function item(string $sku): ?OrderItem
    {
        return array_find($this->items, fn (OrderItem $item) => strcasecmp($item->sku, trim($sku)) === 0);
    }

    /** The last delivery, once every parcel has arrived. */
    public function deliveredAt(): ?Carbon
    {
        $dates = array_map(fn (Shipment $s) => $s->deliveredAt, $this->shipments);

        return $dates === [] || in_array(null, $dates, true) ? null : max($dates);
    }

    public function shippedAt(): ?Carbon
    {
        return $this->shipments === [] ? null : max(array_map(fn (Shipment $s) => $s->shippedAt, $this->shipments));
    }

    /**
     * What the model and the reviewer see. Address, phone and email are left out because neither needs them.
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        $date = fn (?Carbon $d) => $d?->format('F j, Y');

        return [
            'order' => $this->number,
            'placed' => $date($this->placedAt),
            'payment' => $this->paymentStatus,
            'fulfillment' => $this->fulfillmentStatus,
            'cancelled' => $this->cancelled,
            'total' => Money::format($this->total, $this->currency),
            'already_refunded' => Money::format($this->refunded, $this->currency),
            'items' => array_map(fn (OrderItem $i) => [
                'sku' => $i->sku,
                'title' => $i->title,
                'quantity' => $i->quantity,
                'can_still_be_refunded' => $i->refundable,
                'price_each' => Money::format($i->unitPrice, $this->currency),
                'final_sale' => $i->finalSale,
            ], $this->items),
            'shipments' => array_map(fn (Shipment $s) => array_filter([
                'status' => $s->status,
                'shipped' => $date($s->shippedAt),
                'delivered' => $date($s->deliveredAt),
                'estimated_delivery' => $s->deliveredAt === null ? $date($s->estimatedAt) : null,
                'carrier' => $s->carrier,
                'tracking_number' => $s->trackingNumber,
                'tracking_url' => $s->trackingUrl,
            ]), $this->shipments),
        ];
    }
}
