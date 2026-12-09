<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['bot_enabled', 'afk_mode', 'ignore_groups', 'cooldown_minutes'])]
class ChatbotSetting extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_enabled' => 'boolean',
            'afk_mode' => 'boolean',
            'ignore_groups' => 'boolean',
            'cooldown_minutes' => 'integer',
        ];
    }

    /**
     * Retrieve or initialize the singleton chatbot settings record.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate(
            [],
            [
                'bot_enabled' => false,
                'afk_mode' => false,
                'ignore_groups' => true,
                'cooldown_minutes' => 60,
            ],
        );
    }
}
