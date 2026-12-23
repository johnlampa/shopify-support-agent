@use('App\Support\Money')
@php($refund = $ticket->latestRefund)
@php($facts = $ticket->order_facts)
@php($open = in_array($refund?->status->value, ['proposed', 'approved', 'failed'], true))
<x-layout :title="$ticket->name">
    <p><a href="{{ route('tickets.index') }}">Back to tickets</a></p>
    <div class="heading">
        <h1>{{ $ticket->name }}</h1>
        <p>{{ $ticket->order_number ?? 'No order number' }} &nbsp; {{ $ticket->status->label() }}</p>
    </div>

    <div class="columns">
        <div>
            <section class="thread">
                @foreach ($ticket->messages as $message)
                    <article class="{{ $message->from_customer ? 'theirs' : 'ours' }}">
                        <p class="muted">{{ $message->author }}, {{ $message->created_at->format('M j, H:i') }}@if (! $message->from_customer && ! $message->sent_at) (not sent yet)@endif</p>
                        <div class="body">{{ $message->body }}</div>
                        @if ($message->error)<p class="field-error">Not delivered: {{ $message->error }}</p>@endif
                    </article>
                @endforeach
            </section>

            @if ($ticket->status->value === 'waiting' && ! $open)
                <section class="panel">
                    <h2>{{ $ticket->draft ? 'Check this reply' : 'Write a reply' }}</h2>
                    @if ($ticket->handover_reason)<p>{{ $ticket->handover_reason }}</p>@endif
                    @if ($ticket->draft_problems)
                        <ul class="plain">@foreach ($ticket->draft_problems as $problem)<li><span class="tag urgent">Check</span> {{ $problem }}</li>@endforeach</ul>
                    @endif
                    <form method="post" action="{{ route('tickets.reply', $ticket) }}">
                        @csrf
                        <input type="hidden" name="answering" value="{{ $ticket->messages->last()?->id }}">
                        <label>Email to {{ $ticket->email }} <textarea name="body" rows="11" required>{{ old('body', $ticket->draft) }}</textarea></label>
                        @error('body')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        <button class="primary">Send reply</button>
                    </form>
                </section>
            @endif
        </div>

        <aside>
            @if ($refund)
                <section class="panel">
                    <h2>
                        {{ match ($refund->status->value) {
                            'proposed' => 'Refund to approve',
                            'approved' => 'Refund in progress',
                            'refunded' => 'Refunded',
                            'declined' => 'Refund declined',
                            'failed' => 'Refund not confirmed',
                        } }}
                    </h2>
                    <p class="amount">{{ Money::format($refund->amount, $refund->currency) }}</p>
                    <ul class="plain">
                        @foreach ($refund->quantities as $sku => $quantity)
                            <li>{{ $quantity }} x {{ collect($facts['items'] ?? [])->firstWhere('sku', $sku)['title'] ?? $sku }}</li>
                        @endforeach
                    </ul>
                    <p>{{ $refund->reason->label() }}. Within policy when proposed.</p>
                    @if ($refund->error)<p class="field-error" role="alert">{{ $refund->error }}</p>@endif
                    @if ($refund->status->value === 'proposed')
                        <div class="actions">
                            <form method="post" action="{{ route('refunds.approve', $refund) }}">@csrf<button class="primary">Refund {{ Money::format($refund->amount, $refund->currency) }}</button></form>
                            <form method="post" action="{{ route('refunds.decline', $refund) }}">@csrf<button class="link">Decline</button></form>
                        </div>
                        <p class="muted">The customer gets a confirmation once the store accepts it.</p>
                    @elseif ($refund->status->value === 'failed')
                        @if ($refund->canRetry())
                            <form method="post" action="{{ route('refunds.retry', $refund) }}">@csrf<button class="primary">Try again</button></form>
                        @else
                            <p>Check in the store whether this refund went through, then close it here.</p>
                            <form method="post" action="{{ route('refunds.decline', $refund) }}">@csrf<button class="link">Close</button></form>
                        @endif
                    @elseif ($refund->decider)
                        <p class="muted">Decided by {{ $refund->decider->name }}</p>
                    @endif
                </section>
            @endif

            <section class="panel">
                <h2>Order {{ $facts['order'] ?? '' }}</h2>
                @if ($facts)
                    <dl class="facts">
                        <div><dt>Placed</dt><dd>{{ $facts['placed'] }}</dd></div>
                        <div><dt>Payment</dt><dd>{{ Str::ucfirst(Str::lower(str_replace('_', ' ', $facts['payment']))) }}</dd></div>
                        <div><dt>Total</dt><dd>{{ $facts['total'] }}</dd></div>
                        @foreach ($facts['shipments'] as $shipment)
                            <div><dt>{{ isset($shipment['delivered']) ? 'Delivered' : 'Shipped' }}</dt><dd>{{ $shipment['delivered'] ?? $shipment['shipped'] }}</dd></div>
                            @isset($shipment['tracking_number'])<div><dt>Tracking</dt><dd>{{ $shipment['tracking_number'] }}</dd></div>@endisset
                        @endforeach
                    </dl>
                    <ul class="plain">@foreach ($facts['items'] as $item)<li>{{ $item['quantity'] }} x {{ $item['title'] }} <span class="muted">{{ $item['price_each'] }}</span></li>@endforeach</ul>
                @else
                    <p class="muted">No order matches this number and email address.</p>
                @endif
            </section>

            <section class="panel">
                <h2>History</h2>
                <ol class="plain">
                    @foreach ($ticket->events as $event)
                        <li>{{ ucfirst(str_replace('_', ' ', $event->type)) }}{{ $event->actor ? ($event->actor === 'Automatic' ? ' automatically' : ' by '.$event->actor) : '' }} <span class="muted">{{ $event->created_at->format('M j, H:i') }}</span></li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
</x-layout>
