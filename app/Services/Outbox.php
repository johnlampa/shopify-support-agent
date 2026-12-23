<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\NotAllowed;
use App\Jobs\SendMessage;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Outbox
{
    public function send(Ticket $ticket, string $body, ?User $user, ?int $answering = null): void
    {
        $message = DB::transaction(function () use ($ticket, $body, $user, $answering) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($ticket->status !== TicketStatus::Waiting) {
                throw new NotAllowed('This ticket is not waiting for a reply.');
            }

            if ($answering !== null && $ticket->messages()->max('id') !== $answering) {
                throw new NotAllowed('The customer wrote again. Read the new message first.');
            }

            if ($ticket->hasOpenRefund()) {
                throw new NotAllowed('Approve or decline the refund first.');
            }

            $message = $ticket->messages()->create(['from_customer' => false, 'author' => $user->name ?? 'Automatic', 'body' => $body]);
            $ticket->update(['status' => TicketStatus::Answered, 'draft' => null, 'draft_problems' => null, 'handover_reason' => null]);
            $ticket->record('replied', $user->name ?? 'Automatic');

            return $message;
        });

        SendMessage::dispatch($message);
    }
}
