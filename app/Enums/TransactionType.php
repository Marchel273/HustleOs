<?php

namespace App\Enums;

enum TransactionType: string
{
    case Expense = 'expense';
    case Income = 'income';
    case Wishlist = 'wishlist';

    /**
     * Get the human-readable Indonesian label for the transaction type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Expense => 'Pengeluaran',
            self::Income => 'Pemasukan',
            self::Wishlist => 'Wishlist (Tahan 48 Jam)',
        };
    }
}
