<?php

namespace App\Models;

use App\Enums\ChatbotTriggerType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'trigger_type', 'keywords', 'reply_text', 'is_active', 'hit_count', 'last_triggered_at'])]
class ChatbotRule extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_type' => ChatbotTriggerType::class,
            'is_active' => 'boolean',
            'hit_count' => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    /**
     * Parse the comma-separated keyword list into lowercase trimmed terms.
     *
     * @return list<string>
     */
    public function keywordList(): array
    {
        if ($this->keywords === null || trim($this->keywords) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $word): string => mb_strtolower(trim($word)),
            explode(',', $this->keywords),
        )));
    }

    /**
     * Determine whether an incoming message matches this rule's keywords.
     */
    public function matchesMessage(string $message): bool
    {
        $text = mb_strtolower(trim($message));
        if ($text === '') {
            return false;
        }

        foreach ($this->keywordList() as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }
}
