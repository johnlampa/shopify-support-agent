<?php

namespace App\Ai\Tools;

use App\Ai\TicketContext;
use App\Services\OrderLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LookUpOrder implements Tool
{
    public function __construct(private TicketContext $context, private OrderLookup $orders) {}

    public function name(): string
    {
        return 'look_up_order';
    }

    public function description(): string
    {
        return 'Get the status, items, shipments and refunds of one of this customer\'s orders.';
    }

    public function handle(Request $request): string
    {
        $order = $this->orders->forCustomer((string) $request['order_number'], $this->context->ticket->email);

        // The same answer for a wrong number and for someone else's order, so neither can be guessed.
        if ($order === null) {
            return $this->context->tell('No order with that number was found for this customer\'s email address.');
        }

        $this->context->foundOrder = true;
        $this->context->ticket->update(['order_number' => $order->number, 'order_facts' => $order->facts()]);

        return $this->context->tell($order->facts());
    }

    public function schema(JsonSchema $schema): array
    {
        return ['order_number' => $schema->string()->description('For example #1001')->required()];
    }
}
