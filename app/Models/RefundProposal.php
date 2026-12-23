<?php

namespace App\Models;

use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ticket_id
 * @property string $order_number
 * @property array<string, int> $quantities
 * @property RefundReason $reason
 * @property int $amount
 * @property string $currency
 * @property RefundStatus $status
 * @property ?int $decided_by
 * @property ?array<string, mixed> $request
 * @property ?string $request_key
 * @property ?string $store_refund_id
 * @property ?string $error
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Ticket $ticket
 * @property ?User $decider
 */
class RefundProposal extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantities' => 'array', 'request' => 'array', 'reason' => RefundReason::class, 'status' => RefundStatus::class, 'amount' => 'integer'];
    }

    /** Stores forget idempotency keys eventually, so an old request is not safe to repeat. */
    public function canRetry(): bool
    {
        return $this->status === RefundStatus::Failed && $this->updated_at->gt(now()->subDay());
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
