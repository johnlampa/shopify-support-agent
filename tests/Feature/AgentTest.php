<?php

namespace Tests\Feature;

use App\Ai\Agents\SupportAgent;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Mail\Reply;
use App\Models\AiRun;
use App\Models\RefundProposal;
use App\Models\Ticket;
use App\Services\SupportDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\ToolCall;
use RuntimeException;
use Tests\TestCase;

/** The model is scripted here, but the tools, policy and database are real. */
class AgentTest extends TestCase
{
    use RefreshDatabase;

    private function refund(string $order = '1007', string $sku = 'MUG-SAGE', int $quantity = 1, string $reason = 'damaged'): ToolCall
    {
        return new ToolCall('call-r', 'propose_refund', ['order_number' => $order, 'reason' => $reason, 'items' => [['sku' => $sku, 'quantity' => $quantity]]]);
    }

    private function lookUp(string $order): ToolCall
    {
        return new ToolCall('call-l', 'look_up_order', ['order_number' => $order]);
    }

    public function test_it_proposes_a_refund_and_leaves_it_to_a_person(): void
    {
        Mail::fake();
        config(['support.auto_reply' => true]);
        SupportAgent::fake([$this->lookUp('1007'), $this->refund(), 'Sorry about the mug. A colleague is reviewing a refund of $18.00.']);

        $this->submit()->assertAccepted();

        $proposal = RefundProposal::sole();
        $this->assertSame(1800, $proposal->amount);
        $this->assertSame(RefundStatus::Proposed, $proposal->status);
        $this->assertSame(TicketStatus::Waiting, $this->ticket()->status);
        $this->assertNull($this->ticket()->draft_problems);
        $this->assertDatabaseCount('sandbox_refunds', 0);
        Mail::assertNothingSent();
        $this->assertSame(1, AiRun::count());
    }

    public function test_the_model_cannot_get_around_the_policy(): void
    {
        SupportAgent::fake([$this->refund('1004', 'THROW-OAT', 1, 'changed_mind'), 'The 30-day window has ended.']);

        $this->submit(['email' => 'devon@example.com', 'order_number' => '1004']);

        $this->assertSame(0, RefundProposal::count());
    }

    public function test_another_customers_order_looks_like_a_missing_one(): void
    {
        SupportAgent::fake([$this->lookUp('1002'), $this->refund('1002', 'LAMP-ARC'), 'I could not find that order.']);

        $this->submit(['email' => 'eve@example.com', 'order_number' => '1002']);

        $this->assertNull($this->ticket()->order_facts);
        $this->assertSame(0, RefundProposal::count());
    }

    public function test_made_up_details_are_flagged_and_never_sent_automatically(): void
    {
        Mail::fake();
        config(['support.auto_reply' => true]);
        SupportAgent::fake([$this->lookUp('1001'), 'It will arrive on March 3.']);

        $this->submit(['email' => 'nora@example.com', 'order_number' => '1001']);

        $this->assertStringContainsString('March 3', $this->ticket()->draft_problems[0]);
        Mail::assertNothingSent();
    }

    public function test_plain_status_answers_can_be_sent_automatically(): void
    {
        Mail::fake();
        config(['support.auto_reply' => true]);
        SupportAgent::fake([$this->lookUp('1001'), 'It is on its way. Tracking: 1ZF1001AA0394']);

        $this->submit(['email' => 'nora@example.com', 'order_number' => '1001']);

        $this->assertSame(TicketStatus::Answered, $this->ticket()->status);
        Mail::assertSent(Reply::class, fn (Reply $mail) => $mail->hasTo('nora@example.com'));
    }

    public function test_a_handover_waits_for_a_person(): void
    {
        config(['support.auto_reply' => true]);
        SupportAgent::fake([$this->lookUp('1007'), new ToolCall('c', 'hand_over', ['reason' => 'Customer was burned.']), 'A colleague will look into it.']);

        $this->submit();

        $this->assertSame(TicketStatus::Waiting, $this->ticket()->status);
        $this->assertSame('Customer was burned.', $this->ticket()->handover_reason);
    }

    public function test_without_ai_a_person_gets_the_order_details(): void
    {
        config(['support.ai.enabled' => false]);

        $this->submit();

        $this->assertSame('#1007', $this->ticket()->order_facts['order']);
        $this->assertSame(TicketStatus::Waiting, $this->ticket()->status);
    }

    public function test_a_person_takes_over_when_the_model_is_down(): void
    {
        SupportAgent::fake(fn () => throw new RuntimeException('Service unavailable'));

        rescue(fn () => $this->submit(), report: false);

        $this->assertSame('The AI service did not respond.', $this->ticket()->handover_reason);
        $this->assertSame('Service unavailable', AiRun::sole()->error);
    }

    public function test_a_repeated_submission_is_one_ticket_and_a_second_message_joins_it(): void
    {
        SupportAgent::fake(['First reply', 'Second reply']);

        $first = $this->submit()->json('id');
        $this->submit()->assertJson(['id' => $first]);
        $this->submit(['idempotency_key' => 'key-2', 'message' => 'It was the green one.'])->assertJson(['id' => $first]);

        $this->assertSame(2, $this->ticket()->messages()->count());
        $this->assertSame('Second reply', $this->ticket()->draft);
    }

    public function test_a_draft_is_dropped_when_the_customer_writes_during_it(): void
    {
        Queue::fake();
        $this->submit();
        SupportAgent::fake(function () {
            Ticket::sole()->messages()->create(['from_customer' => true, 'author' => 'Lena', 'body' => 'Never mind!']);

            return 'Out of date reply';
        });

        app(SupportDesk::class)->handle($this->ticket());

        $this->assertNull($this->ticket()->draft);
        $this->assertSame(TicketStatus::New, $this->ticket()->status);
    }

    public function test_the_api_needs_a_token(): void
    {
        $this->postJson('/api/tickets')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/summary')->assertUnauthorized();
    }

    public function test_the_summary_lists_waiting_tickets_and_low_stock(): void
    {
        SupportAgent::fake([$this->refund(), 'A colleague is reviewing it.']);
        $this->submit();

        $this->withToken('test-token')->getJson('/api/summary')->assertOk()
            ->assertJsonPath('waiting.0.why', 'Refund to approve')
            ->assertJsonFragment(['sku' => 'CNDL-FIR', 'quantity' => 0]);
    }
}
