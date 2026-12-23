<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $type
 * @property ?string $actor
 * @property ?array<string, mixed> $context
 * @property Carbon $created_at
 */
class TicketEvent extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }
}
