<?php

namespace App\Models;

use App\Enums\BudgetCycleStatus;
use App\Enums\TransactionType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['start_date', 'end_date', 'total_budget', 'mbanking_balance', 'status'])]
class BudgetCycle extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'total_budget' => 'integer',
            'mbanking_balance' => 'integer',
            'status' => BudgetCycleStatus::class,
        ];
    }

    /**
     * Get all transactions belonging to this budget cycle.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'cycle_id');
    }

    /**
     * Scope a query to only include active budget cycles.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', BudgetCycleStatus::Active);
    }

    /**
     * Calculate Safe-to-Spend metrics for this budget cycle.
     *
     * @return array{
     *     total_budget: int,
     *     total_income: int,
     *     total_expense: int,
     *     locked_bills_total: int,
     *     sisa_saldo: int,
     *     available_balance: int,
     *     sisa_hari: int,
     *     jatah_hari_ini: int,
     *     pengeluaran_hari_ini: int,
     *     is_over_budget_today: bool
     * }
     */
    public function safeToSpendSummary(?CarbonInterface $referenceDate = null): array
    {
        $today = ($referenceDate ?? now())->copy()->startOfDay();
        $end = $this->end_date->copy()->startOfDay();

        $totalIncome = (int) $this->transactions()
            ->where('type', TransactionType::Income)
            ->sum('amount');

        $totalExpense = (int) $this->transactions()
            ->where('type', TransactionType::Expense)
            ->sum('amount');

        $pengeluaranHariIni = (int) $this->transactions()
            ->where('type', TransactionType::Expense)
            ->whereDate('created_at', $today->toDateString())
            ->sum('amount');

        $lockedBillsTotal = LockedBill::totalUnpaidAmount();
        $sisaSaldo = $this->total_budget + $totalIncome - $totalExpense;
        $availableBalance = $sisaSaldo - $lockedBillsTotal;
        $sisaHari = max(1, (int) $today->diffInDays($end, false) + 1);
        $jatahHariIni = (int) floor($availableBalance / $sisaHari);

        return [
            'total_budget' => $this->total_budget,
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'locked_bills_total' => $lockedBillsTotal,
            'sisa_saldo' => $sisaSaldo,
            'available_balance' => $availableBalance,
            'sisa_hari' => $sisaHari,
            'jatah_hari_ini' => $jatahHariIni,
            'pengeluaran_hari_ini' => $pengeluaranHariIni,
            'is_over_budget_today' => $pengeluaranHariIni > $jatahHariIni,
        ];
    }

    /**
     * Build daily Safe-to-Spend trend series, projections, and top expense leaks for charts & simulator.
     *
     * @return array{
     *     daily_series: list<array{
     *         date: string,
     *         label: string,
     *         short_day: string,
     *         expense: int,
     *         income: int,
     *         safe_limit: int,
     *         is_today: bool,
     *         is_future: bool,
     *         is_over: bool
     *     }>,
     *     max_chart_value: int,
     *     avg_daily_expense: int,
     *     projected_end_balance: int,
     *     wishlist_total: int,
     *     top_expenses: list<array{note: string, amount: int, percent: int}>
     * }
     */
    public function safeToSpendAnalytics(?CarbonInterface $referenceDate = null): array
    {
        $today = ($referenceDate ?? now())->copy()->startOfDay();
        $start = $this->start_date->copy()->startOfDay();
        $end = $this->end_date->copy()->startOfDay();

        if ($end->lessThan($start)) {
            $end = $start->copy();
        }

        $transactions = $this->transactions()->orderBy('created_at')->get();
        $tz = config('app.timezone', 'Asia/Jakarta');

        $dailyExpenses = [];
        $dailyIncomes = [];
        $preCycleAdjustment = 0;
        $totalExpense = 0;
        $wishlistTotal = 0;
        $expenseByNote = [];

        foreach ($transactions as $tx) {
            if ($tx->type === TransactionType::Wishlist && ! $tx->is_purchased) {
                $wishlistTotal += $tx->amount;

                continue;
            }

            $txDay = ($tx->created_at ?? now())->copy()->timezone($tz)->startOfDay();
            $dayKey = $txDay->toDateString();

            if ($tx->type === TransactionType::Income) {
                if ($txDay->lessThan($start)) {
                    $preCycleAdjustment += $tx->amount;
                } else {
                    $dailyIncomes[$dayKey] = ($dailyIncomes[$dayKey] ?? 0) + $tx->amount;
                }

                continue;
            }

            if ($tx->type === TransactionType::Expense) {
                $totalExpense += $tx->amount;
                $noteKey = trim($tx->note) !== '' ? trim($tx->note) : 'Pengeluaran';
                $expenseByNote[$noteKey] = ($expenseByNote[$noteKey] ?? 0) + $tx->amount;

                if ($txDay->lessThan($start)) {
                    $preCycleAdjustment -= $tx->amount;
                } else {
                    $dailyExpenses[$dayKey] = ($dailyExpenses[$dayKey] ?? 0) + $tx->amount;
                }
            }
        }

        $totalCycleDays = max(1, (int) $start->diffInDays($end) + 1);
        $windowStart = $start->copy();
        $windowEnd = $end->copy();

        if ($totalCycleDays > 14) {
            $windowStart = $today->copy()->subDays(6);
            if ($windowStart->lessThan($start)) {
                $windowStart = $start->copy();
            }
            $windowEnd = $windowStart->copy()->addDays(13);
            if ($windowEnd->greaterThan($end)) {
                $windowEnd = $end->copy();
                $candidateStart = $windowEnd->copy()->subDays(13);
                $windowStart = $candidateStart->lessThan($start) ? $start->copy() : $candidateStart;
            }
        }

        $lockedBillsTotal = LockedBill::totalUnpaidAmount();
        $runningBalance = $this->total_budget + $preCycleAdjustment - $lockedBillsTotal;
        $dailySeries = [];
        $maxChartValue = 1000;

        $cursor = $start->copy();
        while ($cursor->lessThanOrEqualTo($end)) {
            $dayKey = $cursor->toDateString();
            $dayIncome = $dailyIncomes[$dayKey] ?? 0;
            $dayExpense = $dailyExpenses[$dayKey] ?? 0;
            $remDays = max(1, (int) $cursor->diffInDays($end, false) + 1);
            $safeLimit = (int) floor(($runningBalance + $dayIncome) / $remDays);
            $isToday = $cursor->isSameDay($today);
            $isFuture = $cursor->greaterThan($today);

            if ($cursor->greaterThanOrEqualTo($windowStart) && $cursor->lessThanOrEqualTo($windowEnd)) {
                $maxChartValue = max($maxChartValue, $dayExpense, max(0, $safeLimit));
                $dailySeries[] = [
                    'date' => $dayKey,
                    'label' => $isToday ? 'Hari Ini' : $cursor->translatedFormat('d M'),
                    'short_day' => $isToday ? 'Now' : $cursor->translatedFormat('D'),
                    'expense' => $dayExpense,
                    'income' => $dayIncome,
                    'safe_limit' => $safeLimit,
                    'is_today' => $isToday,
                    'is_future' => $isFuture,
                    'is_over' => ! $isFuture && $dayExpense > $safeLimit,
                ];
            }

            $runningBalance += $dayIncome - $dayExpense;
            $cursor->addDay();
        }

        $elapsedDays = max(1, min($totalCycleDays, (int) $start->diffInDays($today, false) + 1));
        $avgDailyExpense = (int) round($totalExpense / $elapsedDays);
        $summary = $this->safeToSpendSummary($referenceDate);
        $projectedEndBalance = $summary['available_balance'] - ($avgDailyExpense * max(0, $summary['sisa_hari'] - 1));

        arsort($expenseByNote);
        $topExpenses = [];
        foreach (array_slice($expenseByNote, 0, 3, true) as $note => $amount) {
            $topExpenses[] = [
                'note' => $note,
                'amount' => $amount,
                'percent' => $totalExpense > 0 ? (int) round(($amount / $totalExpense) * 100) : 0,
            ];
        }

        return [
            'daily_series' => $dailySeries,
            'max_chart_value' => $maxChartValue,
            'avg_daily_expense' => $avgDailyExpense,
            'projected_end_balance' => $projectedEndBalance,
            'wishlist_total' => $wishlistTotal,
            'top_expenses' => $topExpenses,
        ];
    }
}
