<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'target_keywords',
    'blocked_keywords',
    'whatsapp_alerts_enabled',
    'alert_phone_number',
    'only_fresh_under_hours',
    'min_match_score',
    'follow_up_after_days',
    'last_alert_sent_at',
])]
class FreelanceRadarSetting extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'whatsapp_alerts_enabled' => 'boolean',
            'only_fresh_under_hours' => 'integer',
            'min_match_score' => 'integer',
            'follow_up_after_days' => 'integer',
            'last_alert_sent_at' => 'datetime',
        ];
    }

    /**
     * Retrieve or initialize the singleton Freelance Radar settings record.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate(
            [],
            [
                'target_keywords' => 'laravel, php, mysql, rest api, backend, fullstack, tailwind, alpine, react, web',
                'blocked_keywords' => 'commission only, unpaid, crypto, gambling',
                'whatsapp_alerts_enabled' => false,
                'alert_phone_number' => null,
                'only_fresh_under_hours' => 2,
                'min_match_score' => 1,
                'follow_up_after_days' => 3,
            ],
        );
    }

    /**
     * Return cleaned lowercase target skill keywords.
     *
     * @return list<string>
     */
    public function targetKeywordList(): array
    {
        return $this->parseKeywordCsv($this->target_keywords);
    }

    /**
     * Return cleaned lowercase blacklisted keywords.
     *
     * @return list<string>
     */
    public function blockedKeywordList(): array
    {
        return $this->parseKeywordCsv($this->blocked_keywords);
    }

    /**
     * Resolve the configured WAHA recipient chat ID for freelance alerts.
     */
    public function resolveAlertChatId(): ?string
    {
        $normalized = ReplyQueue::normalizePhoneNumber($this->alert_phone_number);
        if ($normalized === null) {
            return null;
        }

        return $normalized.'@c.us';
    }

    /**
     * Score a freelance job title and tags against target skills and blacklist keywords.
     *
     * @return array{
     *     score: int,
     *     matched_keywords: list<string>,
     *     is_blocked: bool,
     *     blocked_hits: list<string>
     * }
     */
    public function evaluateText(string $title, ?string $tags = null): array
    {
        $haystack = Str::lower(trim($title.' '.($tags ?? '')));

        $matchedKeywords = $this->findKeywordHits($haystack, $this->targetKeywordList());
        $blockedHits = $this->findKeywordHits($haystack, $this->blockedKeywordList());

        return [
            'score' => count($matchedKeywords),
            'matched_keywords' => $matchedKeywords,
            'is_blocked' => $blockedHits !== [],
            'blocked_hits' => $blockedHits,
        ];
    }

    /**
     * Split a comma-separated keyword string into unique normalized terms.
     *
     * @return list<string>
     */
    private function parseKeywordCsv(?string $csv): array
    {
        if ($csv === null || trim($csv) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (string $term): string => Str::lower(trim($term)),
            explode(',', $csv),
        ))));
    }

    /**
     * Match keywords against text using phrase-safe word boundaries.
     *
     * @param  list<string>  $keywords
     * @return list<string>
     */
    private function findKeywordHits(string $haystack, array $keywords): array
    {
        if ($haystack === '' || $keywords === []) {
            return [];
        }

        $hits = [];

        foreach ($keywords as $keyword) {
            $pattern = preg_replace('/\s+/', '\s+', preg_quote($keyword, '/'));
            if ($pattern === null) {
                continue;
            }

            if (preg_match('/(?<![a-z0-9])'.$pattern.'(?![a-z0-9])/iu', $haystack) === 1) {
                $hits[] = $keyword;
            }
        }

        return $hits;
    }
}
