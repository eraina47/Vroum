<?php

declare(strict_types=1);

namespace Vroum\Support;

final class Money
{
    /** Montant entier en Ariary, par exemple « 120 000 Ar ». */
    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', ' ') . ' Ar';
    }
}
