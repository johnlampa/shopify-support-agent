<?php

namespace App\Support;

/** Amounts are integer cents. Shopify sends and expects decimal strings. */
class Money
{
    public static function fromDecimal(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', trim($amount), 2), 2, '');

        return (int) ($whole.str_pad(substr($fraction, 0, 2), 2, '0'));
    }

    public static function toDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function format(int $cents, string $currency = 'USD'): string
    {
        return ($currency === 'USD' ? '$' : $currency.' ').number_format($cents / 100, 2);
    }
}
