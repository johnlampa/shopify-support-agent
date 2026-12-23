<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Exceptions\NotAllowed;
use App\Models\Ticket;
use App\Models\WorkflowError;
use App\Services\Metrics;
use App\Services\Outbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request, Metrics $metrics): View
    {
        $view = $request->query('view') === 'all' ? 'all' : 'waiting';

        return view('tickets.index', [
            'tickets' => Ticket::with(['latestRefund', 'messages'])
                ->when($view === 'waiting', fn ($q) => $q->where('status', TicketStatus::Waiting)->oldest('updated_at'), fn ($q) => $q->latest('id'))
                ->paginate(25)
                ->withQueryString(),
            'view' => $view,
            'metrics' => $metrics->since(now()->subDays(30)),
            'workflowErrors' => WorkflowError::where('created_at', '>=', now()->subDay())->latest()->limit(5)->get(),
        ]);
    }

    public function show(Ticket $ticket): View
    {
        return view('tickets.show', ['ticket' => $ticket->load(['messages', 'latestRefund.decider', 'events'])]);
    }

    public function reply(Request $request, Ticket $ticket, Outbox $outbox): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'answering' => ['required', 'integer'],
        ], ['body.required' => 'Write a reply first.']);

        try {
            $outbox->send($ticket, $data['body'], $request->user(), (int) $data['answering']);
        } catch (NotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('tickets.index')->with('status', 'Reply sent.');
    }
}
