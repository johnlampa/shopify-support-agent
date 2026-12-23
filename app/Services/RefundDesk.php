<?php

namespace App\Services;

use App\Contracts\Store;
use App\Data\Order;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Exceptions\NotAllowed;
use App\Jobs\MakeRefund;
use App\Models\RefundProposal;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RefundDesk
{
    public function __construct(
        private Store $store,
        private OrderLookup $orders,
        private RefundPolicy $policy,
    ) {}

    /** @param array<string, int> $quantities SKU => quantity */
    public function propose(Ticket $ticket, string $orderNumber, array $quantities, RefundReason $reason): RefundProposal
    {
        $order = $this->eligibleOrder($ticket, $orderNumber, $quantities, $reason);
        $open = RefundProposal::where('order_number', $order->number)->whereIn('status', [RefundStatus::Proposed, RefundStatus::Approved, RefundStatus::Failed])->first();

        // The agent's job can be retried after it already made this proposal.
        if ($open?->ticket_id === $ticket->id && $open->status === RefundStatus::Proposed && $open->quantities == $quantities) {
            return $open;
        }

        if ($open !== null) {
            throw new NotAllowed('A refund for this order is already being reviewed.');
        }

        $quote = $this->store->prepareRefund($order, $this->byItemId($order, $quantities), $this->note($ticket, $reason));

        $proposal = $ticket->refunds()->create([
            'order_number' => $order->number,
            'quantities' => $quantities,
            'reason' => $reason,
            'amount' => $quote->amount,
            'currency' => $quote->currency,
            'status' => RefundStatus::Proposed,
        ]);
        $ticket->record('refund_proposed', context: ['amount' => Money::format($quote->amount, $quote->currency)]);

        return $proposal;
    }

    /** Checks everything again, because days may have passed, then fixes the exact request before any money moves. */
    public function approve(RefundProposal $proposal, User $user): void
    {
        if ($proposal->amount > $user->refund_limit) {
            throw new NotAllowed('This is above your refund limit of '.Money::format($user->refund_limit).'.');
        }

        $ticket = $proposal->ticket;
        $order = $this->eligibleOrder($ticket, $proposal->order_number, $proposal->quantities, $proposal->reason);
        $quote = $this->store->prepareRefund($order, $this->byItemId($order, $proposal->quantities), $this->note($ticket, $proposal->reason));

        if ($quote->amount !== $proposal->amount || $quote->currency !== $proposal->currency) {
            $now = Money::format($quote->amount, $quote->currency);
            $proposal->update(['amount' => $quote->amount, 'currency' => $quote->currency]);

            throw new NotAllowed("The store now says this refund is {$now}. Check it and approve again.");
        }

        $changed = RefundProposal::whereKey($proposal->id)->where('status', RefundStatus::Proposed)->update([
            'status' => RefundStatus::Approved,
            'decided_by' => $user->id,
            'request' => json_encode($quote->input),
            'request_key' => (string) Str::ulid(),
            'error' => null,
        ]);

        if ($changed === 0) {
            throw new NotAllowed('Someone already decided on this refund.');
        }

        $ticket->record('refund_approved', $user->name);
        MakeRefund::dispatch($proposal->refresh());
    }

    /** Sends the same request with the same key, so it is safe even if the first attempt went through. */
    public function retry(RefundProposal $proposal): void
    {
        if (! $proposal->canRetry()) {
            throw new NotAllowed('Too much time has passed to retry safely. Check in the store whether the refund went through.');
        }

        $changed = RefundProposal::whereKey($proposal->id)->where('status', RefundStatus::Failed)
            ->update(['status' => RefundStatus::Approved, 'error' => null]);

        if ($changed === 1) {
            MakeRefund::dispatch($proposal->refresh());
        }
    }

    public function decline(RefundProposal $proposal, User $user): void
    {
        DB::transaction(function () use ($proposal, $user) {
            // An unconfirmed refund can be closed by hand once it is too old to retry.
            $from = $proposal->canRetry() ? [RefundStatus::Proposed] : [RefundStatus::Proposed, RefundStatus::Failed];
            $changed = RefundProposal::whereKey($proposal->id)->whereIn('status', $from)
                ->update(['status' => RefundStatus::Declined, 'decided_by' => $user->id]);

            if ($changed === 0) {
                throw new NotAllowed('Someone already decided on this refund.');
            }

            // The draft says a refund is being reviewed, which is no longer true.
            $proposal->ticket->update(['draft' => null, 'draft_problems' => null, 'status' => TicketStatus::Waiting]);
            $proposal->ticket->record('refund_declined', $user->name);
        });
    }

    /** @param array<string, int> $quantities */
    private function eligibleOrder(Ticket $ticket, string $number, array $quantities, RefundReason $reason): Order
    {
        $order = $this->orders->forCustomer($number, $ticket->email)
            ?? throw new NotAllowed('No order with that number was found for this customer\'s email address.');

        $violations = $this->policy->violations($order, $quantities, $reason);

        if ($violations !== []) {
            throw new NotAllowed(implode(' ', $violations));
        }

        return $order;
    }

    /**
     * @param  array<string, int>  $quantities
     * @return array<string, int>
     */
    private function byItemId(Order $order, array $quantities): array
    {
        $byId = [];

        foreach ($quantities as $sku => $quantity) {
            $byId[$order->item($sku)->id ?? $sku] = $quantity;
        }

        return $byId;
    }

    private function note(Ticket $ticket, RefundReason $reason): string
    {
        return "{$reason->label()}. Support ticket {$ticket->id}";
    }
}
