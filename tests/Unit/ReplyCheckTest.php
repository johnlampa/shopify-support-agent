<?php

namespace Tests\Unit;

use App\Services\ReplyCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReplyCheckTest extends TestCase
{
    private const FACTS = ['{"total":"$1,125.00","shipped":"December 4, 2026","tracking_number":"1ZF1002AA7716","tracking_url":"https://track.example/1ZF1002AA7716"}'];

    #[DataProvider('replies')]
    public function test_reply(string $reply, ?string $problem, bool $refunded = false): void
    {
        $problems = (new ReplyCheck)->problems($reply, self::FACTS, 'I paid $20 for it', $refunded);

        $problem === null
            ? $this->assertSame([], $problems)
            : $this->assertStringContainsString($problem, implode(' ', $problems));
    }

    /** @return array<string, array<int, mixed>> */
    public static function replies(): array
    {
        return [
            'known facts' => ['It shipped on December 4. Track it at https://track.example/1ZF1002AA7716. The total was $1,125.', null],
            'an amount the customer named' => ['You mentioned $20.', null],
            'made-up amount' => ['You will get $45.00 back.', '$45.00'],
            'made-up date' => ['It arrives December 9.', 'December 9'],
            'made-up tracking number' => ['Your number is 1ZF9999AA0000.', '1ZF9999AA0000'],
            'made-up link' => ['See https://fernwood.example/returns.', 'link'],
            'refund already made' => ["We've refunded your order.", 'already been made'],
            'refund promised' => ['You will receive a full refund.', 'promised'],
            'refund sent' => ['Your refund has been sent.', 'already been made'],
            'refund under review' => ['I have sent your refund request to a colleague to review.', null],
            'refund that really happened' => ['Your order has been refunded.', null, true],
        ];
    }
}
