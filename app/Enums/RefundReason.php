<?php

namespace App\Enums;

enum RefundReason: string
{
    case Damaged = 'damaged';
    case WrongItem = 'wrong_item';
    case NotReceived = 'not_received';
    case ChangedMind = 'changed_mind';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
