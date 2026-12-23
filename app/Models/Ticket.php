<?php

namespace App\Models;

use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property TicketStatus $status
 * @property string $source
 * @property string $name
 * @property string $email
 * @property ?string $order_number
 * @property ?array<string, mixed> $order_facts
 * @property ?string $draft
 * @property ?list<string> $draft_problems
 * @property ?string $handover_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Collection<int, Message> $messages
 * @property Collection<int, RefundProposal> $refunds
 * @property ?RefundProposal $latestRefund
 */
class Ticket extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => TicketStatus::class, 'order_facts' => 'array', 'draft_problems' => 'array'];
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /** @return HasMany<RefundProposal, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(RefundProposal::class);
    }

    /** @return HasOne<RefundProposal, $this> */
    public function latestRefund(): HasOne
    {
        return $this->hasOne(RefundProposal::class)->latestOfMany('id');
    }

    /** @return HasMany<TicketEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('id');
    }

    public function hasOpenRefund(): bool
    {
        return $this->refunds()->whereIn('status', [RefundStatus::Proposed, RefundStatus::Approved, RefundStatus::Failed])->exists();
    }

    /** @param array<string, mixed> $context */
    public function record(string $type, ?string $actor = null, array $context = []): void
    {
        $this->events()->create(['type' => $type, 'actor' => $actor, 'context' => $context ?: null]);
    }
}
