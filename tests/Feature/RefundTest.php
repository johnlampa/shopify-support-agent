<?php

namespace Tests\Feature;

use App\Contracts\Store;
use App\Data\Order;
use App\Data\PreparedRefund;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Exceptions\StoreRejected;
use App\Jobs\MakeRefund;
use App\Mail\Reply;
use App\Models\RefundProposal;
use App\Models\Ticket;
use App\Services\RefundDesk;
use App\Services\Stores\SandboxStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function propose(): RefundProposal
    {
        $ticket = Ticket::create(['status' => TicketStatus::Waiting, 'source' => 'test', 'name' => 'Lena Ortiz', 'email' => 'lena@example.com', 'order_number' => '#1007', 'draft' => 'Under review.']);
        $ticket->messages()->create(['from_customer' => true, 'author' => 'Lena', 'body' => 'Broken mug']);

        return app(RefundDesk::class)->propose($ticket, '1007', ['MUG-SAGE' => 1], RefundReason::Damaged);
    }

    public function test_approval_refunds_once_and_confirms_it(): void
    {
        $refund = $this->propose();
        $user = $this->user();

        $this->actingAs($user)->post(route('refunds.approve', $refund))->assertSessionHas('status');
        $this->actingAs($user)->post(route('refunds.approve', $refund))->assertSessionHas('error');

        $this->assertDatabaseCount('sandbox_refunds', 1);
        $this->assertSame(RefundStatus::Refunded, $refund->refresh()->status);
        $this->assertSame(TicketStatus::Answered, $this->ticket()->status);
        Mail::assertSent(Reply::class, 1);
        $this->assertStringContainsString('We have refunded $18.00', $this->ticket()->messages->last()->body);
    }

    public function test_someone_needs_a_high_enough_limit(): void
    {
        $refund = $this->propose();

        $this->actingAs($this->user(1799))->post(route('refunds.approve', $refund))->assertSessionHas('error');

        $this->assertSame(RefundStatus::Proposed, $refund->refresh()->status);
    }

    public function test_the_policy_is_checked_again_at_approval(): void
    {
        $refund = $this->propose();
        $this->travel(61)->days();
        $this->store()->refund(['orderId' => '#1007', 'quantities' => ['MUG-SAGE' => 6], 'amount' => 10800], 'made-in-the-store');

        $this->actingAs($this->user())->post(route('refunds.approve', $refund))->assertSessionHas('error');

        $this->assertDatabaseCount('sandbox_refunds', 1);
    }

    public function test_a_changed_amount_needs_a_second_look(): void
    {
        $refund = $this->propose();
        $this->app->instance(Store::class, new class extends SandboxStore
        {
            public function prepareRefund(Order $order, array $quantities, string $note): PreparedRefund
            {
                return new PreparedRefund(1500, 'USD', []);
            }
        });

        $this->actingAs($this->user())->post(route('refunds.approve', $refund))->assertSessionHas('error');

        $this->assertSame(1500, $refund->refresh()->amount);
        $this->assertSame(RefundStatus::Proposed, $refund->status);
    }

    public function test_a_lost_response_can_be_retried_without_refunding_twice(): void
    {
        $refund = $this->propose();
        $this->app->instance(Store::class, new class extends SandboxStore
        {
            public bool $down = true;

            public function refund(array $input, string $key): string
            {
                $id = parent::refund($input, $key);

                return $this->down ? throw new RuntimeException('Timed out after the store had acted') : $id;
            }
        });

        rescue(fn () => $this->actingAs($this->user())->post(route('refunds.approve', $refund)), report: false);
        $this->assertSame(RefundStatus::Failed, $refund->refresh()->status);
        Mail::assertNothingSent();

        $this->store()->down = false;
        $this->post(route('refunds.retry', $refund))->assertSessionHas('status');

        $this->assertDatabaseCount('sandbox_refunds', 1);
        $this->assertSame(RefundStatus::Refunded, $refund->refresh()->status);
        Mail::assertSent(Reply::class, 1);
    }

    public function test_an_old_unconfirmed_refund_cannot_be_retried_but_can_be_closed(): void
    {
        $refund = $this->propose();
        $refund->update(['status' => RefundStatus::Failed]);
        $this->actingAs($this->user());

        $this->post(route('refunds.decline', $refund))->assertSessionHas('error');
        $this->travel(2)->days();
        $this->post(route('refunds.retry', $refund))->assertSessionHas('error');
        $this->post(route('refunds.decline', $refund))->assertSessionHas('status');

        $this->assertDatabaseCount('sandbox_refunds', 0);
    }

    public function test_a_refusal_from_the_store_goes_back_to_a_person(): void
    {
        $refund = $this->propose();
        $this->app->instance(Store::class, new class extends SandboxStore
        {
            public function refund(array $input, string $key): string
            {
                throw new StoreRejected('The payment is too old to refund.');
            }
        });

        $this->actingAs($this->user())->post(route('refunds.approve', $refund));

        $this->assertSame('The payment is too old to refund.', $refund->refresh()->error);
        $this->assertSame(RefundStatus::Proposed, $refund->status);
        Mail::assertNothingSent();
    }

    public function test_declining_drops_the_draft_that_mentioned_it(): void
    {
        $refund = $this->propose();
        $reply = ['body' => 'Sorry, no.', 'answering' => $refund->ticket->messages->last()->id];
        $this->actingAs($this->user());

        $this->post(route('tickets.reply', $refund->ticket), $reply)->assertSessionHas('error');
        $this->post(route('refunds.decline', $refund))->assertSessionHas('status');
        $this->assertNull($this->ticket()->draft);
        $this->post(route('tickets.reply', $refund->ticket), $reply)->assertSessionHas('status');

        Mail::assertSent(Reply::class, 1);
    }

    public function test_one_order_has_one_open_refund(): void
    {
        $refund = $this->propose();
        $again = app(RefundDesk::class)->propose($refund->ticket, '1007', ['MUG-SAGE' => 1], RefundReason::Damaged);

        $this->assertTrue($again->is($refund));
        $this->expectExceptionMessage('already being reviewed');
        app(RefundDesk::class)->propose($refund->ticket, '1007', ['MUG-SAGE' => 2], RefundReason::Damaged);
    }

    public function test_a_job_that_runs_twice_refunds_once(): void
    {
        Queue::fake();
        $refund = $this->propose();
        app(RefundDesk::class)->approve($refund, $this->user());

        (new MakeRefund($refund->fresh()))->handle($this->store());
        (new MakeRefund($refund->fresh()))->handle($this->store());

        $this->assertDatabaseCount('sandbox_refunds', 1);
        $this->assertSame(2, $this->ticket()->messages()->count());
    }

    public function test_a_reply_is_refused_when_the_customer_wrote_again(): void
    {
        $refund = $this->propose();
        app(RefundDesk::class)->decline($refund, $this->user());
        $old = $this->ticket()->messages->last()->id;
        $this->ticket()->messages()->create(['from_customer' => true, 'author' => 'Lena', 'body' => 'Wait']);

        $this->actingAs($this->user())->post(route('tickets.reply', $refund->ticket), ['body' => 'Hi', 'answering' => $old])->assertSessionHas('error');

        Mail::assertNothingSent();
    }

    public function test_pages_need_a_login_and_show_the_refund(): void
    {
        $refund = $this->propose();
        $this->get(route('tickets.show', $refund->ticket))->assertRedirect(route('login'));

        $this->actingAs($this->user());
        $this->get(route('tickets.index'))->assertOk()->assertSee('Approve $18.00');
        $this->get(route('tickets.show', $refund->ticket))->assertOk()->assertSee('Refund $18.00')->assertDontSee('Send reply');
    }
}
