<?php

namespace App\Services;

use App\Enums\FreelanceJobStatus;
use App\Models\FreelanceJob;
use App\Models\FreelanceRadarSetting;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class FreelanceJobFetcher
{
    private const USER_AGENT = 'PersonalLifeHustleDashboard/2.0 (+https://localhost; realtime-freelance-radar)';

    /**
     * @var list<string>
     */
    private const DEV_KEYWORDS = [
        'web',
        'laravel',
        'php',
        'backend',
        'frontend',
        'fullstack',
        'full-stack',
        'api',
        'website',
        'react',
        'vue',
        'node',
        'wordpress',
        'software',
        'developer',
        'engineer',
    ];

    /**
     * @var list<string>
     */
    private const REDDIT_KEYWORDS = [
        'web',
        'laravel',
        'php',
        'backend',
        'frontend',
        'fullstack',
        'api',
        'website',
    ];

    /**
     * @var list<string>
     */
    private const REMOTEOK_TAGS = [
        'dev',
        'backend',
        'frontend',
        'fullstack',
        'full-stack',
        'php',
        'laravel',
        'web',
        'api',
    ];

    public function __construct(
        private ?WahaClient $wahaClient = null,
    ) {}

    /**
     * Concurrently fetch freelance & web developer openings from all public sources and upsert them.
     *
     * @return array{
     *     total_upserted: int,
     *     newly_added: int,
     *     newly_added_ids: list<string>,
     *     newly_added_titles: list<string>,
     *     blocked_skipped: int,
     *     wa_alerts_sent: int,
     *     reddit_count: int,
     *     remoteok_count: int,
     *     sources: array<string, int>,
     *     warnings: list<string>,
     *     fetched_at: string
     * }
     */
    public function fetchAll(): array
    {
        $now = now();
        $nowSql = $now->toDateTimeString();
        $warnings = [];
        $setting = FreelanceRadarSetting::current();

        $curlOptions = [
            'force_ip_resolve' => 'v4',
        ];

        $responses = Http::pool(fn (Pool $pool): array => [
            $pool->as('freelancer')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://www.freelancer.com/api/projects/0.1/projects/active/', [
                    'query' => 'laravel OR web OR php OR backend OR fullstack OR api',
                    'limit' => 25,
                    'compact' => 'true',
                ]),
            $pool->as('reddit')
                ->withOptions($curlOptions)
                ->timeout(8)
                ->connectTimeout(5)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://www.reddit.com/r/forhire/new.json', [
                    'limit' => 25,
                ]),
            $pool->as('remoteok')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://remoteok.com/api'),
            $pool->as('remotive')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://remotive.com/api/remote-jobs', [
                    'category' => 'software-dev',
                    'limit' => 25,
                ]),
            $pool->as('jobicy')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://jobicy.com/api/v2/remote-jobs', [
                    'count' => 25,
                ]),
            $pool->as('himalayas')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->get('https://himalayas.app/jobs/api', [
                    'limit' => 25,
                ]),
            $pool->as('weworkremotely')
                ->withOptions($curlOptions)
                ->timeout(10)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/rss+xml, application/xml, text/xml'])
                ->get('https://weworkremotely.com/categories/remote-programming-jobs.rss'),
        ]);

        $sourceCounts = [
            'Freelancer.com' => 0,
            'Reddit r/forhire' => 0,
            'RemoteOK' => 0,
            'Remotive' => 0,
            'Jobicy' => 0,
            'Himalayas' => 0,
            'WeWorkRemotely' => 0,
        ];

        $collected = [];

        $parsers = [
            'freelancer' => ['label' => 'Freelancer.com', 'fn' => fn (Response $res): array => $this->parseFreelancer($res, $nowSql)],
            'reddit' => ['label' => 'Reddit r/forhire', 'fn' => fn (Response $res): array => $this->parseReddit($res, $nowSql)],
            'remoteok' => ['label' => 'RemoteOK', 'fn' => fn (Response $res): array => $this->parseRemoteOk($res, $nowSql)],
            'remotive' => ['label' => 'Remotive', 'fn' => fn (Response $res): array => $this->parseRemotive($res, $nowSql)],
            'jobicy' => ['label' => 'Jobicy', 'fn' => fn (Response $res): array => $this->parseJobicy($res, $nowSql)],
            'himalayas' => ['label' => 'Himalayas', 'fn' => fn (Response $res): array => $this->parseHimalayas($res, $nowSql)],
            'weworkremotely' => ['label' => 'WeWorkRemotely', 'fn' => fn (Response $res): array => $this->parseWeWorkRemotely($res, $nowSql)],
        ];

        foreach ($parsers as $key => $config) {
            $label = $config['label'];
            $result = $responses[$key] ?? null;

            if ($result instanceof Throwable) {
                $message = "Gagal mengambil {$label}: {$result->getMessage()}";
                Log::warning($message);
                $warnings[] = $message;

                continue;
            }

            if (! $result instanceof Response) {
                continue;
            }

            if (! $result->successful()) {
                $message = "{$label} mengembalikan HTTP {$result->status()}.";
                Log::warning($message);
                if ($key !== 'reddit' || $result->status() !== 403) {
                    $warnings[] = $message;
                }

                continue;
            }

            try {
                $parsed = $config['fn']($result);
                $sourceCounts[$label] = count($parsed);
                array_push($collected, ...$parsed);
            } catch (Throwable $exception) {
                $message = "Gagal parsing {$label}: {$exception->getMessage()}";
                Log::warning($message);
                $warnings[] = $message;
            }
        }

        $uniqueRecords = collect($collected)
            ->unique('external_id')
            ->values();

        $blockedSkipped = 0;
        $records = [];

        foreach ($uniqueRecords as $record) {
            $eval = $setting->evaluateText((string) $record['title'], (string) ($record['tags'] ?? ''));
            if ($eval['is_blocked']) {
                $blockedSkipped++;

                continue;
            }

            $records[] = $record;
        }

        $newlyAddedIds = [];
        $newlyAddedTitles = [];

        if ($records !== []) {
            $externalIds = array_column($records, 'external_id');
            $existingLookup = FreelanceJob::query()
                ->whereIn('external_id', $externalIds)
                ->pluck('external_id')
                ->flip();

            foreach ($records as $record) {
                if (! $existingLookup->has($record['external_id'])) {
                    $newlyAddedIds[] = (string) $record['external_id'];
                    $newlyAddedTitles[] = (string) $record['title'];
                }
            }

            FreelanceJob::query()->upsert(
                $records,
                ['external_id'],
                ['source', 'title', 'url', 'tags', 'posted_at', 'updated_at'],
            );
        }

        $waAlertsSent = $this->dispatchWhatsAppAlerts($setting);

        $fetchedAt = $now->toIso8601String();
        Cache::put('freelance_radar_last_sync', $fetchedAt, 3600);
        Cache::put('freelance_radar_sources', $sourceCounts, 3600);

        return [
            'total_upserted' => count($records),
            'newly_added' => count($newlyAddedIds),
            'newly_added_ids' => $newlyAddedIds,
            'newly_added_titles' => array_slice($newlyAddedTitles, 0, 5),
            'blocked_skipped' => $blockedSkipped,
            'wa_alerts_sent' => $waAlertsSent,
            'reddit_count' => $sourceCounts['Reddit r/forhire'],
            'remoteok_count' => $sourceCounts['RemoteOK'],
            'sources' => $sourceCounts,
            'warnings' => $warnings,
            'fetched_at' => $fetchedAt,
        ];
    }

    /**
     * Send an instant test WhatsApp alert to verify WAHA delivery for Freelance Radar.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTestAlert(FreelanceRadarSetting $setting): array
    {
        $chatId = $setting->resolveAlertChatId();
        if ($chatId === null) {
            return [
                'ok' => false,
                'message' => 'Isi nomor WhatsApp tujuan alert terlebih dahulu (contoh: 0812...).',
            ];
        }

        $skills = implode(', ', array_slice($setting->targetKeywordList(), 0, 5)) ?: 'laravel, php, web';
        $message = "*HustleOS Freelance Radar Alert (Test)*\n\n"
            ."Filter skill aktif: {$skills}\n"
            ."Batas segar proyek: < {$setting->only_fresh_under_hours} jam\n"
            .'Koneksi WAHA siap mengirim lowongan super-cocok otomatis!';

        return $this->resolveWahaClient()->sendText($chatId, $message);
    }

    /**
     * Notify WhatsApp via WAHA when ultra-fresh matching freelance jobs are discovered.
     */
    private function dispatchWhatsAppAlerts(FreelanceRadarSetting $setting): int
    {
        if (! $setting->whatsapp_alerts_enabled) {
            return 0;
        }

        $chatId = $setting->resolveAlertChatId();
        if ($chatId === null) {
            return 0;
        }

        $freshThreshold = now()->subHours(max(1, $setting->only_fresh_under_hours));

        $candidates = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::New)
            ->whereNull('wa_alerted_at')
            ->whereNotNull('posted_at')
            ->where('posted_at', '>=', $freshThreshold)
            ->orderByDesc('posted_at')
            ->limit(25)
            ->get();

        $matchedItems = [];

        foreach ($candidates as $job) {
            $eval = $setting->evaluateText($job->title, $job->tags);
            if ($eval['is_blocked'] || $eval['score'] < max(1, $setting->min_match_score)) {
                continue;
            }

            $matchedItems[] = [
                'job' => $job,
                'score' => $eval['score'],
                'skills' => $eval['matched_keywords'],
            ];
        }

        if ($matchedItems === []) {
            return 0;
        }

        usort($matchedItems, static function (array $a, array $b): int {
            if ($a['score'] === $b['score']) {
                return ($b['job']->posted_at?->getTimestamp() ?? 0) <=> ($a['job']->posted_at?->getTimestamp() ?? 0);
            }

            return $b['score'] <=> $a['score'];
        });

        $toSend = array_slice($matchedItems, 0, 3);
        $lines = ['*HustleOS Freelance Alert — Proyek Cocok Baru!*'];

        foreach ($toSend as $idx => $entry) {
            /** @var FreelanceJob $job */
            $job = $entry['job'];
            $skills = implode(', ', array_slice($entry['skills'], 0, 4));
            $posted = $job->posted_at?->diffForHumans() ?? 'Baru saja';
            $num = $idx + 1;

            $lines[] = '';
            $lines[] = "{$num}. *[{$job->source}]* {$job->title}";
            $lines[] = "Cocok: {$skills} ({$posted})";
            $lines[] = $job->url;
        }

        $result = $this->resolveWahaClient()->sendText($chatId, implode("\n", $lines));

        if (! $result['ok']) {
            return 0;
        }

        $sentAt = now();
        $jobIds = array_map(static fn (array $entry): int => $entry['job']->id, $toSend);

        FreelanceJob::query()
            ->whereIn('id', $jobIds)
            ->update(['wa_alerted_at' => $sentAt]);

        $setting->update(['last_alert_sent_at' => $sentAt]);

        return count($jobIds);
    }

    /**
     * Resolve the WAHA client instance lazily when container injection is omitted.
     */
    private function resolveWahaClient(): WahaClient
    {
        return $this->wahaClient ?? app(WahaClient::class);
    }

    /**
     * Parse active client freelance projects from Freelancer.com public API.
     *
     * @return list<array<string, mixed>>
     */
    private function parseFreelancer(Response $response, string $nowSql): array
    {
        $projects = $response->json('result.projects');
        if (! is_array($projects)) {
            return [];
        }

        $jobs = [];
        foreach ($projects as $project) {
            if (! is_array($project) || empty($project['id']) || empty($project['title'])) {
                continue;
            }

            if (($project['deleted'] ?? false) || ($project['nonpublic'] ?? false)) {
                continue;
            }

            $title = trim((string) $project['title']);
            $preview = trim((string) ($project['preview_description'] ?? ''));
            $seoUrl = ltrim(trim((string) ($project['seo_url'] ?? '')), '/');
            if ($title === '' || $seoUrl === '') {
                continue;
            }

            $matchedKeywords = $this->extractMatchingKeywords($title.' '.$preview, self::DEV_KEYWORDS);
            if ($matchedKeywords === []) {
                continue;
            }

            $currencySign = (string) ($project['currency']['sign'] ?? '$');
            $minBudget = $project['budget']['minimum'] ?? null;
            $maxBudget = $project['budget']['maximum'] ?? null;
            $typeLabel = ($project['type'] ?? 'fixed') === 'hourly' ? 'hourly' : 'fixed';

            $tags = [$typeLabel];
            if (is_numeric($minBudget) && is_numeric($maxBudget)) {
                $tags[] = "{$currencySign}{$minBudget}-{$maxBudget}";
            }
            foreach (array_slice($matchedKeywords, 0, 5) as $kw) {
                $tags[] = $kw;
            }

            $postedAt = null;
            $timestamp = $project['time_submitted'] ?? ($project['submitdate'] ?? null);
            if (is_numeric($timestamp)) {
                $postedAt = Carbon::createFromTimestamp((int) $timestamp);
            }

            $jobs[] = $this->makeJobRecord(
                externalId: 'freelancer_'.(string) $project['id'],
                source: 'Freelancer.com',
                title: $title,
                url: 'https://www.freelancer.com/projects/'.$seoUrl,
                tags: $tags,
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse matching [Hiring] posts from Reddit r/forhire.
     *
     * @return list<array<string, mixed>>
     */
    private function parseReddit(Response $response, string $nowSql): array
    {
        $children = $response->json('data.children');
        if (! is_array($children)) {
            return [];
        }

        $jobs = [];
        foreach ($children as $child) {
            $post = $child['data'] ?? null;
            if (! is_array($post)) {
                continue;
            }

            $title = trim((string) ($post['title'] ?? ''));
            $selftext = trim((string) ($post['selftext'] ?? ''));
            $postId = trim((string) ($post['id'] ?? ''));

            if ($postId === '' || $title === '' || ! str_contains(Str::lower($title), '[hiring]')) {
                continue;
            }

            $matchedKeywords = $this->extractMatchingKeywords($title.' '.$selftext, self::REDDIT_KEYWORDS);
            if ($matchedKeywords === []) {
                continue;
            }

            $permalink = (string) ($post['permalink'] ?? '');
            $url = $permalink !== ''
                ? 'https://www.reddit.com'.$permalink
                : (string) ($post['url'] ?? 'https://www.reddit.com/r/forhire/');

            $postedAt = isset($post['created_utc']) && is_numeric($post['created_utc'])
                ? Carbon::createFromTimestamp((int) $post['created_utc'])
                : null;

            $jobs[] = $this->makeJobRecord(
                externalId: 'reddit_'.$postId,
                source: 'Reddit r/forhire',
                title: $title,
                url: $url,
                tags: $matchedKeywords,
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse matching developer/web jobs from RemoteOK public API.
     *
     * @return list<array<string, mixed>>
     */
    private function parseRemoteOk(Response $response, string $nowSql): array
    {
        $items = $response->json();
        if (! is_array($items)) {
            return [];
        }

        $jobs = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['id'], $item['position'])) {
                continue;
            }

            $rawTags = is_array($item['tags'] ?? null) ? $item['tags'] : [];
            $normalizedTags = array_values(array_filter(array_map(
                static fn (mixed $tag): string => Str::lower(trim((string) $tag)),
                $rawTags,
            )));

            $matchesTag = false;
            foreach ($normalizedTags as $tag) {
                if (
                    in_array($tag, self::REMOTEOK_TAGS, true)
                    || $this->extractMatchingKeywords($tag, self::REMOTEOK_TAGS) !== []
                ) {
                    $matchesTag = true;
                    break;
                }
            }

            if (! $matchesTag) {
                continue;
            }

            $position = trim((string) $item['position']);
            $company = trim((string) ($item['company'] ?? ''));
            $title = $company !== '' ? "{$position} — {$company}" : $position;
            $url = trim((string) ($item['url'] ?? ($item['apply_url'] ?? '')));

            if ($url === '') {
                continue;
            }

            $postedAt = null;
            if (isset($item['epoch']) && is_numeric($item['epoch'])) {
                $postedAt = Carbon::createFromTimestamp((int) $item['epoch']);
            } elseif (! empty($item['date'])) {
                $postedAt = Carbon::parse((string) $item['date']);
            }

            $jobs[] = $this->makeJobRecord(
                externalId: 'remoteok_'.(string) $item['id'],
                source: 'RemoteOK',
                title: $title,
                url: $url,
                tags: array_slice($normalizedTags, 0, 7),
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse software/web openings from Remotive public API.
     *
     * @return list<array<string, mixed>>
     */
    private function parseRemotive(Response $response, string $nowSql): array
    {
        $items = $response->json('jobs');
        if (! is_array($items)) {
            return [];
        }

        $jobs = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['id']) || empty($item['title']) || empty($item['url'])) {
                continue;
            }

            $rawTitle = trim((string) $item['title']);
            $company = trim((string) ($item['company_name'] ?? ''));
            $rawTags = is_array($item['tags'] ?? null) ? $item['tags'] : [];
            $tagsText = implode(' ', array_map('strval', $rawTags));
            $matched = $this->extractMatchingKeywords($rawTitle.' '.$tagsText, self::DEV_KEYWORDS);

            if ($matched === []) {
                continue;
            }

            $tags = array_values(array_unique(array_merge(
                array_slice(array_map(static fn (mixed $t): string => Str::lower(trim((string) $t)), $rawTags), 0, 5),
                $matched,
            )));

            $postedAt = ! empty($item['publication_date'])
                ? Carbon::parse((string) $item['publication_date'])
                : null;

            $jobs[] = $this->makeJobRecord(
                externalId: 'remotive_'.(string) $item['id'],
                source: 'Remotive',
                title: $company !== '' ? "{$rawTitle} — {$company}" : $rawTitle,
                url: trim((string) $item['url']),
                tags: array_slice($tags, 0, 7),
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse remote tech openings from Jobicy public API.
     *
     * @return list<array<string, mixed>>
     */
    private function parseJobicy(Response $response, string $nowSql): array
    {
        $items = $response->json('jobs');
        if (! is_array($items)) {
            return [];
        }

        $jobs = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['id']) || empty($item['jobTitle']) || empty($item['url'])) {
                continue;
            }

            $rawTitle = html_entity_decode(trim((string) $item['jobTitle']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $company = html_entity_decode(trim((string) ($item['companyName'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $industries = is_array($item['jobIndustry'] ?? null) ? implode(' ', $item['jobIndustry']) : '';
            $excerpt = strip_tags((string) ($item['jobExcerpt'] ?? ''));

            $matched = $this->extractMatchingKeywords($rawTitle.' '.$industries.' '.$excerpt, self::DEV_KEYWORDS);
            if ($matched === []) {
                continue;
            }

            $postedAt = ! empty($item['pubDate'])
                ? Carbon::parse((string) $item['pubDate'])
                : null;

            $jobs[] = $this->makeJobRecord(
                externalId: 'jobicy_'.(string) $item['id'],
                source: 'Jobicy',
                title: $company !== '' ? "{$rawTitle} — {$company}" : $rawTitle,
                url: trim((string) $item['url']),
                tags: array_slice($matched, 0, 6),
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse remote engineering jobs from Himalayas public API.
     *
     * @return list<array<string, mixed>>
     */
    private function parseHimalayas(Response $response, string $nowSql): array
    {
        $items = $response->json('jobs');
        if (! is_array($items)) {
            return [];
        }

        $jobs = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['title'])) {
                continue;
            }

            $url = trim((string) ($item['applicationLink'] ?? ($item['guid'] ?? '')));
            if ($url === '') {
                continue;
            }

            $rawTitle = trim((string) $item['title']);
            $company = trim((string) ($item['companyName'] ?? ''));
            $categories = is_array($item['categories'] ?? null) ? implode(' ', $item['categories']) : '';
            $excerpt = (string) ($item['excerpt'] ?? '');

            $matched = $this->extractMatchingKeywords($rawTitle.' '.$categories.' '.$excerpt, self::DEV_KEYWORDS);
            if ($matched === []) {
                continue;
            }

            $postedAt = isset($item['pubDate']) && is_numeric($item['pubDate'])
                ? Carbon::createFromTimestamp((int) $item['pubDate'])
                : null;

            $idSeed = trim((string) ($item['guid'] ?? $url));

            $jobs[] = $this->makeJobRecord(
                externalId: 'himalayas_'.substr(sha1($idSeed), 0, 16),
                source: 'Himalayas',
                title: $company !== '' ? "{$rawTitle} — {$company}" : $rawTitle,
                url: $url,
                tags: array_slice($matched, 0, 6),
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
        }

        return $jobs;
    }

    /**
     * Parse programming openings from WeWorkRemotely RSS feed.
     *
     * @return list<array<string, mixed>>
     */
    private function parseWeWorkRemotely(Response $response, string $nowSql): array
    {
        $body = trim($response->body());
        if ($body === '' || ! str_starts_with($body, '<')) {
            return [];
        }

        $previousErrorSetting = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorSetting);

        if ($xml === false || ! isset($xml->channel->item)) {
            return [];
        }

        $jobs = [];
        $count = 0;

        foreach ($xml->channel->item as $item) {
            if ($count >= 25) {
                break;
            }

            $rawTitle = html_entity_decode(trim((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $url = trim((string) $item->link);
            if ($rawTitle === '' || $url === '') {
                continue;
            }

            $category = Str::lower(trim((string) $item->category));
            $desc = strip_tags((string) $item->description);
            $matched = $this->extractMatchingKeywords($rawTitle.' '.$category.' '.$desc, self::DEV_KEYWORDS);

            if ($matched === []) {
                continue;
            }

            $postedAt = ! empty($item->pubDate)
                ? Carbon::parse((string) $item->pubDate)
                : null;

            $guid = trim((string) ($item->guid ?: $url));

            $jobs[] = $this->makeJobRecord(
                externalId: 'wwr_'.substr(sha1($guid), 0, 16),
                source: 'WeWorkRemotely',
                title: $rawTitle,
                url: $url,
                tags: array_slice($matched, 0, 6),
                postedAt: $postedAt,
                nowSql: $nowSql,
            );
            $count++;
        }

        return $jobs;
    }

    /**
     * Build a normalized database upsert payload row.
     *
     * @param  list<string>  $tags
     * @return array<string, mixed>
     */
    private function makeJobRecord(
        string $externalId,
        string $source,
        string $title,
        string $url,
        array $tags,
        ?Carbon $postedAt,
        string $nowSql,
    ): array {
        $cleanTags = array_values(array_unique(array_filter(array_map(
            static fn (string $t): string => Str::lower(trim($t)),
            $tags,
        ))));

        return [
            'external_id' => Str::limit($externalId, 240, ''),
            'source' => $source,
            'title' => Str::limit($title, 490, '...'),
            'url' => $url,
            'tags' => Str::limit(implode(', ', $cleanTags), 490, ''),
            'posted_at' => $postedAt?->copy()->timezone((string) config('app.timezone', 'UTC'))->toDateTimeString(),
            'status' => FreelanceJobStatus::New->value,
            'created_at' => $nowSql,
            'updated_at' => $nowSql,
        ];
    }

    /**
     * Extract matching keywords from text using word-boundary matching.
     *
     * @param  list<string>  $keywords
     * @return list<string>
     */
    private function extractMatchingKeywords(string $text, array $keywords): array
    {
        $matched = [];

        foreach ($keywords as $keyword) {
            $escaped = preg_quote($keyword, '/');
            if (preg_match('/\b'.$escaped.'\b/i', $text) === 1) {
                $matched[] = $keyword;
            }
        }

        return $matched;
    }
}
