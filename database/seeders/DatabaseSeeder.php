<?php

namespace Database\Seeders;

use App\Enums\ActivityCategory;
use App\Enums\BudgetCycleStatus;
use App\Enums\ChatbotTriggerType;
use App\Enums\ReplyPriority;
use App\Enums\TransactionType;
use App\Models\Activity;
use App\Models\BudgetCycle;
use App\Models\ChatbotRule;
use App\Models\ChatbotSetting;
use App\Models\ReplyQueue;
use App\Models\RoutineAnchor;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'owner@hustle.local'],
            [
                'name' => 'Hustle Owner',
                'password' => 'password',
            ],
        );

        $cycle = BudgetCycle::query()->active()->first();

        if ($cycle === null) {
            $cycle = BudgetCycle::query()->create([
                'start_date' => today(),
                'end_date' => today()->addDays(6),
                'total_budget' => 350000,
                'status' => BudgetCycleStatus::Active,
            ]);

            Transaction::query()->create([
                'cycle_id' => $cycle->id,
                'type' => TransactionType::Expense,
                'amount' => 25000,
                'note' => 'Kopi & makan siang',
                'unlock_at' => null,
                'is_purchased' => false,
            ]);

            Transaction::query()->create([
                'cycle_id' => $cycle->id,
                'type' => TransactionType::Wishlist,
                'amount' => 149000,
                'note' => 'Keycaps mechanical keyboard',
                'unlock_at' => now()->addHours(48),
                'is_purchased' => false,
            ]);
        }

        if (RoutineAnchor::query()->count() === 0) {
            RoutineAnchor::query()->insert([
                [
                    'title' => 'Mandi',
                    'target_time' => '10:00:00',
                    'last_completed_date' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Makan Siang',
                    'target_time' => '12:30:00',
                    'last_completed_date' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Makan Malam',
                    'target_time' => '19:00:00',
                    'last_completed_date' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (Activity::query()->count() === 0) {
            Activity::query()->insert([
                [
                    'title' => 'Ngoding fitur web',
                    'category' => ActivityCategory::Coding->value,
                    'duration_mins' => 25,
                    'reward_mins' => 15,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Latihan chord gitar',
                    'category' => ActivityCategory::Gitar->value,
                    'duration_mins' => 15,
                    'reward_mins' => 10,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Rapihin repo GitHub',
                    'category' => ActivityCategory::Coding->value,
                    'duration_mins' => 20,
                    'reward_mins' => 15,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Cari & apply 2 proyek freelance',
                    'category' => ActivityCategory::ApplyJob->value,
                    'duration_mins' => 15,
                    'reward_mins' => 20,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Belajar dokumentasi API',
                    'category' => ActivityCategory::Other->value,
                    'duration_mins' => 20,
                    'reward_mins' => 15,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (ReplyQueue::query()->count() === 0) {
            ReplyQueue::query()->insert([
                [
                    'contact_name' => 'Pak Budi (Klien Web)',
                    'platform' => 'WhatsApp',
                    'phone_number' => '6281234567890',
                    'last_message' => 'Siang mas, progres API gimana?',
                    'external_chat_id' => '6281234567890@c.us',
                    'priority' => ReplyPriority::Client->value,
                    'is_replied' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'contact_name' => 'Grup Tongkrongan',
                    'platform' => 'WhatsApp',
                    'phone_number' => null,
                    'last_message' => null,
                    'external_chat_id' => null,
                    'priority' => ReplyPriority::Normal->value,
                    'is_replied' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        ChatbotSetting::current();

        if (ChatbotRule::query()->count() === 0) {
            ChatbotRule::query()->insert([
                [
                    'name' => 'Info Jasa & Harga Web',
                    'trigger_type' => ChatbotTriggerType::Keyword->value,
                    'keywords' => 'harga, paket, jasa, web, portofolio, buat website',
                    'reply_text' => 'Halo {name}! Saya melayani pembuatan website & backend (Laravel, API, Tailwind CSS). Boleh jelaskan detail kebutuhannya? Pesan Anda sudah masuk daftar prioritas saya.',
                    'is_active' => true,
                    'hit_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Menu Bot Bantuan',
                    'trigger_type' => ChatbotTriggerType::Keyword->value,
                    'keywords' => '/menu, /info, /help',
                    'reply_text' => "Bot HustleOS aktif.\nKetik *harga* atau *jasa* untuk info layanan web, atau langsung tulis pesan Anda untuk saya balas secepatnya.",
                    'is_active' => true,
                    'hit_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Mode Fokus / AFK Auto-Reply',
                    'trigger_type' => ChatbotTriggerType::Afk->value,
                    'keywords' => null,
                    'reply_text' => 'Halo {name}, saat ini saya sedang dalam sesi fokus bekerja. Chat Anda sudah masuk antrean dan akan segera saya balas setelah selesai ya!',
                    'is_active' => true,
                    'hit_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }
    }
}
