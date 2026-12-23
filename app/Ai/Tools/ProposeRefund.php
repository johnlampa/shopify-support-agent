<?php

namespace App\Ai\Tools;

use App\Ai\TicketContext;
use App\Enums\RefundReason;
use App\Exceptions\NotAllowed;
use App\Exceptions\StoreRejected;
use App\Services\RefundDesk;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** The name matters: this creates a proposal for a person. No tool can move money. */
class ProposeRefund implements Tool
{
    public function __construct(private TicketContext $context, private RefundDesk $refunds) {}

    public function name(): string
    {
        return 'propose_refund';
    }

    public function description(): string
    {
        return 'Ask a colleague to approve a refund. The store policy is checked for you. This does not make the refund.';
    }

    public function handle(Request $request): string
    {
        $reason = RefundReason::tryFrom((string) $request['reason']);

        if ($reason === null) {
            return 'Unknown reason.';
        }

        $quantities = [];

        foreach ((array) $request['items'] as $item) {
            $sku = (string) ($item['sku'] ?? '');
            $quantities[$sku] = ($quantities[$sku] ?? 0) + (int) ($item['quantity'] ?? 0);
        }

        try {
            $proposal = $this->refunds->propose($this->context->ticket, (string) $request['order_number'], $quantities, $reason);
        } catch (NotAllowed|StoreRejected $e) {
            return $this->context->tell('Not proposed. '.$e->getMessage());
        }

        $this->context->proposal = $proposal;

        return $this->context->tell(sprintf(
            'Proposed: %s for order %s. A colleague still has to approve it. Tell the customer it is being reviewed, not that it is done.',
            Money::format($proposal->amount, $proposal->currency), $proposal->order_number,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->string()->required(),
            'reason' => $schema->string()->enum(array_column(RefundReason::cases(), 'value'))->required(),
            'items' => $schema->array()->items($schema->object([
                'sku' => $schema->string()->required(),
                'quantity' => $schema->integer()->required(),
            ]))->required(),
        ];
    }
}
