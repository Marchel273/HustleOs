<?php

namespace Tests\Feature;

use App\Enums\FreelanceJobStatus;
use App\Models\FreelanceJob;
use App\Models\FreelanceRadarSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FetchFreelanceJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_jobs_fetch_command_filters_and_upserts_without_overwriting_status(): void
    {
        FreelanceJob::query()->create([
            'external_id' => 'reddit_abc1',
            'source' => 'Reddit r/forhire',
            'title' => '[Hiring] Old Laravel title',
            'url' => 'https://www.reddit.com/r/forhire/comments/abc1/old/',
            'tags' => 'laravel',
            'posted_at' => now()->subHours(2),
            'status' => FreelanceJobStatus::Applied,
        ]);

        Http::fake([
            'https://www.reddit.com/r/forhire/new.json*' => Http::response([
                'data' => [
                    'children' => [
                        [
                            'data' => [
                                'id' => 'abc1',
                                'title' => '[Hiring] Senior Laravel & Backend API Developer',
                                'selftext' => 'Need help building REST API with PHP and MySQL.',
                                'permalink' => '/r/forhire/comments/abc1/laravel/',
                                'created_utc' => now()->subHour()->timestamp,
                            ],
                        ],
                        [
                            'data' => [
                                'id' => 'skip1',
                                'title' => '[For Hire] Fullstack Web Developer available',
                                'selftext' => 'Laravel PHP Vue',
                                'permalink' => '/r/forhire/comments/skip1/for_hire/',
                                'created_utc' => now()->timestamp,
                            ],
                        ],
                        [
                            'data' => [
                                'id' => 'skip2',
                                'title' => '[Hiring] Video Editor for YouTube Shorts',
                                'selftext' => 'Premiere Pro and After Effects.',
                                'permalink' => '/r/forhire/comments/skip2/video/',
                                'created_utc' => now()->timestamp,
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://remoteok.com/api' => Http::response([
                [
                    'last_updated' => 1700000000,
                    'legal' => 'RemoteOK API notice',
                ],
                [
                    'id' => '9901',
                    'position' => 'Backend PHP Engineer',
                    'company' => 'Acme Labs',
                    'tags' => ['backend', 'php', 'laravel'],
                    'epoch' => now()->subHours(3)->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/9901',
                ],
                [
                    'id' => '9902',
                    'position' => 'Growth Marketer',
                    'company' => 'AdsCo',
                    'tags' => ['marketing', 'seo'],
                    'epoch' => now()->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/9902',
                ],
            ], 200),
            '*' => Http::response([], 200),
        ]);

        $this->artisan('jobs:fetch')
            ->assertExitCode(0);

        $this->assertDatabaseCount('freelance_jobs', 2);

        $redditJob = FreelanceJob::query()->where('external_id', 'reddit_abc1')->firstOrFail();
        $this->assertSame('[Hiring] Senior Laravel & Backend API Developer', $redditJob->title);
        $this->assertSame(FreelanceJobStatus::Applied, $redditJob->status);

        $remoteOkJob = FreelanceJob::query()->where('external_id', 'remoteok_9901')->firstOrFail();
        $this->assertSame('Backend PHP Engineer — Acme Labs', $remoteOkJob->title);
        $this->assertSame(FreelanceJobStatus::New, $remoteOkJob->status);
    }

    public function test_jobs_fetch_handles_timeout_and_http_errors_gracefully(): void
    {
        Http::fake([
            'https://www.reddit.com/r/forhire/new.json*' => fn () => throw new ConnectionException('Connection timed out'),
            'https://remoteok.com/api' => Http::response([
                ['legal' => 'notice'],
                [
                    'id' => '777',
                    'position' => 'Fullstack Web Developer',
                    'company' => 'Indie Studio',
                    'tags' => ['fullstack', 'web'],
                    'epoch' => now()->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/777',
                ],
            ], 200),
            '*' => Http::response([], 200),
        ]);

        $this->artisan('jobs:fetch')
            ->assertExitCode(0);

        $this->assertDatabaseCount('freelance_jobs', 1);
        $this->assertDatabaseHas('freelance_jobs', [
            'external_id' => 'remoteok_777',
            'source' => 'RemoteOK',
        ]);
    }

    public function test_multi_source_concurrent_fetch_and_live_monitor_endpoint_work(): void
    {
        Http::fake([
            'https://www.freelancer.com/api/projects/0.1/projects/active/*' => Http::response([
                'result' => [
                    'projects' => [
                        [
                            'id' => 7001,
                            'title' => 'Build Laravel & MySQL SaaS Portal',
                            'preview_description' => 'Need experienced Laravel PHP API backend dev.',
                            'seo_url' => 'php/Build-Laravel-MySQL-SaaS-Portal-7001',
                            'type' => 'fixed',
                            'currency' => ['sign' => '$'],
                            'budget' => ['minimum' => 300, 'maximum' => 600],
                            'time_submitted' => now()->subMinutes(15)->timestamp,
                            'deleted' => false,
                            'nonpublic' => false,
                        ],
                    ],
                ],
            ], 200),
            'https://www.reddit.com/r/forhire/new.json*' => Http::response('Blocked', 403),
            'https://remoteok.com/api' => Http::response([['legal' => 'notice']], 200),
            'https://remotive.com/api/remote-jobs*' => Http::response([
                'jobs' => [
                    [
                        'id' => 8001,
                        'title' => 'Remote Laravel Fullstack Engineer',
                        'company_name' => 'DevForge',
                        'url' => 'https://remotive.com/remote-jobs/8001',
                        'tags' => ['laravel', 'php'],
                        'publication_date' => now()->subHour()->toIso8601String(),
                    ],
                ],
            ], 200),
            'https://jobicy.com/api/v2/remote-jobs*' => Http::response([
                'jobs' => [
                    [
                        'id' => 9001,
                        'jobTitle' => 'Backend API Developer',
                        'companyName' => 'CloudPeak',
                        'url' => 'https://jobicy.com/jobs/9001',
                        'jobIndustry' => ['Engineering'],
                        'jobExcerpt' => 'REST API backend web services',
                        'pubDate' => now()->subMinutes(45)->toIso8601String(),
                    ],
                ],
            ], 200),
            'https://himalayas.app/jobs/api*' => Http::response([
                'jobs' => [
                    [
                        'title' => 'Frontend Web Developer',
                        'companyName' => 'Orbit',
                        'categories' => ['Web-Development', 'Frontend'],
                        'excerpt' => 'React and Tailwind web app',
                        'pubDate' => now()->subMinutes(30)->timestamp,
                        'applicationLink' => 'https://himalayas.app/jobs/orbit-web',
                        'guid' => 'orbit-web-1',
                    ],
                ],
            ], 200),
            'https://weworkremotely.com/categories/remote-programming-jobs.rss' => Http::response(
                '<?xml version="1.0" encoding="UTF-8"?><rss><channel><item><title>Fullstack PHP Engineer — Acme</title><link>https://weworkremotely.com/jobs/acme-php</link><category>Full-Stack Programming</category><description>Laravel backend api</description><pubDate>'
                .now()->subMinutes(20)->toRfc2822String()
                .'</pubDate><guid>wwr-acme-php</guid></item></channel></rss>',
                200,
                ['Content-Type' => 'application/rss+xml']
            ),
        ]);

        $response = $this->getJson(route('jobs.live', ['force' => 1]));

        $response->assertStatus(200)
            ->assertJsonPath('newly_added', 5)
            ->assertJsonPath('new_count', 5)
            ->assertJsonPath('source_counts.Remotive', 1)
            ->assertJsonPath('source_counts.Jobicy', 1)
            ->assertJsonPath('source_counts.Himalayas', 1)
            ->assertJsonPath('source_counts.WeWorkRemotely', 1);

        $this->assertSame(1, $response->json('source_counts')['Freelancer.com'] ?? null);

        $this->assertDatabaseCount('freelance_jobs', 5);
        $this->assertDatabaseHas('freelance_jobs', [
            'external_id' => 'freelancer_7001',
            'source' => 'Freelancer.com',
        ]);
    }

    public function test_skill_filters_blacklist_whatsapp_alerts_and_follow_up_reminders(): void
    {
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');
        Config::set('services.waha.api_key', 'waha-secret');
        Config::set('services.waha.session', 'default');

        $this->postJson(route('freelance-radar.settings'), [
            'target_keywords' => 'laravel, api',
            'blocked_keywords' => 'commission only, crypto',
            'whatsapp_alerts_enabled' => true,
            'alert_phone_number' => '081234567890',
            'only_fresh_under_hours' => 2,
            'min_match_score' => 2,
            'follow_up_after_days' => 3,
        ])->assertStatus(200)
            ->assertJsonPath('settings.alert_phone_number', '6281234567890')
            ->assertJsonPath('settings.whatsapp_alerts_enabled', true);

        Http::fake([
            'https://remoteok.com/api' => Http::response([
                ['legal' => 'notice'],
                [
                    'id' => 'match_1',
                    'position' => 'Senior Laravel REST API Engineer',
                    'company' => 'GoodCo',
                    'tags' => ['laravel', 'api', 'php'],
                    'epoch' => now()->subMinutes(20)->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/match_1',
                ],
                [
                    'id' => 'blocked_1',
                    'position' => 'Laravel Web App (Commission Only)',
                    'company' => 'FreeWork',
                    'tags' => ['laravel', 'web'],
                    'epoch' => now()->subMinutes(10)->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/blocked_1',
                ],
                [
                    'id' => 'old_1',
                    'position' => 'Laravel API Maintenance',
                    'company' => 'LegacyCo',
                    'tags' => ['laravel', 'api'],
                    'epoch' => now()->subHours(5)->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/old_1',
                ],
            ], 200),
            'http://127.0.0.1:3000/api/sendText' => Http::response(['id' => 'wa_alert_1'], 201),
            '*' => Http::response([], 200),
        ]);

        // First live scan: skips blocked_1, alerts ONLY match_1 (posted < 2h and >= 2 skills)
        $scan1 = $this->getJson(route('jobs.live', ['force' => 1]))
            ->assertStatus(200)
            ->assertJsonPath('blocked_skipped', 1)
            ->assertJsonPath('wa_alerts_sent', 1);

        $this->assertDatabaseMissing('freelance_jobs', ['external_id' => 'remoteok_blocked_1']);
        $matchJob = FreelanceJob::query()->where('external_id', 'remoteok_match_1')->firstOrFail();
        $this->assertNotNull($matchJob->wa_alerted_at);
        $oldJob = FreelanceJob::query()->where('external_id', 'remoteok_old_1')->firstOrFail();
        $this->assertNull($oldJob->wa_alerted_at);

        // Second scan should NOT re-alert match_1
        $this->getJson(route('jobs.live', ['force' => 1]))
            ->assertStatus(200)
            ->assertJsonPath('wa_alerts_sent', 0);

        // Test manual alert endpoint
        $this->postJson(route('freelance-radar.test-alert'))
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $sendTextCount = Http::recorded()
            ->filter(fn ($pair): bool => $pair[0]->url() === 'http://127.0.0.1:3000/api/sendText')
            ->count();
        $this->assertSame(2, $sendTextCount);

        // Mark Applied -> stamps applied_at -> after 4 days triggers needs_follow_up
        $this->patchJson(route('jobs.status', $matchJob), [
            'status' => FreelanceJobStatus::Applied->value,
        ])->assertStatus(200);

        $this->assertNotNull($matchJob->fresh()->applied_at);
        $this->assertFalse($matchJob->fresh()->needsFollowUp(FreelanceRadarSetting::current()->follow_up_after_days));

        $this->travel(4)->days();

        $liveAfter4Days = $this->getJson(route('jobs.live'))
            ->assertStatus(200);

        $serializedMatch = collect($liveAfter4Days->json('jobs'))->firstWhere('id', $matchJob->id);
        $this->assertTrue($serializedMatch['needs_follow_up']);
        $this->assertGreaterThanOrEqual(3, $serializedMatch['days_since_applied']);

        // Snooze follow-up resets applied_at and clears flag
        $this->patchJson(route('jobs.follow-up', $matchJob))
            ->assertStatus(200)
            ->assertJson(['needs_follow_up' => false]);
    }
}
