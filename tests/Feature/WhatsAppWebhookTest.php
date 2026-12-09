<?php

namespace Tests\Feature;

use App\Enums\ReplyPriority;
use App\Models\ReplyQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_rejects_unconfigured_or_invalid_tokens(): void
    {
        Config::set('services.whatsapp_webhook.token', '');

        $this->postJson('/api/whatsapp/webhook', [
            'contact_name' => 'Test',
        ])->assertStatus(503);

        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');

        $this->postJson('/api/whatsapp/webhook', [
            'contact_name' => 'Test',
        ])->assertStatus(401);

        $this->withHeaders(['X-Webhook-Token' => 'wrong-token'])
            ->postJson('/api/whatsapp/webhook', ['contact_name' => 'Test'])
            ->assertStatus(401);

        $this->withToken('secret-wa-token')
            ->getJson('/api/whatsapp/status')
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'pending_count' => 0]);
    }

    public function test_dashboard_reply_queue_normalizes_phone_and_builds_wa_me_url(): void
    {
        $response = $this->postJson(route('reply-queues.store'), [
            'contact_name' => 'Mas Reza',
            'phone_number' => '0812-3456-7890',
            'platform' => 'WhatsApp',
            'priority' => ReplyPriority::Client->value,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('item.phone_number', '6281234567890')
            ->assertJsonPath('item.whatsapp_url', 'https://wa.me/6281234567890');

        $this->getJson(route('reply-queues.index'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.whatsapp_url', 'https://wa.me/6281234567890');
    }

    public function test_webhook_accepts_macrodroid_payload_and_deduplicates_repeat_messages(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Klien Toko Online',
                'phone_number' => '081998877665',
                'message' => 'Halo mas, bisa buatkan website?',
                'priority' => 'client',
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('item.whatsapp_url', 'https://wa.me/6281998877665');

        // Second message from same sender updates existing pending entry instead of creating duplicate
        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Klien Toko Online',
                'phone_number' => '+62 819-9887-7665',
                'message' => 'Budget sekitar 3 jutaan ya',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'updated')
            ->assertJsonPath('item.last_message', 'Budget sekitar 3 jutaan ya');

        $this->assertDatabaseCount('reply_queues', 1);
    }

    public function test_waha_incoming_and_outgoing_from_me_syncs_and_inherits_client_priority(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');

        // Seed previous client history so returning message inherits client priority
        ReplyQueue::query()->create([
            'contact_name' => 'Bu Maya',
            'platform' => 'WhatsApp',
            'phone_number' => '628111222333',
            'external_chat_id' => '628111222333@c.us',
            'priority' => ReplyPriority::Client,
            'is_replied' => true,
        ]);

        // Incoming WAHA webhook
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message',
                'payload' => [
                    'from' => '628111222333@c.us',
                    'fromMe' => false,
                    'body' => 'Mas sudah saya transfer DP-nya ya',
                    '_data' => ['notifyName' => 'Bu Maya'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('item.priority', 'client')
            ->assertJsonPath('item.whatsapp_url', 'https://wa.me/628111222333');

        // Outgoing WAHA reply (fromMe = true) automatically clears pending item
        $this->withToken('secret-wa-token')
            ->postJson('/api/whatsapp/webhook', [
                'event' => 'message.any',
                'payload' => [
                    'to' => '628111222333@c.us',
                    'fromMe' => true,
                    'body' => 'Siap bu, sudah masuk. Saya kerjakan ya!',
                ],
            ])
            ->assertStatus(200)
            ->assertJson([
                'status' => 'replied',
                'updated_count' => 1,
            ]);

        $this->assertSame(0, ReplyQueue::query()->pending()->count());
    }

    public function test_macrodroid_notification_without_phone_deduplicates_by_contact_name(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Bang Andi',
                'message' => 'P',
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', 'created');

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Bang Andi',
                'message' => 'Jadi meeting jam 4?',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'updated')
            ->assertJsonPath('item.last_message', 'Jadi meeting jam 4?');

        $this->assertDatabaseCount('reply_queues', 1);
    }

    public function test_webhook_ignores_whatsapp_system_notifications_and_collapses_group_counts(): void
    {
        Config::set('services.whatsapp_webhook.token', 'secret-wa-token');

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'WhatsApp',
                'message' => 'Memeriksa pesan baru',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => 'ignored']);

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Aslab Lt. 2 Cihuyyyyyy (3 pesan): bayu laboran',
                'message' => 'Cek flashdisk di lab',
            ])
            ->assertStatus(201)
            ->assertJsonPath('item.contact_name', 'Aslab Lt. 2 Cihuyyyyyy')
            ->assertJsonPath('item.last_message', 'bayu laboran: Cek flashdisk di lab');

        $this->withHeaders(['X-Webhook-Token' => 'secret-wa-token'])
            ->postJson('/api/whatsapp/webhook', [
                'contact_name' => 'Aslab Lt. 2 Cihuyyyyyy (4 pesan): ~Rayhan Avries',
                'message' => 'okee mas nuhun',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'updated')
            ->assertJsonPath('item.contact_name', 'Aslab Lt. 2 Cihuyyyyyy')
            ->assertJsonPath('item.last_message', '~Rayhan Avries: okee mas nuhun');

        $this->assertDatabaseCount('reply_queues', 1);
    }
}
