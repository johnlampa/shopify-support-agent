<?php

namespace App\Services;

/** Looks for things a reply must not say: numbers no tool returned, and refunds that have not happened. */
class ReplyCheck
{
    private const DETAILS = [
        'amount' => '/[$€£]\s?\d[\d,]*(?:\.\d{2})?/u',
        'link' => '/https?:\/\/[^\s)>\]]+/i',
        'date' => '/\b(?:January|February|March|April|May|June|July|August|September|October|November|December) \d{1,2}\b/',
        'reference' => '/\b(?=[A-Z0-9]*\d)[A-Z0-9]{9,}\b/',
    ];

    private const REFUND_DONE = '/\b(?:been (?:refunded|issued|processed)|refund (?:is|was|has been) (?:complete|completed|approved|issued|processed|sent)|(?:I|we)(?:\'ve| have)? (?:refunded|issued|processed|approved)|will (?:be refunded|receive (?:a|your|the) (?:full )?refund))\b/i';

    /**
     * @param  list<string>  $facts
     * @return list<string>
     */
    public function problems(string $reply, array $facts, string $customerMessage, bool $alreadyRefunded): array
    {
        $known = $this->plain(implode("\n", $facts)."\n".$customerMessage);
        $problems = [];

        foreach (self::DETAILS as $kind => $pattern) {
            preg_match_all($pattern, $reply, $found);

            foreach (array_unique($found[0]) as $detail) {
                if (! str_contains($known, $this->plain(rtrim($detail, '.,')))) {
                    $problems[] = "Mentions a {$kind} we can't confirm: {$detail}";
                }
            }
        }

        if (! $alreadyRefunded && preg_match(self::REFUND_DONE, $reply) && stripos($reply, 'refund') !== false) {
            $problems[] = 'Sounds like a refund has already been made or promised.';
        }

        return $problems;
    }

    private function plain(string $text): string
    {
        return strtolower((string) preg_replace(['/[$€£]\s?/u', '/(?<=\d),(?=\d)/', '/\.00\b/'], ['$', '', ''], $text));
    }
}
