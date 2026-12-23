<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Refunded = 'refunded';
    case Declined = 'declined';
    case Failed = 'failed';
}
