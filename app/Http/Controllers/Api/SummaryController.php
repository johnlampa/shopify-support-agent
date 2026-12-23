<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Store;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\WorkflowError;
use App\Services\Metrics;
use Illuminate\Http\JsonResponse;

class SummaryController extends Controller
{
    public function __invoke(Metrics $metrics, Store $store): JsonResponse
    {
        $since = now()->subDay();

        return response()->json([
            'metrics' => $metrics->since($since),
            'workflow_errors' => WorkflowError::where('created_at', '>=', $since)->count(),
            // A store outage should not stop the rest of the report.
            'low_stock' => rescue(fn () => $store->lowStock(config('support.low_stock'))),
            'waiting' => Ticket::with('latestRefund')->where('status', TicketStatus::Waiting)->oldest('updated_at')->limit(25)->get()
                ->map(fn (Ticket $ticket) => [
                    'name' => $ticket->name,
                    'order' => $ticket->order_number,
                    'why' => $ticket->hasOpenRefund() ? 'Refund to approve' : ($ticket->handover_reason ?? 'Reply to check'),
                    'since' => $ticket->updated_at->toIso8601String(),
                    // n8n calls us by an internal hostname that staff cannot open.
                    'url' => rtrim(config('app.url'), '/').route('tickets.show', $ticket, false),
                ]),
        ]);
    }
}
