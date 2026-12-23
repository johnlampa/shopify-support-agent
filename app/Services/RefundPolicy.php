<?php

namespace App\Services;

use App\Data\Order;
use App\Enums\RefundReason;
use Illuminate\Support\Carbon;

/** The written policy, as code. The model can ask for a refund but cannot bend these. */
class RefundPolicy
{
    /**
     * @param  array<string, int>  $quantities  SKU => quantity
     * @return list<string> reasons the refund is not allowed, empty when it is
     */
    public function violations(Order $order, array $quantities, RefundReason $reason): array
    {
        $problems = [];

        if ($quantities === []) {
            $problems[] = 'No items were chosen.';
        }

        if ($order->cancelled) {
            $problems[] = 'The order was cancelled.';
        }

        if (! in_array($order->paymentStatus, ['PAID', 'PARTIALLY_REFUNDED'], true)) {
            $problems[] = 'The order has no completed payment to refund.';
        }

        foreach ($quantities as $sku => $quantity) {
            $item = $order->item($sku);

            if ($item === null) {
                $problems[] = "{$sku} is not on this order.";
            } elseif ($quantity < 1 || $quantity > $item->refundable) {
                $problems[] = "{$item->title}: {$item->refundable} can still be refunded, not {$quantity}.";
            } elseif ($item->giftCard) {
                $problems[] = "{$item->title}: gift cards are not refundable.";
            } elseif ($reason === RefundReason::ChangedMind && $item->finalSale) {
                $problems[] = "{$item->title} was a final sale item.";
            }
        }

        return [...$problems, ...$this->timing($order, $reason)];
    }

    /** @return list<string> */
    private function timing(Order $order, RefundReason $reason): array
    {
        $delivered = $order->deliveredAt();

        if ($reason === RefundReason::NotReceived) {
            $days = config('support.policy.lost_after_days');
            $shipped = $order->shippedAt();

            return match (true) {
                $delivered !== null => ['The carrier marked the order as delivered on '.$delivered->format('F j, Y').'. A person needs to look into it.'],
                $shipped === null => ['The order has not shipped yet.'],
                $this->daysSince($shipped) < $days => ["A parcel counts as lost {$days} days after shipping."],
                default => [],
            };
        }

        if ($delivered === null) {
            return ['The order has not been delivered yet.'];
        }

        $days = config($reason === RefundReason::ChangedMind ? 'support.policy.return_days' : 'support.policy.damage_days');

        return $this->daysSince($delivered) > $days
            ? ["The {$days}-day window ended on ".$delivered->copy()->addDays($days)->format('F j, Y').'.']
            : [];
    }

    /** Whole calendar days, so the time of day never decides whether someone is late. */
    private function daysSince(Carbon $date): int
    {
        return (int) $date->copy()->startOfDay()->diffInDays(now()->startOfDay());
    }
}
