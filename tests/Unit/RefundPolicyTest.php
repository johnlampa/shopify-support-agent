<?php

namespace Tests\Unit;

use App\Enums\RefundReason;
use App\Services\RefundPolicy;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RefundPolicyTest extends TestCase
{
    /** @param array<string, mixed> $order */
    #[DataProvider('cases')]
    public function test_policy(array $order, RefundReason $reason, ?string $problem, array $quantities = ['MUG' => 1]): void
    {
        $violations = (new RefundPolicy)->violations($this->order(...$order), $quantities, $reason);

        $problem === null
            ? $this->assertSame([], $violations)
            : $this->assertStringContainsString($problem, implode(' ', $violations));
    }

    /** @return array<string, array<int, mixed>> */
    public static function cases(): array
    {
        return [
            'return on the last day' => [['delivered' => 30, 'shipped' => 33], RefundReason::ChangedMind, null],
            'return a day late' => [['delivered' => 31, 'shipped' => 33], RefundReason::ChangedMind, '30-day window'],
            'damage has longer' => [['delivered' => 31, 'shipped' => 33], RefundReason::Damaged, null],
            'damage reported too late' => [['delivered' => 61, 'shipped' => 63], RefundReason::Damaged, '60-day window'],
            'final sale return' => [['finalSale' => true], RefundReason::ChangedMind, 'final sale'],
            'final sale arrived damaged' => [['finalSale' => true], RefundReason::Damaged, null],
            'gift card' => [['giftCard' => true], RefundReason::ChangedMind, 'gift cards'],
            'more than was bought' => [[], RefundReason::Damaged, '2 can still be refunded, not 3', ['MUG' => 3]],
            'negative quantity' => [[], RefundReason::Damaged, 'not -1', ['MUG' => -1]],
            'something else' => [[], RefundReason::Damaged, 'not on this order', ['LAMP' => 1]],
            'nothing' => [[], RefundReason::Damaged, 'No items', []],
            'not delivered' => [['delivered' => null], RefundReason::Damaged, 'not been delivered'],
            'lost' => [['shipped' => 14, 'delivered' => null], RefundReason::NotReceived, null],
            'late, not lost' => [['shipped' => 13, 'delivered' => null], RefundReason::NotReceived, 'counts as lost'],
            'carrier says delivered' => [[], RefundReason::NotReceived, 'marked the order as delivered'],
            'never shipped' => [['shipped' => null], RefundReason::NotReceived, 'not shipped'],
            'cancelled' => [['overrides' => ['cancelled' => true]], RefundReason::Damaged, 'cancelled'],
            'unpaid' => [['overrides' => ['paymentStatus' => 'PENDING']], RefundReason::Damaged, 'no completed payment'],
        ];
    }

    public function test_the_written_policy_matches_the_rules(): void
    {
        $text = File::get(resource_path('policies/returns.md'));

        foreach (config('support.policy') as $days) {
            $this->assertStringContainsString("{$days} days", $text);
        }
    }
}
