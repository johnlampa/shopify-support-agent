<?php

namespace App\Services\Stores;

use App\Contracts\Store;
use App\Data\Order;
use App\Data\OrderItem;
use App\Data\PreparedRefund;
use App\Data\Shipment;
use App\Exceptions\StoreRejected;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyStore implements Store
{
    /** @param array{domain: ?string, client_id: ?string, client_secret: ?string, version: string, final_sale_tag: string} $config */
    public function __construct(private array $config) {}

    public function findOrder(string $number): ?Order
    {
        $number = '#'.ltrim(trim($number), '#');

        // Only plain numbers reach the search, because its syntax would otherwise let a customer widen it.
        if (! preg_match('/^#[A-Z0-9-]{1,20}$/i', $number)) {
            return null;
        }

        $orders = $this->query('find-order', ['query' => 'name:"'.$number.'"'])['orders']['nodes'];
        $order = array_find($orders, fn (array $o) => strcasecmp($o['name'], $number) === 0);

        return $order === null ? null : $this->toOrder($order);
    }

    public function prepareRefund(Order $order, array $quantities, string $note): PreparedRefund
    {
        $lines = [];

        foreach ($quantities as $id => $quantity) {
            // Stock goes back only once someone has the item in hand, so that stays a separate step.
            $lines[] = ['lineItemId' => $id, 'quantity' => $quantity, 'restockType' => 'NO_RESTOCK'];
        }

        $suggestion = $this->query('suggest-refund', ['id' => $order->id, 'lines' => $lines])['order']['suggestedRefund'] ?? null;
        $transactions = array_map(fn (array $t) => [
            'orderId' => $order->id,
            'parentId' => $t['parentTransaction']['id'] ?? null,
            'gateway' => $t['gateway'],
            'kind' => 'REFUND',
            'amount' => $t['amountSet']['shopMoney']['amount'],
        ], array_filter($suggestion['suggestedTransactions'] ?? [], fn (array $t) => $t['gateway'] !== null));

        if ($transactions === []) {
            throw new StoreRejected('Shopify found no payment to refund for these items.');
        }

        return new PreparedRefund(
            Money::fromDecimal($suggestion['amountSet']['shopMoney']['amount']),
            $suggestion['amountSet']['shopMoney']['currencyCode'],
            [
                'orderId' => $order->id,
                'note' => $note,
                'notify' => false,
                'refundLineItems' => $lines,
                'transactions' => array_values($transactions),
            ],
        );
    }

    public function refund(array $input, string $key): string
    {
        $result = $this->query('create-refund', ['input' => $input, 'key' => $key])['refundCreate'];

        if ($result['userErrors'] !== []) {
            throw new StoreRejected(implode(' ', array_column($result['userErrors'], 'message')));
        }

        return $result['refund']['id'];
    }

    public function lowStock(int $threshold): array
    {
        $variants = $this->query('low-stock', ['query' => "inventory_quantity:<={$threshold} managed:true product_status:active"])['productVariants']['nodes'];

        // Shopify tracks gift cards at zero, though they never run out.
        $variants = array_values(array_filter($variants, fn (array $v) => ! $v['product']['isGiftCard']));

        return array_map(fn (array $v) => [
            'sku' => $v['sku'] ?? '',
            'title' => $v['displayName'],
            'quantity' => $v['inventoryQuantity'] ?? 0,
        ], $variants);
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function query(string $name, array $variables): array
    {
        $send = fn () => Http::withHeader('X-Shopify-Access-Token', $this->token())
            ->timeout(20)
            ->connectTimeout(5)
            ->post("https://{$this->config['domain']}/admin/api/{$this->config['version']}/graphql.json", [
                'query' => File::get(resource_path("graphql/{$name}.graphql")),
                'variables' => $variables,
            ]);

        $response = $send();

        if ($response->status() === 401) {
            Cache::forget($this->tokenKey());
            $response = $send();
        }

        // GraphQL reports throttling and bad queries with status 200.
        $errors = $response->throw()->json('errors');

        if ($errors) {
            throw new RuntimeException('Shopify: '.(is_array($errors) ? implode(' ', array_column($errors, 'message')) : $errors));
        }

        return $response->json('data');
    }

    /** Dev Dashboard apps get short-lived tokens, so ask for one when needed and share it between workers. */
    private function token(): string
    {
        $token = Cache::get($this->tokenKey());

        if ($token !== null) {
            return decrypt($token);
        }

        $response = Http::asForm()->timeout(15)->post("https://{$this->config['domain']}/admin/oauth/access_token", [
            'grant_type' => 'client_credentials',
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ])->throw();

        Cache::put($this->tokenKey(), encrypt($response->json('access_token')), max(60, $response->json('expires_in') - 300));

        return $response->json('access_token');
    }

    private function tokenKey(): string
    {
        return 'shopify-token:'.$this->config['domain'];
    }

    /** @param array<string, mixed> $order */
    private function toOrder(array $order): Order
    {
        $date = fn (?string $value) => $value === null ? null : Carbon::parse($value);

        return new Order(
            id: $order['id'],
            number: $order['name'],
            email: $order['email'],
            placedAt: Carbon::parse($order['createdAt']),
            paymentStatus: $order['displayFinancialStatus'] ?? 'UNKNOWN',
            fulfillmentStatus: $order['displayFulfillmentStatus'],
            cancelled: $order['cancelledAt'] !== null,
            currency: $order['totalPriceSet']['shopMoney']['currencyCode'],
            total: Money::fromDecimal($order['totalPriceSet']['shopMoney']['amount']),
            refunded: Money::fromDecimal($order['totalRefundedSet']['shopMoney']['amount']),
            items: array_map(fn (array $i) => new OrderItem(
                id: $i['id'],
                sku: ($i['sku'] ?? '') ?: $i['id'],
                title: $i['title'],
                quantity: $i['currentQuantity'],
                refundable: $i['refundableQuantity'],
                unitPrice: Money::fromDecimal($i['discountedUnitPriceAfterAllDiscountsSet']['shopMoney']['amount']),
                finalSale: in_array($this->config['final_sale_tag'], $i['product']['tags'] ?? [], true),
                giftCard: $i['isGiftCard'],
            ), $order['lineItems']['nodes']),
            shipments: array_map(fn (array $f) => new Shipment(
                status: $f['displayStatus'] ?? 'FULFILLED',
                shippedAt: Carbon::parse($f['createdAt']),
                deliveredAt: $date($f['deliveredAt']),
                estimatedAt: $date($f['estimatedDeliveryAt']),
                carrier: $f['trackingInfo'][0]['company'] ?? null,
                trackingNumber: $f['trackingInfo'][0]['number'] ?? null,
                trackingUrl: $f['trackingInfo'][0]['url'] ?? null,
            ), array_values(array_filter($order['fulfillments'], fn (array $f) => $f['status'] === 'SUCCESS'))),
        );
    }
}
