<?php

namespace App\Data;

final readonly class PreparedRefund
{
    /** @param array<string, mixed> $input exactly what will be sent to the store, so a retry repeats it unchanged */
    public function __construct(
        public int $amount,
        public string $currency,
        public array $input,
    ) {}
}
