<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Tunai = 'tunai';
    case Qris = 'qris';
    case Transfer = 'transfer';
    case Edc = 'edc';

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::Qris => 'QRIS',
            self::Transfer => 'Transfer Bank',
            self::Edc => 'Kartu Debit / EDC',
        };
    }
}
