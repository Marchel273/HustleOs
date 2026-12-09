<?php

namespace App\Models;

use App\Enums\ReplyPriority;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['contact_name', 'platform', 'phone_number', 'last_message', 'external_chat_id', 'priority', 'is_replied', 'auto_replied_at'])]
class ReplyQueue extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => ReplyPriority::class,
            'is_replied' => 'boolean',
            'auto_replied_at' => 'datetime',
        ];
    }

    /**
     * Normalize a phone number or WhatsApp JID into international digits (62...).
     */
    public static function normalizePhoneNumber(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || str_contains($trimmed, '@g.us') || str_contains($trimmed, '@broadcast')) {
            return null;
        }

        $withoutJid = explode('@', $trimmed)[0];
        $digits = preg_replace('/\D+/', '', $withoutJid) ?? '';

        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return substr($digits, 0, 20);
    }

    /**
     * Resolve a valid WhatsApp JID (e.g. 62812...@c.us or ...@g.us) for WAHA outbound replies.
     */
    public function resolveWhatsAppChatId(): ?string
    {
        if ($this->external_chat_id !== null) {
            foreach (['@c.us', '@g.us', '@lid'] as $suffix) {
                if (str_ends_with($this->external_chat_id, $suffix)) {
                    return $this->external_chat_id;
                }
            }
        }

        if ($this->phone_number !== null && $this->phone_number !== '') {
            return $this->phone_number.'@c.us';
        }

        return null;
    }

    /**
     * Build a wa.me deep link for this contact if a phone number is stored.
     */
    public function whatsappUrl(?string $prefillText = null): ?string
    {
        if ($this->phone_number === null || $this->phone_number === '') {
            return null;
        }

        $url = 'https://wa.me/'.$this->phone_number;

        if ($prefillText !== null && trim($prefillText) !== '') {
            $url .= '?text='.rawurlencode(trim($prefillText));
        }

        return $url;
    }

    /**
     * Serialize this reply queue item for dashboard and API JSON responses.
     *
     * @return array{
     *     id: int,
     *     contact_name: string,
     *     platform: string,
     *     phone_number: ?string,
     *     whatsapp_url: ?string,
     *     can_direct_reply: bool,
     *     last_message: ?string,
     *     priority: string,
     *     priority_label: string,
     *     is_replied: bool,
     *     created_human: string
     * }
     */
    public function toQueuePayload(): array
    {
        return [
            'id' => $this->id,
            'contact_name' => $this->contact_name,
            'platform' => $this->platform,
            'phone_number' => $this->phone_number,
            'whatsapp_url' => $this->whatsappUrl(),
            'can_direct_reply' => $this->resolveWhatsAppChatId() !== null,
            'last_message' => $this->last_message,
            'priority' => $this->priority->value,
            'priority_label' => $this->priority->label(),
            'is_replied' => $this->is_replied,
            'created_human' => $this->created_at?->diffForHumans() ?? 'Baru saja',
        ];
    }

    /**
     * Scope a query to only include unreplied chats.
     */
    public function scopePending(Builder $query): void
    {
        $query->where('is_replied', false);
    }

    /**
     * Scope a query to order client chats above normal chats.
     */
    public function scopeClientFirst(Builder $query): void
    {
        $query->orderByRaw("CASE WHEN priority = 'client' THEN 0 ELSE 1 END")
            ->latest('id');
    }
}
