<?php

namespace App\Services;

use App\Ai\Agents\SupportAgent;
use App\Ai\TicketContext;
use App\Enums\TicketStatus;
use App\Models\AiRun;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SupportDesk
{
    public function __construct(
        private ReplyCheck $check,
        private OrderLookup $orders,
        private Outbox $outbox,
    ) {}

    public function handle(Ticket $ticket): void
    {
        $messages = $ticket->messages()->get();
        $latest = $messages->last();

        if ($ticket->status !== TicketStatus::New || $latest === null) {
            return;
        }

        if (! config('support.ai.enabled')) {
            $this->giveToPerson($ticket, 'AI is turned off.');

            return;
        }

        $context = new TicketContext($ticket);
        $reply = $this->ask($context, $messages->all());
        $problems = $reply === ''
            ? ['The agent did not write a reply.']
            : $this->check->problems($reply, $context->facts, $messages->pluck('body')->implode("\n"), $this->hasRefund($ticket));

        $sendNow = DB::transaction(function () use ($ticket, $latest, $context, $reply, $problems) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            // The customer wrote again while the agent was working. The next job answers both messages.
            if ($ticket->messages()->max('id') !== $latest->id) {
                return false;
            }

            $ticket->update([
                'status' => TicketStatus::Waiting,
                'draft' => $reply ?: null,
                'draft_problems' => $problems ?: null,
                'handover_reason' => $context->handover,
            ]);
            $ticket->record('drafted', context: array_filter([
                'refund' => $context->proposal?->id,
                'reason' => $context->handover,
            ]));

            return $this->canSendAlone($context, $problems, $ticket);
        });

        if ($sendNow) {
            $this->outbox->send($ticket->refresh(), $reply, null);
        }
    }

    public function giveToPerson(Ticket $ticket, string $reason): void
    {
        $order = $ticket->order_number === null ? null : rescue(fn () => $this->orders->forCustomer($ticket->order_number, $ticket->email));

        $ticket->update([
            'status' => TicketStatus::Waiting,
            'draft' => null,
            'draft_problems' => null,
            'handover_reason' => $reason,
            'order_facts' => $order?->facts(),
        ]);
        $ticket->record('handed_over', context: ['reason' => $reason]);
    }

    /** @param list<string> $problems */
    private function canSendAlone(TicketContext $context, array $problems, Ticket $ticket): bool
    {
        return config('support.auto_reply')
            && $context->foundOrder
            && $context->proposal === null
            && $context->handover === null
            && $problems === []
            && ! $ticket->hasOpenRefund();
    }

    private function hasRefund(Ticket $ticket): bool
    {
        return ($ticket->order_facts['already_refunded'] ?? '$0.00') !== '$0.00';
    }

    /** @param array<int, Message> $messages */
    private function ask(TicketContext $context, array $messages): string
    {
        $config = config('support.ai');
        $startedAt = hrtime(true);
        $run = new AiRun(['ticket_id' => $context->ticket->id, 'provider' => $config['provider'], 'model' => $config['model']]);

        try {
            $response = (new SupportAgent($context))->prompt(
                $this->prompt($context->ticket, $messages),
                provider: $config['provider'],
                model: $config['model'],
                timeout: $config['timeout'],
            );
            $run->fill([
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
                'cost' => ($response->usage->inputTokens * $config['input_price']
                    + $response->usage->outputTokens * $config['output_price']) / 1_000_000,
            ]);

            return trim($response->text);
        } catch (Throwable $e) {
            $run->error = Str::limit($e->getMessage(), 490);

            throw $e;
        } finally {
            $run->latency_ms = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $run->save();
        }
    }

    /** @param array<int, Message> $messages */
    private function prompt(Ticket $ticket, array $messages): string
    {
        $lines = ['Customer first name: '.Str::before($ticket->name, ' '), 'Order number given: '.($ticket->order_number ?? 'none')];

        foreach (array_slice($messages, -6) as $message) {
            $tag = $message->from_customer ? 'message' : 'our_reply';
            $body = preg_replace('/<\s*\/?\s*(message|our_reply)\s*>/i', '', $message->body);
            $lines[] = "<{$tag}>\n{$body}\n</{$tag}>";
        }

        return implode("\n", $lines);
    }
}
