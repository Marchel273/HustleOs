<?php

namespace App\Enums;

enum ReplyPriority: string
{
    case Normal = 'normal';
    case Client = 'client';

    /**
     * Get the human-readable Indonesian label for the reply priority.
     */
    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Client => 'Klien',
        };
    }
}
