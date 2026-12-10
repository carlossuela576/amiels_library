<?php
declare(strict_types=1);

namespace App\Core;

/** Exact money handling using integer cents. Never use floats for balances. */
final class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }
        $s = is_string($amount) ? trim($amount) : number_format((float) $amount, 2, '.', '');
        if (!preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new \InvalidArgumentException("Invalid amount: $s");
        }
        $cents = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');
        return $m[1] === '-' ? -$cents : $cents;
    }

    public static function toDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);
        return $sign . intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(string|int|float|null $amount, bool $isCents = false): string
    {
        $cents = $isCents ? (int) $amount : self::toCents($amount);
        $symbol = (string) Settings::get('currency_symbol', '₱');
        $neg = $cents < 0;
        $str = number_format(abs($cents) / 100, 2);
        return ($neg ? '-' : '') . $symbol . $str;
    }
}
