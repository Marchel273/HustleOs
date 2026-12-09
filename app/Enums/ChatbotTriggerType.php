<?php

namespace App\Enums;

enum ChatbotTriggerType: string
{
    case Keyword = 'keyword';
    case Afk = 'afk';
    case All = 'all';

    /**
     * Get the human-readable Indonesian label for the trigger type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Keyword => 'Kata Kunci',
            self::Afk => 'Mode Fokus / AFK',
            self::All => 'Semua Chat Masuk',
        };
    }
}
