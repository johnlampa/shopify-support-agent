@use('App\Support\Money')
<x-layout title="Tickets">
    <div class="heading">
        <h1>Support tickets</h1>
        <nav class="tabs" aria-label="Filter tickets">
            <a href="{{ route('tickets.index') }}" @if ($view === 'waiting') aria-current="page" @endif>Needs a person</a>
            <a href="{{ route('tickets.index', ['view' => 'all']) }}" @if ($view === 'all') aria-current="page" @endif>All</a>
        </nav>
    </div>

    <dl class="stats">
        <div><dt>Received, last 30 days</dt><dd>{{ $metrics['received'] }}</dd></div>
        <div><dt>Needs a person</dt><dd>{{ $metrics['waiting'] }}</dd></div>
        <div><dt>Refunds to approve</dt><dd>{{ $metrics['refunds_to_approve'] }}</dd></div>
        <div><dt>Refunded</dt><dd>{{ Money::format($metrics['refunded']) }}</dd></div>
    </dl>

    @if ($workflowErrors->isNotEmpty())
        <section class="notice bad">
            <strong>Workflow errors in the last 24 hours</strong>
            <ul>@foreach ($workflowErrors as $error)<li>{{ $error->workflow }}{{ $error->node ? ' / '.$error->node : '' }}: {{ $error->message }}</li>@endforeach</ul>
        </section>
    @endif

    @if ($tickets->isEmpty())
        <p class="panel empty">{{ $view === 'waiting' ? 'Nobody is waiting.' : 'No tickets yet. Send one through the contact form.' }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Customer</th><th>Message</th><th>Next step</th><th>Last update</th></tr></thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td class="lead">
                                <a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->name }}</a>
                                <span class="muted">{{ $ticket->order_number ?? 'No order number' }}</span>
                            </td>
                            <td>{{ Str::limit($ticket->messages->where('from_customer', true)->last()?->body, 110) }}</td>
                            <td class="nowrap">
                                @if ($ticket->status->value !== 'waiting')
                                    <span class="muted">{{ $ticket->status->label() }}</span>
                                @elseif (in_array($ticket->latestRefund?->status->value, ['proposed', 'failed'], true))
                                    <span class="tag urgent">Approve {{ Money::format($ticket->latestRefund->amount, $ticket->latestRefund->currency) }}</span>
                                @elseif ($ticket->handover_reason)
                                    <span class="tag warm">Handed over</span>
                                @else
                                    <span class="tag">Check reply</span>
                                @endif
                            </td>
                            <td class="nowrap">{{ $ticket->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pager :page="$tickets" />
    @endif
</x-layout>
