<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $workflow
 * @property ?string $node
 * @property string $message
 * @property ?string $execution_id
 * @property Carbon $created_at
 */
class WorkflowError extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}
