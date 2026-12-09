<?php

namespace Tests\Feature;

use App\Enums\ChatbotTriggerType;
use App\Enums\ReplyPriority;
use App\Models\ChatbotRule;
use App\Models\ChatbotSetting;
use App\Models\ReplyQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppBotTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_send_direct_whatsapp_reply_from_dashboard_via_waha(): void
    {
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');
        Config::set('services.waha.api_key', 'waha-secret');
        Config::set('services.waha.session', 'default');

        Http::fake([
            'http://127.0.0.1:3000/api/sendText' => Http::response(['id' => 'msg_1'], 201),
        ]);

        $queue = ReplyQueue::query()->create([
            'contact_name' => 'Pak Budi',
            'platform' => 'WhatsApp',
            'phone_number' => '6281234567890',
            'external_chat_id' => '6281234567890@c.us',
            'priority' => ReplyPriority::Client,
            'is_replied' => false,
        ]);

        $this->postJson(route('reply-queues.send-whatsapp', $queue), [
            'message' => 'Siap pak, revisi sudah saya update!',
        ])->assertStatus(200)
            ->assertJson(['id' => $queue->id]);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'http://127.0.0.1:3000/api/sendText'
                && $request->hasHeader('X-Api-Key', 'waha-secret')
                && $request['chatId'] === '6281234567890@c.us'
                && $request['text'] === 'Siap pak, revisi sudah saya update!';
        });

        $this->assertTrue($queue->fresh()->is_replied);
    }

    public function test_direct_whatsapp_reply_handles_offline_waha_and_missing_chat_id(): void
    {
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');

        $noPhone = ReplyQueue::query()->create([
            'contact_name' => 'Anonim',
            'platform' => 'WhatsApp',
            'priority' => ReplyPriority::Normal,
            'is_replied' => false,
        ]);

        $this->postJson(route('reply-queues.send-whatsapp', $noPhone), [
            'message' => 'Halo',
        ])->assertStatus(422);

        Http::fake([
            'http://127.0.0.1:3000/api/sendText' => fn () => throw new ConnectionException('Connection refused'),
        ]);

        $withPhone = ReplyQueue::query()->create([
            'contact_name' => 'Mas Rudi',
            'platform' => 'WhatsApp',
            'phone_number' => '628999888777',
            'priority' => ReplyPriority::Normal,
            'is_replied' => false,
        ]);

        $this->postJson(route('reply-queues.send-whatsapp', $withPhone), [
            'message' => 'Halo mas',
        ])->assertStatus(502);

        $this->assertFalse($withPhone->fresh()->is_replied);
    }

    public function test_waha_session_endpoints_and_chatbot_crud_work(): void
    {
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');

        Http::fake([
            'http://127.0.0.1:3000/api/sessions/default' => Http::response(['status' => 'FAILED'], 200),
            'http://127.0.0.1:3000/api/sessions/default/stop' => Http::response(['status' => 'STOPPED'], 201),
            'http://127.0.0.1:3000/api/sessions/default/start' => Http::response(['status' => 'STARTING'], 201),
            'http://127.0.0.1:3000/api/default/auth/qr' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
            'http://127.0.0.1:3000/api/default/auth/request-code' => Http::response(['code' => 'ABCD-EFGH'], 201),
        ]);

        $this->getJson(route('whatsapp.session'))
            ->assertStatus(200)
            ->assertJson(['reachable' => true, 'status' => 'FAILED']);

        $this->postJson(route('whatsapp.session.start'))
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->get(route('whatsapp.qr'))
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        $this->postJson(route('whatsapp.pairing-code'), [
            'phone_number' => '081234567890',
        ])->assertStatus(200)
            ->assertJson(['ok' => true, 'code' => 'ABCD-EFGH']);

        $this->postJson(route('chatbot.settings'), [
            'bot_enabled' => true,
            'afk_mode' => true,
            'ignore_groups' => true,
            'cooldown_minutes' => 30,
        ])->assertStatus(200)
            ->assertJsonPath('settings.bot_enabled', true)
            ->assertJsonPath('settings.afk_mode', true);

        $ruleResponse = $this->postJson(route('chatbot.rules.store'), [
            'name' => 'Info CV',
            'trigger_type' => ChatbotTriggerType::Keyword->value,
            'keywords' => 'cv, portfolio',
            'reply_text' => 'Halo {name}, ini link portofolio saya!',
        ])->assertStatus(201);

        $ruleId = $ruleResponse->json('rule.id');

        $this->postJson(route('chatbot.rules.toggle', $ruleId))
            ->assertStatus(200)
            ->assertJson(['is_active' => false]);

        $this->deleteJson(route('chatbot.rules.destroy', $ruleId))
            ->assertStatus(200);

        $this->assertDatabaseMissing('chatbot_rules', ['id' => $ruleId]);
    }

    public function test_chatbot_auto_replies_to_keyword_and_ignores_own_bot_echo(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');

        ChatbotSetting::current()->update([
            'bot_enabled' => true,
            'afk_mode' => false,
            'ignore_groups' => true,
            'cooldown_minutes' => 60,
        ]);

        $rule = ChatbotRule::query()->create([
            'name' => 'Tanya Harga',
            'trigger_type' => ChatbotTriggerType::Keyword,
            'keywords' => 'harga, biaya',
            'reply_text' => 'Halo {name}, paket web mulai Rp1.5jt ya!',
            'is_active' => true,
        ]);

        Http::fake([
            'http://127.0.0.1:3000/api/sendText' => Http::response(['id' => 'bot_msg_1'], 201),
        ]);

        // 1. Incoming WA message triggers keyword chatbot
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message',
                'payload' => [
                    'from' => '628555444333@c.us',
                    'fromMe' => false,
                    'body' => 'Permisi mas, harga bikin website berapa?',
                    '_data' => ['notifyName' => 'Andi Klien'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('auto_replied', 'Tanya Harga');

        Http::assertSentCount(1);
        $this->assertSame(1, $rule->fresh()->hit_count);

        // 2. WAHA emits fromMe echo of the exact bot message -> must NOT close ReplyQueue!
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message.any',
                'payload' => [
                    'to' => '628555444333@c.us',
                    'fromMe' => true,
                    'body' => 'Halo Andi Klien, paket web mulai Rp1.5jt ya!',
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['status' => 'ignored']);

        $this->assertSame(1, ReplyQueue::query()->pending()->count());

        // 3. When human actually sends a manual reply, fromMe clears the queue item
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message.any',
                'payload' => [
                    'to' => '628555444333@c.us',
                    'fromMe' => true,
                    'body' => 'Bisa ketemuan besok jam 10?',
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['status' => 'replied', 'updated_count' => 1]);

        $this->assertSame(0, ReplyQueue::query()->pending()->count());
    }

    public function test_chatbot_afk_respects_cooldown_and_skips_groups(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');
        Config::set('services.waha.base_url', 'http://127.0.0.1:3000');

        ChatbotSetting::current()->update([
            'bot_enabled' => true,
            'afk_mode' => true,
            'ignore_groups' => true,
            'cooldown_minutes' => 60,
        ]);

        ChatbotRule::query()->create([
            'name' => 'AFK Fokus',
            'trigger_type' => ChatbotTriggerType::Afk,
            'reply_text' => 'Lagi fokus ya {name}!',
            'is_active' => true,
        ]);

        Http::fake([
            'http://127.0.0.1:3000/api/sendText' => Http::response(['id' => 'bot_afk'], 201),
        ]);

        // Group chat should be ignored by bot
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message',
                'payload' => [
                    'from' => '120363000001@g.us',
                    'fromMe' => false,
                    'body' => 'Halo semua',
                    '_data' => ['notifyName' => 'Grup Aslab'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('auto_replied', null);

        Http::assertNothingSent();

        // Personal DM triggers AFK once, then respects cooldown on 2nd bubble
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message',
                'payload' => [
                    'from' => '628777666555@c.us',
                    'fromMe' => false,
                    'body' => 'Halo mas',
                    '_data' => ['notifyName' => 'Dina'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('auto_replied', 'AFK Fokus');

        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message',
                'payload' => [
                    'from' => '628777666555@c.us',
                    'fromMe' => false,
                    'body' => 'P',
                    '_data' => ['notifyName' => 'Dina'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('auto_replied', null);

        Http::assertSentCount(1);
    }
}
