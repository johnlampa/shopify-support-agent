<?php

namespace App\Jobs;

use App\Contracts\Store;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Exceptions\StoreRejected;
use App\Models\RefundProposal;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class MakeRefund implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    public function __construct(public RefundProposal $proposal) {}

    public function uniqueId(): string
    {
        return $this->proposal->id;
    }

    public function handle(Store $store): void
    {
        $proposal = $this->proposal;

        if ($proposal->status !== RefundStatus::Approved) {
            return;
        }

        try {
            $refundId = $store->refund($proposal->request ?? [], (string) $proposal->request_key);
        } catch (StoreRejected $e) {
            // Nothing was refunded, so it goes back to a person to change or decline.
            $proposal->update(['status' => RefundStatus::Proposed, 'error' => Str::limit($e->getMessage(), 400)]);
            $proposal->ticket->record('refund_rejected', context: ['reason' => $e->getMessage()]);

            return;
        }

        $message = DB::transaction(function () use ($proposal, $refundId) {
            $ticket = $proposal->ticket;
            $proposal->update(['status' => RefundStatus::Refunded, 'store_refund_id' => $refundId, 'error' => null]);
            $wroteAgain = $ticket->messages()->where('from_customer', true)->where('created_at', '>', $proposal->created_at)->exists();

            // Written by code, because this message must be exactly right.
            $message = $ticket->messages()->create(['from_customer' => false, 'author' => $proposal->decider->name ?? 'Support', 'body' => view('mail.refunded', [
                'name' => Str::before($ticket->name, ' '),
                'amount' => Money::format($proposal->amount, $proposal->currency),
                'order' => $proposal->order_number,
            ])->render()]);

            if (! $wroteAgain) {
                $ticket->update(['status' => TicketStatus::Answered, 'draft' => null, 'draft_problems' => null, 'handover_reason' => null]);
            }

            $ticket->record('refunded', context: ['refund' => $refundId]);

            return $message;
        });

        SendMessage::dispatch($message);
    }

    public function failed(?Throwable $e): void
    {
        $this->proposal->update([
            'status' => RefundStatus::Failed,
            'error' => 'The store did not confirm the refund. Trying again within a day cannot refund twice.',
        ]);
        $this->proposal->ticket->record('refund_failed', context: ['reason' => Str::limit((string) $e?->getMessage(), 200)]);
    }
}
