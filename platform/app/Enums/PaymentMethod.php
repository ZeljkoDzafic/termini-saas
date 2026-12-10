<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — payments.method CHECK constraint.
enum PaymentMethod: string
{
    case Card = 'card';
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Insurance = 'insurance';
    // Digitalni novcanik (Skrill) — Monri je karticni gateway pa je 'card', ali novcanik pod
    // 'card' bio bi netacna finansijska klasifikacija (migracija 0001_01_01_000016).
    case Wallet = 'wallet';
    // Iskoristenje poklon bona / termina iz paketa (T-09): placanje na racunu bez novca u kasi;
    // prihod se priznaje pri iskoristenju (migracija 0001_01_01_000043).
    case Voucher = 'voucher';
    case Package = 'package';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
