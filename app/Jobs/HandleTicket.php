<?php

namespace App\Jobs;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\SupportDesk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class HandleTicket implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [10, 45];

    public function __construct(public Ticket $ticket)
    {
        // Model calls can be slow, and approved refunds should not wait behind them.
        $this->onQueue('ai');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->ticket->id))->releaseAfter(15)->expireAfter(150)];
    }

    public function handle(SupportDesk $desk): void
    {
        $desk->handle($this->ticket);
    }

    public function failed(?Throwable $e): void
    {
        $ticket = $this->ticket->fresh();

        if ($ticket?->status === TicketStatus::New) {
            app(SupportDesk::class)->giveToPerson($ticket, 'The AI service did not respond.');
        }
    }
}
