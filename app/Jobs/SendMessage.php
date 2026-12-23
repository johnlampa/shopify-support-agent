<?php

namespace App\Jobs;

use App\Enums\TicketStatus;
use App\Mail\Reply;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendMessage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 30;

    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public Message $message) {}

    public function uniqueId(): string
    {
        return (string) $this->message->id;
    }

    public function handle(): void
    {
        if ($this->message->sent_at !== null) {
            return;
        }

        Mail::to($this->message->ticket->email)->send(new Reply($this->message));
        $this->message->update(['sent_at' => now(), 'error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        $this->message->update(['error' => Str::limit((string) $e?->getMessage(), 400)]);
        $this->message->ticket->update(['status' => TicketStatus::Waiting, 'handover_reason' => 'The last reply could not be emailed.']);
    }
}
