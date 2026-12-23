<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Models\AiRun;
use App\Models\RefundProposal;
use App\Models\Ticket;
use Carbon\CarbonInterface;

class Metrics
{
    /** @return array<string, int|float> */
    public function since(CarbonInterface $from): array
    {
        return [
            'received' => Ticket::where('created_at', '>=', $from)->count(),
            'waiting' => Ticket::where('status', TicketStatus::Waiting)->count(),
            'answered' => Ticket::where('created_at', '>=', $from)->where('status', TicketStatus::Answered)->count(),
            'refunds_to_approve' => RefundProposal::whereIn('status', [RefundStatus::Proposed, RefundStatus::Failed])->count(),
            'refunded' => (int) RefundProposal::where('status', RefundStatus::Refunded)->where('updated_at', '>=', $from)->sum('amount'),
            'ai_cost' => round((float) AiRun::where('created_at', '>=', $from)->sum('cost'), 4),
        ];
    }
}
