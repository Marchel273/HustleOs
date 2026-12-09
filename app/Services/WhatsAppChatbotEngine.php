<?php

namespace App\Services;

use App\Enums\ChatbotTriggerType;
use App\Models\ChatbotRule;
use App\Models\ChatbotSetting;
use App\Models\ReplyQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class WhatsAppChatbotEngine
{
    public function __construct(
        private WahaClient $wahaClient,
    ) {}

    /**
     * Evaluate active chatbot rules for an incoming WhatsApp message and auto-reply if matched.
     */
    public function processIncoming(ReplyQueue $replyQueue, string $incomingMessage): ?ChatbotRule
    {
        $settings = ChatbotSetting::current();

        if (! $settings->bot_enabled) {
            return null;
        }

        $chatId = $replyQueue->resolveWhatsAppChatId();
        if ($chatId === null) {
            return null;
        }

        if ($settings->ignore_groups && str_ends_with($chatId, '@g.us')) {
            return null;
        }

        $activeRules = ChatbotRule::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($activeRules->isEmpty()) {
            return null;
        }

        $matchedRule = $this->matchRule($activeRules, $incomingMessage, $settings, $replyQueue);
        if ($matchedRule === null) {
            return null;
        }

        $replyText = str_replace('{name}', $replyQueue->contact_name, $matchedRule->reply_text);
        Cache::put(self::echoCacheKey($chatId, $replyText), true, now()->addSeconds(45));
        $sendResult = $this->wahaClient->sendText($chatId, $replyText);

        if (! $sendResult['ok']) {
            Cache::forget(self::echoCacheKey($chatId, $replyText));

            return null;
        }

        $matchedRule->increment('hit_count');
        $matchedRule->forceFill(['last_triggered_at' => now()])->save();
        $replyQueue->forceFill(['auto_replied_at' => now()])->save();

        return $matchedRule;
    }

    /**
     * Build a deterministic cache key to detect WAHA fromMe echoes of bot replies.
     */
    public static function echoCacheKey(string $chatId, string $replyText): string
    {
        return 'waha_bot_echo:'.sha1($chatId.'|'.trim($replyText));
    }

    /**
     * Select the highest-priority active rule matching the message and cooldown constraints.
     *
     * @param  Collection<int, ChatbotRule>  $activeRules
     */
    private function matchRule(
        Collection $activeRules,
        string $incomingMessage,
        ChatbotSetting $settings,
        ReplyQueue $replyQueue,
    ): ?ChatbotRule {
        foreach ($activeRules as $rule) {
            if ($rule->trigger_type === ChatbotTriggerType::Keyword && $rule->matchesMessage($incomingMessage)) {
                return $rule;
            }
        }

        if ($this->isWithinCooldown($replyQueue, $settings->cooldown_minutes)) {
            return null;
        }

        if ($settings->afk_mode) {
            foreach ($activeRules as $rule) {
                if ($rule->trigger_type === ChatbotTriggerType::Afk) {
                    return $rule;
                }
            }
        }

        foreach ($activeRules as $rule) {
            if ($rule->trigger_type === ChatbotTriggerType::All) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Determine whether an auto-reply was already sent recently for this conversation.
     */
    private function isWithinCooldown(ReplyQueue $replyQueue, int $cooldownMinutes): bool
    {
        if ($cooldownMinutes <= 0 || $replyQueue->auto_replied_at === null) {
            return false;
        }

        return $replyQueue->auto_replied_at->greaterThan(now()->subMinutes($cooldownMinutes));
    }
}
