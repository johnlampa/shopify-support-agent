<?php

namespace App\Enums;

enum TicketStatus: string
{
    case New = 'new';
    case Waiting = 'waiting';
    case Answered = 'answered';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Working on it',
            self::Waiting => 'Needs a person',
            self::Answered => 'Answered',
        };
    }
}
