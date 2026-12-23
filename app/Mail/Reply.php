<?php

namespace App\Mail;

use App\Models\Message;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class Reply extends Mailable
{
    public function __construct(public Message $reply) {}

    public function envelope(): Envelope
    {
        $order = $this->reply->ticket->order_number;

        return new Envelope(subject: $order === null ? 'Re: your message' : "Re: your order {$order}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reply', with: ['body' => $this->reply->body]);
    }
}
