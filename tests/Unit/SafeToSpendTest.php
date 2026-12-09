<?php

namespace Tests\Unit;

use App\Enums\BudgetCycleStatus;
use App\Enums\TransactionType;
use App\Models\BudgetCycle;
use App\Models\LockedBill;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafeToSpendTest extends TestCase
{
    use RefreshDatabase;

    public function test_safe_to_spend_calculates_daily_allowance_and_ignores_unpurchased_wishlist(): void
    {
        $cycle = BudgetCycle::query()->create([
            'start_date' => today(),
            'end_date' => today()->addDays(6),
            'total_budget' => 350000,
            'status' => BudgetCycleStatus::Active,
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Income,
            'amount' => 70000,
            'note' => 'Bonus kecil',
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Expense,
            'amount' => 35000,
            'note' => 'Makan siang',
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Wishlist,
            'amount' => 500000,
            'note' => 'Headset baru',
            'unlock_at' => now()->addHours(48),
            'is_purchased' => false,
        ]);

        $summary = $cycle->safeToSpendSummary();

        $this->assertSame(385000, $summary['sisa_saldo']);
        $this->assertSame(7, $summary['sisa_hari']);
        $this->assertSame(55000, $summary['jatah_hari_ini']);
        $this->assertSame(35000, $summary['pengeluaran_hari_ini']);
        $this->assertFalse($summary['is_over_budget_today']);
    }

    public function test_safe_to_spend_flags_over_budget_today_and_clamps_remaining_days_to_one(): void
    {
        $cycle = BudgetCycle::query()->create([
            'start_date' => today()->subDays(10),
            'end_date' => today()->subDays(2),
            'total_budget' => 100000,
            'status' => BudgetCycleStatus::Active,
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Expense,
            'amount' => 60000,
            'note' => 'Belanja impulsif',
        ]);

        $summary = $cycle->safeToSpendSummary();

        $this->assertSame(40000, $summary['sisa_saldo']);
        $this->assertSame(1, $summary['sisa_hari']);
        $this->assertSame(40000, $summary['jatah_hari_ini']);
        $this->assertSame(60000, $summary['pengeluaran_hari_ini']);
        $this->assertTrue($summary['is_over_budget_today']);
    }

    public function test_safe_to_spend_analytics_computes_daily_series_projection_and_top_expenses(): void
    {
        $cycle = BudgetCycle::query()->create([
            'start_date' => today(),
            'end_date' => today()->addDays(6),
            'total_budget' => 350000,
            'status' => BudgetCycleStatus::Active,
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Expense,
            'amount' => 30000,
            'note' => 'Makan malam',
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Expense,
            'amount' => 20000,
            'note' => 'Kopi',
        ]);

        Transaction::query()->create([
            'cycle_id' => $cycle->id,
            'type' => TransactionType::Wishlist,
            'amount' => 150000,
            'note' => 'Keyboard',
            'unlock_at' => now()->addHours(48),
            'is_purchased' => false,
        ]);

        $analytics = $cycle->safeToSpendAnalytics();

        $this->assertCount(7, $analytics['daily_series']);
        $this->assertSame(50000, $analytics['daily_series'][0]['expense']);
        $this->assertSame(50000, $analytics['daily_series'][0]['safe_limit']);
        $this->assertTrue($analytics['daily_series'][0]['is_today']);
        $this->assertFalse($analytics['daily_series'][0]['is_over']);
        $this->assertSame(50000, $analytics['avg_daily_expense']);
        $this->assertSame(0, $analytics['projected_end_balance']);
        $this->assertSame(150000, $analytics['wishlist_total']);
        $this->assertSame('Makan malam', $analytics['top_expenses'][0]['note']);
        $this->assertSame(60, $analytics['top_expenses'][0]['percent']);
    }

    public function test_safe_to_spend_reserves_unpaid_locked_bills(): void
    {
        $cycle = BudgetCycle::query()->create([
            'start_date' => today(),
            'end_date' => today()->addDays(6),
            'total_budget' => 700000,
            'status' => BudgetCycleStatus::Active,
        ]);

        LockedBill::query()->create([
            'title' => 'Kosan Bulan Ini',
            'amount' => 280000,
            'due_day' => 5,
            'is_paid' => false,
        ]);

        LockedBill::query()->create([
            'title' => 'WiFi Sudah Lunas',
            'amount' => 150000,
            'due_day' => 1,
            'is_paid' => true,
            'paid_at' => now(),
        ]);

        $summary = $cycle->safeToSpendSummary();

        $this->assertSame(700000, $summary['sisa_saldo']);
        $this->assertSame(280000, $summary['locked_bills_total']);
        $this->assertSame(420000, $summary['available_balance']);
        $this->assertSame(60000, $summary['jatah_hari_ini']);

        $analytics = $cycle->safeToSpendAnalytics();

        $this->assertSame(60000, $analytics['daily_series'][0]['safe_limit']);
        $this->assertSame(420000, $analytics['projected_end_balance']);
    }
}
