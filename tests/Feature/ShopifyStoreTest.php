<?php

namespace Tests\Feature;

use App\Exceptions\StoreRejected;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ShopifyStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['support.store' => 'shopify', 'support.shopify' => [
            'domain' => 'fernwood.myshopify.com', 'client_id' => 'id', 'client_secret' => 'secret', 'version' => '2026-10', 'final_sale_tag' => 'final-sale',
        ]]);
    }

    /** @param array<string, mixed> ...$responses */
    private function shopify(array ...$responses): void
    {
        $sequence = Http::sequence();
        array_walk($responses, fn (array $body) => $sequence->push($body));

        Http::fake([
            '*/admin/oauth/access_token' => Http::response(['access_token' => 'token', 'expires_in' => 86399]),
            '*/graphql.json' => $sequence,
        ]);
    }

    /** @return array<string, mixed> */
    private function money(string $amount): array
    {
        return ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];
    }

    /** @return array<string, mixed> */
    private function orderResponse(string $name = '#1007'): array
    {
        return ['data' => ['orders' => ['nodes' => [[
            'id' => 'gid://shopify/Order/1', 'name' => $name, 'email' => 'lena@example.com', 'createdAt' => '2026-12-01T10:00:00Z', 'cancelledAt' => null,
            'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'FULFILLED',
            'totalPriceSet' => $this->money('36.5'), 'totalRefundedSet' => $this->money('0.0'),
            'fulfillments' => [
                ['status' => 'CANCELLED', 'displayStatus' => 'CANCELED', 'createdAt' => '2026-12-02T10:00:00Z', 'deliveredAt' => null, 'estimatedDeliveryAt' => null, 'trackingInfo' => []],
                ['status' => 'SUCCESS', 'displayStatus' => 'DELIVERED', 'createdAt' => '2026-12-03T10:00:00Z', 'deliveredAt' => '2026-12-06T10:00:00Z', 'estimatedDeliveryAt' => null, 'trackingInfo' => [['company' => 'UPS', 'number' => '1Z', 'url' => null]]],
            ],
            'lineItems' => ['nodes' => [[
                'id' => 'gid://shopify/LineItem/9', 'sku' => 'MUG', 'title' => 'Mug', 'currentQuantity' => 2, 'refundableQuantity' => 2, 'isGiftCard' => false,
                'discountedUnitPriceAfterAllDiscountsSet' => $this->money('18.25'), 'product' => ['tags' => ['final-sale']],
            ]]],
        ]]]]];
    }

    public function test_it_reads_an_order_and_reuses_its_token(): void
    {
        $this->shopify($this->orderResponse(), $this->orderResponse());

        $order = $this->store()->findOrder('1007');
        $this->store()->findOrder('1007');

        $this->assertSame(3650, $order->total);
        $this->assertSame(1825, $order->item('mug')->unitPrice);
        $this->assertTrue($order->item('MUG')->finalSale);
        $this->assertSame('2026-12-06', $order->deliveredAt()->toDateString());
        $this->assertCount(1, $order->shipments);
        Http::assertSentCount(3);
    }

    public function test_search_syntax_and_near_matches_find_nothing(): void
    {
        $this->shopify($this->orderResponse('#10070'));

        $this->assertNull($this->store()->findOrder('1007" OR email:*'));
        Http::assertNothingSent();
        $this->assertNull($this->store()->findOrder('1007'));
    }

    public function test_a_refund_uses_shopifys_amount_and_an_idempotency_key(): void
    {
        $this->shopify(
            $this->orderResponse(),
            ['data' => ['order' => ['suggestedRefund' => ['amountSet' => $this->money('19.71'), 'suggestedTransactions' => [
                ['gateway' => 'shopify_payments', 'amountSet' => $this->money('19.71'), 'parentTransaction' => ['id' => 'gid://shopify/OrderTransaction/5']],
            ]]]]],
            ['data' => ['refundCreate' => ['refund' => ['id' => 'gid://shopify/Refund/3'], 'userErrors' => []]]],
        );
        $order = $this->store()->findOrder('1007');
        $refund = $this->store()->prepareRefund($order, ['gid://shopify/LineItem/9' => 1], 'Damaged');

        $this->assertSame(1971, $refund->amount);
        $this->assertSame('gid://shopify/Refund/3', $this->store()->refund($refund->input, 'key-1'));

        Http::assertSent(fn (Request $request) => str_contains($request['query'] ?? '', '@idempotent(key: $key)')
            && $request['variables']['key'] === 'key-1'
            && $request['variables']['input']['transactions'][0]['amount'] === '19.71');
    }

    public function test_a_refusal_is_not_the_same_as_an_outage(): void
    {
        $this->shopify(
            ['data' => ['refundCreate' => ['refund' => null, 'userErrors' => [['field' => null, 'message' => 'Too much.']]]]],
            ['errors' => [['message' => 'Throttled']]],
        );

        try {
            $this->store()->refund([], 'k');
            $this->fail();
        } catch (StoreRejected $e) {
            $this->assertSame('Too much.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Throttled');
        $this->store()->refund([], 'k');
    }

    public function test_low_stock_skips_gift_cards_and_untracked_items(): void
    {
        Http::fake([
            '*/admin/oauth/access_token' => Http::response(['access_token' => 't', 'expires_in' => 86399]),
            '*/graphql.json' => Http::response(['data' => ['productVariants' => ['nodes' => [
                ['sku' => null, 'displayName' => 'Gift Card - $10', 'inventoryQuantity' => 0, 'product' => ['isGiftCard' => true]],
                ['sku' => 'MUG', 'displayName' => 'Mug - Sage', 'inventoryQuantity' => 2, 'product' => ['isGiftCard' => false]],
            ]]]]),
        ]);

        $this->assertSame([['sku' => 'MUG', 'title' => 'Mug - Sage', 'quantity' => 2]], $this->store()->lowStock(5));
        Http::assertSent(fn (Request $request) => str_contains($request['variables']['query'] ?? '', 'managed:true product_status:active'));
    }

    public function test_an_expired_token_is_replaced(): void
    {
        Http::fake([
            '*/admin/oauth/access_token' => Http::sequence()->push(['access_token' => 'old', 'expires_in' => 86399])->push(['access_token' => 'new', 'expires_in' => 86399]),
            '*/graphql.json' => Http::sequence()->push([], 401)->push(['data' => ['productVariants' => ['nodes' => []]]]),
        ]);

        $this->assertSame([], $this->store()->lowStock(5));
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-Shopify-Access-Token', 'new'));
    }
}
