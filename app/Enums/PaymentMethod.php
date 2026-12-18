<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cod = 'cod';
    case Cash = 'cash'; // walk-in / counter payment, admin wizard only
    case Gcash = 'gcash';
    case BankTransfer = 'bank_transfer';
    case Online = 'online'; // reserved for a future payment gateway

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'Cash on Delivery',
            self::Cash => 'Cash',
            self::Gcash => 'GCash',
            self::BankTransfer => 'Bank Transfer',
            self::Online => 'Online Payment',
        };
    }

    public function requiresProof(): bool
    {
        return match ($this) {
            self::Cod, self::Cash => false,
            self::Gcash, self::BankTransfer, self::Online => true,
        };
    }
}
