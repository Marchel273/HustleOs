<?php

namespace App\Enums;

enum BudgetCycleStatus: string
{
    case Active = 'active';
    case Completed = 'completed';

    /**
     * Get the human-readable Indonesian label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Completed => 'Selesai',
        };
    }
}
