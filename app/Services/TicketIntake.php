<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Jobs\HandleTicket;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class TicketIntake
{
    /** @param array{name: string, email: string, order_number?: ?string, message: string, source: string, idempotency_key: string} $data */
    public function receive(array $data): Ticket
    {
        $existing = Message::where('idempotency_key', $data['idempotency_key'])->first();

        if ($existing !== null) {
            return $existing->ticket;
        }

        $number = filled($data['order_number'] ?? null) ? '#'.ltrim(trim($data['order_number']), '# ') : null;

        $ticket = DB::transaction(function () use ($data, $number) {
            $email = strtolower(trim($data['email']));

            // A second message about the same order continues the conversation.
            $ticket = Ticket::where('email', $email)
                ->where('order_number', $number)
                ->where('updated_at', '>=', now()->subDays(14))
                ->latest('id')
                ->first()
                ?? Ticket::create([
                    'status' => TicketStatus::New,
                    'source' => $data['source'],
                    'name' => $data['name'],
                    'email' => $email,
                    'order_number' => $number,
                ]);

            $ticket->messages()->create([
                'from_customer' => true,
                'author' => $ticket->name,
                'body' => $data['message'],
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $ticket->update(['status' => TicketStatus::New, 'draft' => null, 'draft_problems' => null, 'handover_reason' => null]);
            $ticket->record($ticket->wasRecentlyCreated ? 'received' : 'customer_replied');

            return $ticket;
        });

        HandleTicket::dispatch($ticket);

        return $ticket;
    }
}
