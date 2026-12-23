<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ticket_id
 * @property bool $from_customer
 * @property string $author
 * @property string $body
 * @property ?Carbon $sent_at
 * @property ?string $error
 * @property Carbon $created_at
 * @property Ticket $ticket
 */
class Message extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_customer' => 'boolean', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
