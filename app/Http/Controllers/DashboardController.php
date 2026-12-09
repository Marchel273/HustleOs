<?php

namespace App\Http\Controllers;

use App\Enums\ActivityCategory;
use App\Enums\BudgetCycleStatus;
use App\Enums\FreelanceJobStatus;
use App\Enums\ReplyPriority;
use App\Enums\TransactionType;
use App\Models\Activity;
use App\Models\BudgetCycle;
use App\Models\ChatbotRule;
use App\Models\ChatbotSetting;
use App\Models\FreelanceJob;
use App\Models\FreelanceRadarSetting;
use App\Models\LockedBill;
use App\Models\ReplyQueue;
use App\Models\RoutineAnchor;
use App\Models\SecuritySetting;
use App\Models\Transaction;
use App\Services\FreelanceJobFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Render the Personal Life & Hustle Workspace across Portal, Keuangan, WhatsApp, and Freelance dashboards.
     */
    public function index(Request $request, string $section = 'portal'): View
    {
        $allowedSections = ['portal', 'keuangan', 'whatsapp', 'freelance'];
        $requestedSection = (string) $request->query('section', $section);
        $activeSection = in_array($requestedSection, $allowedSections, true) ? $requestedSection : 'portal';
        $activeCycle = BudgetCycle::query()
            ->active()
            ->latest('id')
            ->first();

        $lockedBills = LockedBill::query()
            ->orderBy('is_paid')
            ->orderByRaw('CASE WHEN due_day IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_day')
            ->latest('id')
            ->get();

        $lockedBillsTotal = $lockedBills
            ->where('is_paid', false)
            ->sum('amount');

        $budgetSummary = $activeCycle !== null
            ? $activeCycle->safeToSpendSummary()
            : [
                'total_budget' => 0,
                'total_income' => 0,
                'total_expense' => 0,
                'locked_bills_total' => $lockedBillsTotal,
                'sisa_saldo' => 0,
                'available_balance' => -$lockedBillsTotal,
                'sisa_hari' => 1,
                'jatah_hari_ini' => 0,
                'pengeluaran_hari_ini' => 0,
                'is_over_budget_today' => false,
            ];

        $budgetAnalytics = $activeCycle !== null
            ? $activeCycle->safeToSpendAnalytics()
            : [
                'daily_series' => [],
                'max_chart_value' => 1000,
                'avg_daily_expense' => 0,
                'projected_end_balance' => 0,
                'wishlist_total' => 0,
                'top_expenses' => [],
            ];

        $wishlistItems = $activeCycle !== null
            ? $activeCycle->transactions()
                ->where('type', TransactionType::Wishlist)
                ->where('is_purchased', false)
                ->orderBy('unlock_at')
                ->get()
            : collect();

        $recentTransactions = $activeCycle !== null
            ? $activeCycle->transactions()
                ->whereIn('type', [TransactionType::Expense, TransactionType::Income])
                ->latest('id')
                ->limit(6)
                ->get()
            : collect();

        $routines = RoutineAnchor::query()
            ->orderBy('target_time')
            ->get();

        $replyQueues = ReplyQueue::query()
            ->pending()
            ->clientFirst()
            ->get();

        $radarSetting = FreelanceRadarSetting::current();

        $activeStatuses = [
            FreelanceJobStatus::New,
            FreelanceJobStatus::Applied,
            FreelanceJobStatus::Interview,
        ];

        $freelanceJobs = FreelanceJob::query()
            ->whereIn('status', $activeStatuses)
            ->orderByRaw('CASE WHEN posted_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('posted_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (FreelanceJob $job): array => $this->serializeJob($job, $radarSetting))
            ->filter(static fn (array $job): bool => ! $job['is_blocked'])
            ->values()
            ->all();

        $dealJobsCount = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::Deal)
            ->count();

        $newJobsCount = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::New)
            ->count();

        $lastSyncedAt = Cache::get('freelance_radar_last_sync');

        $activities = Activity::query()->orderBy('id')->get();
        $chatbotSettings = ChatbotSetting::current();
        $chatbotRules = ChatbotRule::query()->orderBy('id')->get();
        $securitySetting = SecuritySetting::current();

        return view('dashboard', [
            'activeSection' => $activeSection,
            'activeCycle' => $activeCycle,
            'budgetSummary' => $budgetSummary,
            'budgetAnalytics' => $budgetAnalytics,
            'lockedBills' => $lockedBills,
            'lockedBillsTotal' => $lockedBillsTotal,
            'wishlistItems' => $wishlistItems,
            'recentTransactions' => $recentTransactions,
            'routines' => $routines,
            'replyQueues' => $replyQueues,
            'freelanceJobs' => $freelanceJobs,
            'radarSetting' => $radarSetting,
            'newJobsCount' => $newJobsCount,
            'dealJobsCount' => $dealJobsCount,
            'lastSyncedAt' => is_string($lastSyncedAt) ? $lastSyncedAt : null,
            'activities' => $activities,
            'activitiesCount' => $activities->count(),
            'whatsappWebhookConfigured' => filled(config('services.whatsapp_webhook.token')),
            'chatbotSettings' => $chatbotSettings,
            'chatbotRules' => $chatbotRules,
            'pinEnabled' => $securitySetting->isLockActive(),
        ]);
    }

    /**
     * Store a new expense, income, or 48-hour wishlist transaction.
     */
    public function storeTransaction(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(TransactionType::class)],
            'amount' => ['required', 'integer', 'min:1'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $activeCycle = BudgetCycle::query()
            ->active()
            ->latest('id')
            ->first();

        if ($activeCycle === null) {
            $activeCycle = BudgetCycle::query()->create([
                'start_date' => today(),
                'end_date' => today()->addDays(6),
                'total_budget' => 350000,
                'status' => BudgetCycleStatus::Active,
            ]);
        }

        $type = TransactionType::from($validated['type']);

        $transaction = Transaction::query()->create([
            'cycle_id' => $activeCycle->id,
            'type' => $type,
            'amount' => (int) $validated['amount'],
            'note' => trim($validated['note']),
            'unlock_at' => $type === TransactionType::Wishlist ? now()->addHours(48) : null,
            'is_purchased' => false,
        ]);

        $message = match ($type) {
            TransactionType::Expense => 'Pengeluaran dicatat.',
            TransactionType::Income => 'Pemasukan ditambahkan ke siklus.',
            TransactionType::Wishlist => 'Masuk Wishlist! Tahan dulu 48 jam.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'transaction' => $transaction,
                'summary' => $activeCycle->safeToSpendSummary(),
            ], 201);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Convert an unlocked wishlist item into an actual expense.
     */
    public function purchaseWishlist(Request $request, Transaction $transaction): RedirectResponse|JsonResponse
    {
        if ($transaction->type !== TransactionType::Wishlist || $transaction->is_purchased) {
            $errorMessage = 'Item wishlist ini sudah diproses atau bukan wishlist.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $errorMessage], 422);
            }

            return $this->redirectAfterMutation($request)->with('error', $errorMessage);
        }

        if (! $transaction->isUnlocked()) {
            $errorMessage = 'Sabar! Belum 48 jam, tombol beli masih terkunci.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $errorMessage], 422);
            }

            return $this->redirectAfterMutation($request)->with('error', $errorMessage);
        }

        $transaction->forceFill([
            'type' => TransactionType::Expense,
            'is_purchased' => true,
            'created_at' => now(),
        ])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Wishlist dibeli dan dicatat sebagai pengeluaran hari ini.',
                'transaction' => $transaction,
                'summary' => $transaction->cycle->safeToSpendSummary(),
            ]);
        }

        return $this->redirectAfterMutation($request)->with('status', 'Wishlist dibeli dan masuk pengeluaran hari ini.');
    }

    /**
     * Delete a transaction or cancel a wishlist item.
     */
    public function destroyTransaction(Request $request, Transaction $transaction): RedirectResponse|JsonResponse
    {
        $wasWishlist = $transaction->type === TransactionType::Wishlist;
        $transaction->delete();

        $message = $wasWishlist
            ? 'Wishlist dibatalkan — dompet terselamatkan!'
            : 'Transaksi dihapus.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Start a new active budget cycle and complete previous active cycles.
     */
    public function storeBudgetCycle(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'total_budget' => ['required', 'integer', 'min:1000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        BudgetCycle::query()
            ->where('status', BudgetCycleStatus::Active)
            ->update(['status' => BudgetCycleStatus::Completed->value]);

        BudgetCycle::query()->create([
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'total_budget' => (int) $validated['total_budget'],
            'status' => BudgetCycleStatus::Active,
        ]);

        return $this->redirectAfterMutation($request)->with('status', 'Siklus budget baru dimulai!');
    }

    /**
     * Save the user's current m-Banking balance and optionally turn it into a 7-day budget cycle.
     */
    public function updateMbankingBalance(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'mbanking_balance' => ['required', 'integer', 'min:0'],
            'sync_as_budget' => ['nullable', 'boolean'],
        ]);

        $balance = (int) $validated['mbanking_balance'];
        $syncAsBudget = (bool) ($validated['sync_as_budget'] ?? false);

        $activeCycle = BudgetCycle::query()
            ->active()
            ->latest('id')
            ->first();

        if ($syncAsBudget) {
            if ($balance < 1000) {
                $error = 'Minimal saldo Rp 1.000 untuk dijadikan siklus budget 7 hari.';

                if ($request->expectsJson()) {
                    return response()->json(['message' => $error], 422);
                }

                return redirect()->route('dashboard.index')->with('error', $error);
            }

            BudgetCycle::query()
                ->where('status', BudgetCycleStatus::Active)
                ->update(['status' => BudgetCycleStatus::Completed->value]);

            BudgetCycle::query()->create([
                'start_date' => today(),
                'end_date' => today()->addDays(6),
                'total_budget' => $balance,
                'mbanking_balance' => $balance,
                'status' => BudgetCycleStatus::Active,
            ]);

            $message = 'Saldo m-Banking dijadikan siklus budget 7 hari mulai hari ini!';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'mbanking_balance' => $balance]);
            }

            return redirect()->route('dashboard.index')->with('status', $message);
        }

        if ($activeCycle === null) {
            $activeCycle = BudgetCycle::query()->create([
                'start_date' => today(),
                'end_date' => today()->addDays(6),
                'total_budget' => max(1000, $balance),
                'mbanking_balance' => $balance,
                'status' => BudgetCycleStatus::Active,
            ]);
        } else {
            $activeCycle->update([
                'mbanking_balance' => $balance,
            ]);
        }

        $message = 'Saldo m-Banking tersimpan!';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'mbanking_balance' => $balance,
            ]);
        }

        return redirect()->route('dashboard.index')->with('status', $message);
    }

    /**
     * Store a new locked bill that is reserved outside daily Safe-to-Spend allowance.
     */
    public function storeLockedBill(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
        ]);

        $bill = LockedBill::query()->create([
            'title' => trim($validated['title']),
            'amount' => (int) $validated['amount'],
            'due_day' => isset($validated['due_day']) ? (int) $validated['due_day'] : null,
            'is_paid' => false,
        ]);

        $message = "Tagihan terkunci \"{$bill->title}\" ditambahkan & langsung dipisahkan dari jatah harian.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'bill' => $bill], 201);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Mark a locked bill as paid and log it as an expense inside the active cycle.
     */
    public function payLockedBill(Request $request, LockedBill $lockedBill): RedirectResponse|JsonResponse
    {
        if ($lockedBill->is_paid) {
            $info = "Tagihan \"{$lockedBill->title}\" sudah ditandai lunas.";

            return $request->expectsJson()
                ? response()->json(['message' => $info, 'bill' => $lockedBill])
                : $this->redirectAfterMutation($request)->with('status', $info);
        }

        DB::transaction(function () use ($lockedBill): void {
            $lockedBill->update([
                'is_paid' => true,
                'paid_at' => now(),
            ]);

            $activeCycle = BudgetCycle::query()
                ->active()
                ->latest('id')
                ->first();

            if ($activeCycle !== null) {
                $activeCycle->transactions()->create([
                    'type' => TransactionType::Expense,
                    'amount' => $lockedBill->amount,
                    'note' => "Tagihan: {$lockedBill->title}",
                ]);
            }
        });

        $message = "Tagihan \"{$lockedBill->title}\" lunas & dicatat ke pengeluaran!";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'bill' => $lockedBill->fresh()]);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Reopen a previously paid locked bill so it is reserved again for the next cycle.
     */
    public function reopenLockedBill(Request $request, LockedBill $lockedBill): RedirectResponse|JsonResponse
    {
        $lockedBill->update([
            'is_paid' => false,
            'paid_at' => null,
        ]);

        $message = "Tagihan \"{$lockedBill->title}\" dibuka kembali dan ditahan di dana terkunci.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'bill' => $lockedBill->fresh()]);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Delete a locked bill entry.
     */
    public function destroyLockedBill(Request $request, LockedBill $lockedBill): RedirectResponse|JsonResponse
    {
        $title = $lockedBill->title;
        $lockedBill->delete();

        $message = "Tagihan \"{$title}\" dihapus.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return $this->redirectAfterMutation($request)->with('status', $message);
    }

    /**
     * Toggle a routine anchor completion status for today.
     */
    public function toggleRoutine(Request $request, RoutineAnchor $routineAnchor): RedirectResponse|JsonResponse
    {
        $completedToday = ! $routineAnchor->isCompletedToday();

        $routineAnchor->update([
            'last_completed_date' => $completedToday ? today()->toDateString() : null,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $routineAnchor->id,
                'completed_today' => $completedToday,
                'last_completed_date' => $routineAnchor->last_completed_date?->toDateString(),
            ]);
        }

        return redirect()->route('dashboard.index')->with(
            'status',
            $completedToday
                ? "{$routineAnchor->title} selesai hari ini!"
                : "{$routineAnchor->title} ditandai belum selesai.",
        );
    }

    /**
     * Pick a weighted random activity for the Activity Roulette.
     */
    public function spinActivity(): JsonResponse
    {
        $activities = Activity::query()->get();

        if ($activities->isEmpty()) {
            return response()->json([
                'activity' => null,
                'new_jobs_count' => 0,
                'smart_nudge' => null,
            ], 404);
        }

        $newJobsCount = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::New)
            ->count();

        $weightedPool = collect();

        foreach ($activities as $activity) {
            $weight = ($newJobsCount > 0 && $activity->category === ActivityCategory::ApplyJob) ? 4 : 1;

            for ($i = 0; $i < $weight; $i++) {
                $weightedPool->push($activity);
            }
        }

        /** @var Activity $picked */
        $picked = $weightedPool->random();

        $smartNudge = $newJobsCount > 0
            ? "Ada {$newJobsCount} proyek baru! Apply minimal 1 proyek dulu (15 menit)"
            : null;

        return response()->json([
            'activity' => [
                'id' => $picked->id,
                'title' => $picked->title,
                'category' => $picked->category->value,
                'category_label' => $picked->category->label(),
                'duration_mins' => $picked->duration_mins,
                'reward_mins' => $picked->reward_mins,
            ],
            'new_jobs_count' => $newJobsCount,
            'smart_nudge' => $smartNudge,
        ]);
    }

    /**
     * Return pending reply queue items ordered with clients first.
     */
    public function listReplyQueues(): JsonResponse
    {
        $items = ReplyQueue::query()
            ->pending()
            ->clientFirst()
            ->get()
            ->map(fn (ReplyQueue $item): array => $item->toQueuePayload())
            ->values();

        return response()->json([
            'items' => $items,
        ]);
    }

    /**
     * Add a new unreplied chat item to the Reply Queue.
     */
    public function storeReplyQueue(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'contact_name' => ['required', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:50'],
            'phone_number' => ['nullable', 'string', 'max:32'],
            'last_message' => ['nullable', 'string', 'max:500'],
            'priority' => ['required', Rule::enum(ReplyPriority::class)],
        ]);

        $platform = trim((string) ($validated['platform'] ?? ''));
        $resolvedPlatform = $platform !== '' ? $platform : 'WhatsApp';
        $normalizedPhone = ReplyQueue::normalizePhoneNumber($validated['phone_number'] ?? null);
        $lastMessage = trim((string) ($validated['last_message'] ?? ''));

        $replyQueue = ReplyQueue::query()->create([
            'contact_name' => trim($validated['contact_name']),
            'platform' => $resolvedPlatform,
            'phone_number' => $normalizedPhone,
            'last_message' => $lastMessage !== '' ? $lastMessage : null,
            'external_chat_id' => ($resolvedPlatform === 'WhatsApp' && $normalizedPhone !== null)
                ? $normalizedPhone.'@c.us'
                : null,
            'priority' => ReplyPriority::from($validated['priority']),
            'is_replied' => false,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Chat masuk antrean balas.',
                'item' => $replyQueue->toQueuePayload(),
            ], 201);
        }

        return redirect()->route('dashboard.index')->with('status', 'Chat masuk ke daftar balas.');
    }

    /**
     * Mark a reply queue entry as replied.
     */
    public function markAsReplied(Request $request, ReplyQueue $replyQueue): RedirectResponse|JsonResponse
    {
        $replyQueue->update([
            'is_replied' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Chat ditandai sudah dibalas.',
                'id' => $replyQueue->id,
            ]);
        }

        return redirect()->route('dashboard.index')->with('status', "Chat {$replyQueue->contact_name} selesai dibalas!");
    }

    /**
     * Real-time monitor endpoint for the Freelance Radar dashboard.
     */
    public function liveMonitorJobs(Request $request, FreelanceJobFetcher $fetcher): JsonResponse
    {
        $force = $request->boolean('force');
        $lastSyncIso = Cache::get('freelance_radar_last_sync');
        $shouldRefresh = $force;

        if (! $shouldRefresh) {
            if (! is_string($lastSyncIso) || $lastSyncIso === '') {
                $shouldRefresh = true;
            } else {
                $shouldRefresh = Carbon::parse($lastSyncIso)->lt(now()->subSeconds(45));
            }
        }

        $syncResult = null;
        if ($shouldRefresh) {
            $syncResult = $fetcher->fetchAll();
            $lastSyncIso = $syncResult['fetched_at'];
        }

        return response()->json($this->buildLiveJobsPayload(
            lastSyncIso: is_string($lastSyncIso) ? $lastSyncIso : now()->toIso8601String(),
            syncResult: $syncResult,
        ));
    }

    /**
     * Manually trigger freelance job fetching from the dashboard UI.
     */
    public function fetchJobs(Request $request, FreelanceJobFetcher $fetcher): RedirectResponse|JsonResponse
    {
        $result = $fetcher->fetchAll();

        $summary = "Scan web selesai: {$result['total_upserted']} proyek diproses ({$result['newly_added']} baru ditemukan).";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $summary,
                'result' => $result,
                ...$this->buildLiveJobsPayload($result['fetched_at'], $result),
            ]);
        }

        $redirect = $this->redirectAfterMutation($request)->with('status', $summary);

        if ($result['warnings'] !== []) {
            $redirect->with('warning', implode(' ', $result['warnings']));
        }

        return $redirect;
    }

    /**
     * Build a consistent JSON payload for live Freelance Radar polling & scans.
     *
     * @param  array<string, mixed>|null  $syncResult
     * @return array<string, mixed>
     */
    private function buildLiveJobsPayload(?string $lastSyncIso, ?array $syncResult = null): array
    {
        $radarSetting = FreelanceRadarSetting::current();

        $activeStatuses = [
            FreelanceJobStatus::New,
            FreelanceJobStatus::Applied,
            FreelanceJobStatus::Interview,
        ];

        $jobs = FreelanceJob::query()
            ->whereIn('status', $activeStatuses)
            ->orderByRaw('CASE WHEN posted_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('posted_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (FreelanceJob $job): array => $this->serializeJob($job, $radarSetting))
            ->filter(static fn (array $job): bool => ! $job['is_blocked'])
            ->values()
            ->all();

        $newCount = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::New)
            ->count();

        $dealCount = FreelanceJob::query()
            ->where('status', FreelanceJobStatus::Deal)
            ->count();

        return [
            'jobs' => $jobs,
            'new_count' => $newCount,
            'deal_count' => $dealCount,
            'newly_added' => (int) ($syncResult['newly_added'] ?? 0),
            'newly_added_ids' => $syncResult['newly_added_ids'] ?? [],
            'newly_added_titles' => $syncResult['newly_added_titles'] ?? [],
            'wa_alerts_sent' => (int) ($syncResult['wa_alerts_sent'] ?? 0),
            'blocked_skipped' => (int) ($syncResult['blocked_skipped'] ?? 0),
            'source_counts' => $syncResult['sources'] ?? Cache::get('freelance_radar_sources', []),
            'last_synced_at' => $lastSyncIso,
            'last_synced_human' => $lastSyncIso !== null ? Carbon::parse($lastSyncIso)->diffForHumans() : 'Belum sync',
            'warnings' => $syncResult['warnings'] ?? [],
        ];
    }

    /**
     * Format a FreelanceJob row with skill match scores and follow-up telemetry.
     *
     * @return array<string, mixed>
     */
    private function serializeJob(FreelanceJob $job, FreelanceRadarSetting $setting): array
    {
        $eval = $setting->evaluateText($job->title, $job->tags);

        return [
            'id' => $job->id,
            'external_id' => $job->external_id,
            'source' => $job->source,
            'title' => $job->title,
            'url' => $job->url,
            'tags' => $job->tagList(),
            'posted_human' => $job->posted_at?->diffForHumans() ?? 'Waktu tidak diketahui',
            'is_fresh' => $job->isFresh(),
            'status' => $job->status->value,
            'match_score' => $eval['score'],
            'matched_skills' => $eval['matched_keywords'],
            'is_super_match' => ! $eval['is_blocked'] && $eval['score'] >= max(1, $setting->min_match_score),
            'is_blocked' => $eval['is_blocked'],
            'wa_alerted' => $job->wa_alerted_at !== null,
            'needs_follow_up' => $job->needsFollowUp($setting->follow_up_after_days),
            'days_since_applied' => $job->daysSinceApplied(),
        ];
    }

    /**
     * Save personal Freelance Radar skill filters, blacklist, and WA alert preferences.
     */
    public function updateRadarSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_keywords' => ['nullable', 'string', 'max:500'],
            'blocked_keywords' => ['nullable', 'string', 'max:500'],
            'whatsapp_alerts_enabled' => ['required', 'boolean'],
            'alert_phone_number' => ['nullable', 'string', 'max:32'],
            'only_fresh_under_hours' => ['required', 'integer', 'min:1', 'max:48'],
            'min_match_score' => ['required', 'integer', 'min:1', 'max:5'],
            'follow_up_after_days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        $rawPhone = trim((string) ($validated['alert_phone_number'] ?? ''));
        $normalizedPhone = $rawPhone !== '' ? ReplyQueue::normalizePhoneNumber($rawPhone) : null;

        if ($rawPhone !== '' && $normalizedPhone === null) {
            return response()->json([
                'message' => 'Format nomor WhatsApp tidak valid. Gunakan 0812... atau 62812...',
            ], 422);
        }

        if ($validated['whatsapp_alerts_enabled'] && $normalizedPhone === null) {
            return response()->json([
                'message' => 'Masukkan nomor WhatsApp tujuan sebelum mengaktifkan Alert WA Otomatis.',
            ], 422);
        }

        $setting = FreelanceRadarSetting::current();
        $setting->update([
            'target_keywords' => trim((string) ($validated['target_keywords'] ?? '')),
            'blocked_keywords' => trim((string) ($validated['blocked_keywords'] ?? '')),
            'whatsapp_alerts_enabled' => (bool) $validated['whatsapp_alerts_enabled'],
            'alert_phone_number' => $normalizedPhone,
            'only_fresh_under_hours' => (int) $validated['only_fresh_under_hours'],
            'min_match_score' => (int) $validated['min_match_score'],
            'follow_up_after_days' => (int) $validated['follow_up_after_days'],
        ]);

        $lastSyncIso = Cache::get('freelance_radar_last_sync');

        return response()->json([
            'message' => 'Filter skill & pengaturan Alert WA disimpan!',
            'settings' => $setting->fresh(),
            ...$this->buildLiveJobsPayload(is_string($lastSyncIso) ? $lastSyncIso : null),
        ]);
    }

    /**
     * Send an instant test WhatsApp alert for Freelance Radar via WAHA.
     */
    public function testRadarAlert(FreelanceJobFetcher $fetcher): JsonResponse
    {
        $setting = FreelanceRadarSetting::current();
        $result = $fetcher->sendTestAlert($setting);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Reset the follow-up timer for an applied freelance job after reaching out again.
     */
    public function snoozeFollowUp(FreelanceJob $freelanceJob): JsonResponse
    {
        $freelanceJob->update([
            'applied_at' => now(),
        ]);

        return response()->json([
            'message' => 'Pengingat follow-up ditandai selesai / di-reset.',
            'id' => $freelanceJob->id,
            'needs_follow_up' => false,
            'days_since_applied' => 0,
        ]);
    }

    /**
     * Redirect back to the originating dashboard section when applicable.
     */
    private function redirectAfterMutation(Request $request): RedirectResponse
    {
        $refererPath = parse_url((string) $request->headers->get('referer', ''), PHP_URL_PATH);

        if (in_array($refererPath, ['/keuangan', '/whatsapp', '/freelance'], true)) {
            return redirect()->to($refererPath);
        }

        return redirect()->route('dashboard.index');
    }

    /**
     * Update the status of a freelance job listing.
     */
    public function updateJobStatus(Request $request, FreelanceJob $freelanceJob): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(FreelanceJobStatus::class)],
        ]);

        $status = FreelanceJobStatus::from($validated['status']);

        $payload = [
            'status' => $status,
        ];

        if ($status === FreelanceJobStatus::Applied) {
            $payload['applied_at'] = $freelanceJob->applied_at ?? now();
        } elseif ($status === FreelanceJobStatus::New) {
            $payload['applied_at'] = null;
        }

        $freelanceJob->update($payload);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Status lowongan diubah ke {$status->label()}.",
                'id' => $freelanceJob->id,
                'status' => $status->value,
                'status_label' => $status->label(),
            ]);
        }

        return redirect()->route('dashboard.index')->with('status', "Status lowongan diubah ke {$status->label()}.");
    }
}
