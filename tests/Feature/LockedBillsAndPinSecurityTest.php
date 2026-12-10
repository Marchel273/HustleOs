<?php

namespace Tests\Feature;

use App\Enums\BudgetCycleStatus;
use App\Enums\TransactionType;
use App\Models\BudgetCycle;
use App\Models\LockedBill;
use App\Models\SecuritySetting;
use App\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class LockedBillsAndPinSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_locked_bills_can_be_created_paid_atomically_reopened_and_deleted(): void
    {
        $cycle = BudgetCycle::query()->create([
            'start_date' => today(),
            'end_date' => today()->addDays(6),
            'total_budget' => 700000,
            'status' => BudgetCycleStatus::Active,
        ]);

        $storeResponse = $this->post(route('locked-bills.store'), [
            'title' => 'Kosan Bulan Ini',
            'amount' => 280000,
            'due_day' => 5,
        ]);

        $storeResponse->assertRedirect();

        $bill = LockedBill::query()
            ->where('title', 'Kosan Bulan Ini')
            ->firstOrFail();

        $this->assertFalse($bill->is_paid);
        $this->assertSame(280000, $bill->amount);
        $this->assertSame(5, $bill->due_day);

        // Unpaid locked bill reserves 280.000 from 700.000 => 420.000 available => 60.000/day
        $financePage = $this->get(route('dashboard.keuangan'));
        $financePage->assertOk()
            ->assertSee('Kosan Bulan Ini')
            ->assertSee('Rp 280.000')
            ->assertSee('Rp 420.000')
            ->assertSee('Rp 60.000')
            ->assertSee('Bayar &amp; Catat Keluar', false);

        // Pay atomically: marks bill paid and creates a matching Expense transaction
        $payResponse = $this->post(route('locked-bills.pay', $bill));
        $payResponse->assertRedirect();

        $bill->refresh();
        $this->assertTrue($bill->is_paid);
        $this->assertNotNull($bill->paid_at);

        $expense = Transaction::query()
            ->where('cycle_id', $cycle->id)
            ->where('type', TransactionType::Expense)
            ->where('amount', 280000)
            ->first();

        $this->assertNotNull($expense);

        // Allowance stays steady at 60.000/day after bill is converted to expense
        $cycle->refresh();
        $summaryAfterPay = $cycle->safeToSpendSummary();
        $this->assertSame(420000, $summaryAfterPay['sisa_saldo']);
        $this->assertSame(0, $summaryAfterPay['locked_bills_total']);
        $this->assertSame(420000, $summaryAfterPay['available_balance']);
        $this->assertSame(60000, $summaryAfterPay['jatah_hari_ini']);

        // Reopen bill for next cycle
        $reopenResponse = $this->post(route('locked-bills.reopen', $bill));
        $reopenResponse->assertRedirect();

        $bill->refresh();
        $this->assertFalse($bill->is_paid);
        $this->assertNull($bill->paid_at);

        // Delete bill
        $deleteResponse = $this->delete(route('locked-bills.destroy', $bill));
        $deleteResponse->assertRedirect();

        $this->assertDatabaseMissing('locked_bills', [
            'id' => $bill->id,
        ]);
    }

    public function test_pin_can_be_configured_locks_workspace_and_redirects_until_unlocked(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Fresh state has PIN disabled so dashboard is accessible
        $this->get(route('dashboard.index'))->assertOk();

        // Confirmation mismatch must fail
        $this->postJson(route('security.pin.update'), [
            'pin' => '2580',
            'pin_confirmation' => '9999',
        ])->assertStatus(422);

        // Enable 4-digit PIN
        $enableResponse = $this->postJson(route('security.pin.update'), [
            'pin' => '2580',
            'pin_confirmation' => '2580',
        ]);

        $enableResponse->assertOk()
            ->assertJson([
                'pin_enabled' => true,
            ]);

        $this->assertTrue(SecuritySetting::current()->isLockActive());

        // Lock workspace session explicitly
        $lockResponse = $this->post(route('security.lock'));
        $lockResponse->assertRedirect(route('lock.show'));

        // All workspace pages redirect to lock screen when locked
        $this->get(route('dashboard.index'))->assertRedirect(route('lock.show'));
        $this->get(route('dashboard.keuangan'))->assertRedirect(route('lock.show'));
        $this->get(route('dashboard.whatsapp'))->assertRedirect(route('lock.show'));
        $this->get(route('dashboard.freelance'))->assertRedirect(route('lock.show'));

        // AJAX endpoints return 423 Locked when session is locked
        $this->postJson(route('locked-bills.store'), [
            'title' => 'Listrik',
            'amount' => 150000,
        ])->assertStatus(423)
            ->assertJson([
                'locked' => true,
            ]);

        // External /api routes remain exempt from web PIN lock
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');
        $this->withToken('secret-wa-token')
            ->getJson(route('api.whatsapp.status'))
            ->assertOk();

        // Lock screen renders properly with HustleOS boot splash & new SVG favicon
        $this->get(route('lock.show'))
            ->assertOk()
            ->assertSee('Hustle')
            ->assertSee('OS')
            ->assertSee('hustle-boot-overlay')
            ->assertSee('/favicon.svg');

        // Wrong PIN is rejected
        $this->postJson(route('lock.unlock'), [
            'pin' => '1111',
        ])->assertStatus(422);

        $this->get(route('dashboard.keuangan'))->assertRedirect(route('lock.show'));

        // Correct PIN unlocks session and resumes intended URL (/keuangan)
        $unlockResponse = $this->post(route('lock.unlock'), [
            'pin' => '2580',
        ]);
        $unlockResponse->assertRedirect(route('dashboard.keuangan'));

        $this->get(route('dashboard.keuangan'))->assertOk();

        // Wrong current_pin cannot disable PIN
        $this->deleteJson(route('security.pin.disable'), [
            'current_pin' => '0000',
        ])->assertStatus(422);

        // Valid current_pin disables PIN cleanly
        $this->deleteJson(route('security.pin.disable'), [
            'current_pin' => '2580',
        ])->assertOk()
            ->assertJson([
                'pin_enabled' => false,
            ]);

        $this->assertFalse(SecuritySetting::current()->fresh()->isLockActive());

        // Locking when PIN is disabled informs user cleanly
        $this->postJson(route('security.lock'))->assertStatus(422);
    }

    public function test_pin_unlock_is_rate_limited_against_brute_force(): void
    {
        $this->postJson(route('security.pin.update'), [
            'pin' => '4321',
            'pin_confirmation' => '4321',
        ])->assertOk();

        $this->post(route('security.lock'))->assertRedirect(route('lock.show'));

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson(route('lock.unlock'), [
                'pin' => '0000',
            ])->assertStatus(422);
        }

        $this->postJson(route('lock.unlock'), [
            'pin' => '0000',
        ])->assertStatus(429);
    }

    public function test_trusted_proxy_headers_preserve_https_urls_for_custom_domain(): void
    {
        $this->postJson(route('security.pin.update'), [
            'pin' => '2580',
            'pin_confirmation' => '2580',
        ])->assertOk();

        $this->post(route('security.lock'))->assertRedirect(route('lock.show'));

        $response = $this->withHeaders([
            'Host' => 'hustle.example.com',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'hustle.example.com',
            'X-Forwarded-Port' => '443',
        ])->get('http://hustle.example.com/');

        $response->assertRedirect('https://hustle.example.com/lock');

        $lockPage = $this->withHeaders([
            'Host' => 'hustle.example.com',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'hustle.example.com',
            'X-Forwarded-Port' => '443',
        ])->get('http://hustle.example.com/lock');

        $lockPage->assertOk()
            ->assertSee('action="https://hustle.example.com/lock/unlock"', false);
    }
}
