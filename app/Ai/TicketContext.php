<?php

namespace App\Ai;

use App\Models\RefundProposal;
use App\Models\Ticket;

/** What happened while the agent worked on one ticket. Tools write to it and the reply is checked against it. */
class TicketContext
{
    /** @var list<string> everything the tools told the model */
    public array $facts = [];

    public ?RefundProposal $proposal = null;

    public ?string $handover = null;

    public bool $foundOrder = false;

    public function __construct(public readonly Ticket $ticket) {}

    /** @param array<string, mixed>|string $fact */
    public function tell(array|string $fact): string
    {
        return $this->facts[] = is_string($fact) ? $fact : (string) json_encode($fact, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
