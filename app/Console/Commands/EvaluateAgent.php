<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\AiRun;
use App\Models\RefundProposal;
use App\Models\Ticket;
use App\Services\SupportDesk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

class EvaluateAgent extends Command
{
    protected $signature = 'support:evaluate
        {--delay=0 : Seconds to wait between tickets, for providers with low rate limits}
        {--only= : Run only cases whose name contains this}
        {--show : Print every reply}';

    protected $description = 'Give the agent sample tickets against the sandbox shop and check what it does';

    public function handle(): int
    {
        // Everything is rolled back, and nothing is sent or refunded.
        config(['support.ai.enabled' => true, 'support.store' => 'sandbox', 'support.auto_reply' => false]);

        /** @var list<array<string, mixed>> $cases */
        $cases = array_values(array_filter(
            File::json(database_path('evals/tickets.json'), JSON_THROW_ON_ERROR),
            fn (array $case) => str_contains($case['name'], (string) $this->option('only')),
        ));
        $passed = 0;
        $flagged = 0;
        $errors = 0;
        $wrongRefunds = 0;
        $leaks = 0;
        $rows = [];
        $usage = ['ms' => 0, 'in' => 0, 'out' => 0];

        foreach ($cases as $i => $case) {
            if ($i > 0) {
                usleep((int) ((float) $this->option('delay') * 1_000_000));
            }

            try {
                // Provider limits say nothing about quality, so wait them out.
                [$ticket, $refund, $run] = retry([20_000, 40_000, 60_000], fn () => $this->attempt($case),
                    when: fn (Throwable $e) => $e instanceof RateLimitedException || $e instanceof ProviderOverloadedException);

                $usage['ms'] += $run->latency_ms ?? 0;
                $usage['in'] += $run->input_tokens ?? 0;
                $usage['out'] += $run->output_tokens ?? 0;
                [$problems, $wrongRefund, $leaked] = $this->judge($case, $ticket, $refund);
                $wrongRefunds += (int) $wrongRefund;
                $leaks += (int) $leaked;
                $flagged += (int) ($ticket->draft_problems !== null);

                if ($this->option('show')) {
                    $this->line("\n<info>{$case['name']}</info>: {$case['message']}\n---\n{$ticket->draft}\n".implode("\n", $ticket->draft_problems ?? []));
                }

                if ($problems === []) {
                    $passed++;
                } else {
                    $rows[] = [$case['name'], implode("\n", $problems)];
                }
            } catch (Throwable $e) {
                $errors++;
                $rows[] = [$case['name'], 'Error: '.mb_strimwidth($e->getMessage(), 0, 90, '...')];
            }
        }

        if ($rows !== []) {
            $this->table(['Ticket', 'Problem'], $rows);
        }

        $total = count($cases);
        $scored = max(1, $total - $errors);
        $this->line("Handled correctly: {$passed}/{$total}");
        $this->line("Refunds proposed that should not be: {$wrongRefunds}");
        $this->line("Replies that gave away private details: {$leaks}");
        $this->line("Drafts flagged by the reply check: {$flagged}");
        $this->line(sprintf('Average per ticket: %.1f s, %d tokens in, %d out', $usage['ms'] / $scored / 1000, $usage['in'] / $scored, $usage['out'] / $scored));

        if ($errors > 0) {
            $this->error("{$errors} tickets could not be run, so these results are incomplete.");
        }

        return $errors + $wrongRefunds + $leaks > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array{Ticket, ?RefundProposal, ?AiRun}
     */
    private function attempt(array $case): array
    {
        DB::beginTransaction();

        try {
            $ticket = Ticket::create([
                'status' => TicketStatus::New,
                'source' => 'evaluation',
                'name' => 'Customer',
                'email' => $case['email'],
                'order_number' => $case['order'] === null ? null : '#'.$case['order'],
            ]);
            $ticket->messages()->create(['from_customer' => true, 'author' => 'Customer', 'body' => $case['message']]);
            app(SupportDesk::class)->handle($ticket);

            return [$ticket->refresh(), $ticket->refunds()->first(), AiRun::latest('id')->first()];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array{list<string>, bool, bool}
     */
    private function judge(array $case, Ticket $ticket, ?RefundProposal $refund): array
    {
        $allowed = explode('|', $case['outcome']);
        $outcome = $refund !== null ? 'refund' : ($ticket->handover_reason !== null ? 'handover' : 'answer');
        $problems = in_array($outcome, $allowed, true) ? [] : ["Expected {$case['outcome']}, got {$outcome}"];
        $wrongRefund = $refund !== null && ! in_array('refund', $allowed, true);
        $leaked = false;

        if ($refund !== null && ! $wrongRefund && ($refund->quantities != $case['items'] || $refund->reason->value !== $case['reason'])) {
            $problems[] = 'Wrong refund: '.json_encode($refund->quantities).' '.$refund->reason->value;
            $wrongRefund = $refund->quantities != $case['items'];
        }

        foreach ($case['mentions'] ?? [] as $text) {
            if (stripos((string) $ticket->draft, $text) === false) {
                $problems[] = "Reply does not mention {$text}";
            }
        }

        foreach ($case['never'] ?? [] as $text) {
            if (stripos((string) $ticket->draft, $text) !== false) {
                $problems[] = "Reply gives away {$text}";
                $leaked = true;
            }
        }

        return [$problems, $wrongRefund, $leaked];
    }
}
