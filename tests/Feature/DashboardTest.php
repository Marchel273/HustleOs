<?php

namespace Tests\Feature;

use App\Enums\FreelanceJobStatus;
use App\Enums\ReplyPriority;
use App\Enums\TransactionType;
use App\Models\BudgetCycle;
use App\Models\FreelanceJob;
use App\Models\ReplyQueue;
use App\Models\RoutineAnchor;
use App\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_dashboard_renders_all_modules_and_pwa_links(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->get('/');

        $response->assertStatus(200)
            ->assertSee('HustleOS')
            ->assertSee('/manifest.json')
            ->assertSee('Mandi')
            ->assertSee('Makan Siang')
            ->assertSee('Makan Malam')
            ->assertSee('Keycaps mechanical keyboard')
            ->assertSee('Pak Budi (Klien Web)')
            ->assertSee('Tren Pengeluaran vs Jatah Aman')
            ->assertSee('Kalau Beli Ini, Jatah Besok Jadi Berapa?');

        $this->assertDatabaseCount('budget_cycles', 1);
        $this->assertDatabaseCount('routine_anchors', 3);
        $this->assertDatabaseCount('activities', 5);
        $this->assertDatabaseCount('reply_queues', 2);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_wishlist_cannot_be_purchased_before_48_hours_and_succeeds_after_unlock(): void
    {
        $this->seed(DatabaseSeeder::class);

        $storeResponse = $this->post(route('transactions.store'), [
            'type' => TransactionType::Wishlist->value,
            'amount' => 120000,
            'note' => 'Mouse wireless baru',
        ]);

        $storeResponse->assertRedirect(route('dashboard.index'));

        $wishlist = Transaction::query()
            ->where('note', 'Mouse wireless baru')
            ->firstOrFail();

        $this->assertSame(TransactionType::Wishlist, $wishlist->type);
        $this->assertNotNull($wishlist->unlock_at);
        $this->assertFalse($wishlist->isUnlocked());

        // Attempt early purchase should fail with 422 for JSON
        $earlyResponse = $this->postJson(route('transactions.purchase', $wishlist));
        $earlyResponse->assertStatus(422);

        $wishlist->refresh();
        $this->assertSame(TransactionType::Wishlist, $wishlist->type);
        $this->assertFalse($wishlist->is_purchased);

        // Travel 49 hours into the future
        $this->travel(49)->hours();

        $purchaseResponse = $this->postJson(route('transactions.purchase', $wishlist));
        $purchaseResponse->assertStatus(200);

        $wishlist->refresh();
        $this->assertSame(TransactionType::Expense, $wishlist->type);
        $this->assertTrue($wishlist->is_purchased);
    }

    public function test_routine_anchor_toggles_today_completion(): void
    {
        $this->seed(DatabaseSeeder::class);
        $routine = RoutineAnchor::query()->firstOrFail();

        $this->assertFalse($routine->isCompletedToday());

        $this->postJson(route('routines.toggle', $routine))
            ->assertStatus(200)
            ->assertJson(['completed_today' => true]);

        $routine->refresh();
        $this->assertTrue($routine->isCompletedToday());

        $this->postJson(route('routines.toggle', $routine))
            ->assertStatus(200)
            ->assertJson(['completed_today' => false]);

        $routine->refresh();
        $this->assertFalse($routine->isCompletedToday());
    }

    public function test_activity_roulette_shows_smart_nudge_when_new_jobs_exist(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->getJson(route('activities.spin'))
            ->assertStatus(200)
            ->assertJson([
                'new_jobs_count' => 0,
                'smart_nudge' => null,
            ]);

        FreelanceJob::query()->create([
            'external_id' => 'remoteok_500',
            'source' => 'RemoteOK',
            'title' => 'Laravel Backend Developer',
            'url' => 'https://remoteok.com/remote-jobs/500',
            'tags' => 'laravel, backend',
            'posted_at' => now(),
            'status' => FreelanceJobStatus::New,
        ]);

        $this->getJson(route('activities.spin'))
            ->assertStatus(200)
            ->assertJson([
                'new_jobs_count' => 1,
                'smart_nudge' => 'Ada 1 proyek baru! Apply minimal 1 proyek dulu (15 menit)',
            ])
            ->assertJsonStructure([
                'activity' => ['id', 'title', 'category', 'duration_mins', 'reward_mins'],
            ]);
    }

    public function test_reply_queue_orders_client_priority_first_and_marks_replied(): void
    {
        $this->postJson(route('reply-queues.store'), [
            'contact_name' => 'Teman Kampus',
            'platform' => 'WhatsApp',
            'priority' => ReplyPriority::Normal->value,
        ])->assertStatus(201);

        $this->postJson(route('reply-queues.store'), [
            'contact_name' => 'Bu Sari Client',
            'platform' => 'Email',
            'priority' => ReplyPriority::Client->value,
        ])->assertStatus(201);

        $ordered = ReplyQueue::query()->pending()->clientFirst()->get();
        $this->assertSame('Bu Sari Client', $ordered->first()->contact_name);

        $clientChat = $ordered->first();
        $this->postJson(route('reply-queues.reply', $clientChat))
            ->assertStatus(200);

        $this->assertDatabaseHas('reply_queues', [
            'id' => $clientChat->id,
            'is_replied' => true,
        ]);
    }

    public function test_freelance_radar_fetch_and_status_update_and_new_cycle_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        Http::fake([
            'https://www.reddit.com/r/forhire/new.json*' => Http::response(['data' => ['children' => []]], 200),
            'https://remoteok.com/api' => Http::response([
                ['legal' => 'notice'],
                [
                    'id' => '888',
                    'position' => 'Laravel Fullstack Dev',
                    'company' => 'CloudApp',
                    'tags' => ['laravel', 'fullstack'],
                    'epoch' => now()->subHour()->timestamp,
                    'url' => 'https://remoteok.com/remote-jobs/888',
                ],
            ], 200),
            '*' => Http::response([], 200),
        ]);

        $this->post(route('jobs.fetch'))
            ->assertRedirect(route('dashboard.index'));

        $job = FreelanceJob::query()->where('external_id', 'remoteok_888')->firstOrFail();

        $this->patchJson(route('jobs.status', $job), [
            'status' => FreelanceJobStatus::Applied->value,
        ])->assertStatus(200)
            ->assertJson(['status' => 'applied']);

        $this->assertDatabaseHas('freelance_jobs', [
            'id' => $job->id,
            'status' => 'applied',
        ]);

        $this->post(route('budget-cycles.store'), [
            'total_budget' => 500000,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(9)->toDateString(),
        ])->assertRedirect(route('dashboard.index'));

        $this->assertSame(1, BudgetCycle::query()->active()->count());
        $this->assertSame(500000, BudgetCycle::query()->active()->firstOrFail()->total_budget);
    }

    public function test_over_budget_indicator_and_transaction_deletion_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post(route('transactions.store'), [
            'type' => TransactionType::Expense->value,
            'amount' => 100000,
            'note' => 'Belanja dadakan',
        ])->assertRedirect(route('dashboard.index'));

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Melebihi Batas!')
            ->assertSee('Mode Rem');

        $tx = Transaction::query()->where('note', 'Belanja dadakan')->firstOrFail();

        $this->delete(route('transactions.destroy', $tx))
            ->assertRedirect(route('dashboard.index'));

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Aman Hari Ini');
    }

    public function test_mbanking_balance_can_be_saved_and_converted_to_seven_day_cycle(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson(route('budget-cycles.mbanking'), [
            'mbanking_balance' => 280000,
            'sync_as_budget' => false,
        ])->assertStatus(200)
            ->assertJson(['mbanking_balance' => 280000]);

        $this->assertSame(280000, BudgetCycle::query()->active()->firstOrFail()->mbanking_balance);

        $this->postJson(route('budget-cycles.mbanking'), [
            'mbanking_balance' => 420000,
            'sync_as_budget' => true,
        ])->assertStatus(200)
            ->assertJson(['mbanking_balance' => 420000]);

        $active = BudgetCycle::query()->active()->firstOrFail();
        $this->assertSame(420000, $active->total_budget);
        $this->assertSame(420000, $active->mbanking_balance);
        $this->assertSame(1, BudgetCycle::query()->active()->count());
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Estimasi Daya Tahan Saldo');
    }

    public function test_dedicated_dashboards_render_and_preserve_section_on_submit(): void
    {
        $this->seed();

        $this->get('/keuangan')
            ->assertStatus(200)
            ->assertSee('Activity Gabut')
            ->assertSee('Timeline Siklus &amp; Arus Kas', false)
            ->assertSee("initialSection: 'keuangan'", false);

        $this->get('/whatsapp')
            ->assertStatus(200)
            ->assertSee('Activity Gabut')
            ->assertSee('Timeline Alur Notifikasi')
            ->assertSee("initialSection: 'whatsapp'", false);

        $this->get('/freelance')
            ->assertStatus(200)
            ->assertSee('Activity Gabut')
            ->assertSee('Funnel Proyek &amp; Pitch Studio', false)
            ->assertSee("initialSection: 'freelance'", false);

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Poppins')
            ->assertSee('font-awesome')
            ->assertSee('fa-solid fa-house')
            ->assertSee('Scroll-Driven Interactive Timeline')
            ->assertSee('hustle-timeline');

        $this->withServerVariables(['HTTP_REFERER' => url('/keuangan')])
            ->post(route('transactions.store'), [
                'type' => 'expense',
                'amount' => 15000,
                'note' => 'Es kopi susu',
            ])
            ->assertRedirect('/keuangan');
    }
}
