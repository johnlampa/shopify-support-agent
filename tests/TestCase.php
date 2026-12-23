<?php

namespace Tests;

use App\Contracts\Store;
use App\Data\Order;
use App\Data\OrderItem;
use App\Data\Shipment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'support.api_token' => 'test-token',
            'support.store' => 'sandbox',
            'support.auto_reply' => false,
            'support.ai.enabled' => true,
            'support.ai.model' => 'test-model',
        ]);
    }

    /** @param array<string, mixed> $overrides */
    protected function submit(array $overrides = []): TestResponse
    {
        return $this->withToken('test-token')->postJson('/api/tickets', [
            'source' => 'contact-form',
            'name' => 'Lena Ortiz',
            'email' => 'lena@example.com',
            'order_number' => '1007',
            'message' => 'One mug arrived broken.',
            'idempotency_key' => 'key-1',
            ...$overrides,
        ]);
    }

    protected function ticket(): Ticket
    {
        return Ticket::sole();
    }

    protected function user(int $limit = 50000): User
    {
        return User::factory()->create(['refund_limit' => $limit]);
    }

    protected function store(): Store
    {
        return app(Store::class);
    }

    /** @param array<string, mixed> $overrides */
    protected function order(array $overrides = [], bool $finalSale = false, bool $giftCard = false, ?int $shipped = 12, ?int $delivered = 10): Order
    {
        return new Order(...[
            'id' => '1', 'number' => '#1', 'email' => 'a@example.com', 'placedAt' => now()->subDays(13),
            'paymentStatus' => 'PAID', 'fulfillmentStatus' => 'FULFILLED', 'cancelled' => false,
            'currency' => 'USD', 'total' => 2000, 'refunded' => 0,
            'items' => [new OrderItem('i1', 'MUG', 'Mug', 2, 2, 1000, $finalSale, $giftCard)],
            'shipments' => $shipped === null ? [] : [new Shipment('X', now()->subDays($shipped), $delivered === null ? null : now()->subDays($delivered))],
            ...$overrides,
        ]);
    }
}
