<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReplyPriority;
use App\Http\Controllers\Controller;
use App\Models\ReplyQueue;
use App\Services\WhatsAppChatbotEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WhatsAppWebhookController extends Controller
{
    public function __construct(
        private WhatsAppChatbotEngine $chatbotEngine,
    ) {}

    /**
     * Health/auth check endpoint for WhatsApp webhook clients (MacroDroid, Tasker, WAHA).
     */
    public function status(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeWebhook($request)) {
            return $authError;
        }

        return response()->json([
            'ok' => true,
            'pending_count' => ReplyQueue::query()->pending()->count(),
        ]);
    }

    /**
     * Receive incoming or outgoing WhatsApp events and sync with reply_queues.
     */
    public function handle(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeWebhook($request)) {
            return $authError;
        }

        $parsed = $this->extractWebhookEvent($request);

        if ($parsed['ignored']) {
            return response()->json([
                'status' => 'ignored',
                'reason' => $parsed['reason'],
            ]);
        }

        if ($parsed['event'] === 'replied') {
            $echoChatId = $parsed['external_chat_id']
                ?? ($parsed['phone_number'] !== null ? $parsed['phone_number'].'@c.us' : null);

            if (
                $echoChatId !== null
                && $parsed['last_message'] !== null
                && Cache::pull(WhatsAppChatbotEngine::echoCacheKey($echoChatId, $parsed['last_message'])) === true
            ) {
                return response()->json([
                    'status' => 'ignored',
                    'reason' => 'Echo auto-reply bot diabaikan agar antrean tetap terbuka.',
                ]);
            }

            $updatedCount = $this->markMatchingPendingAsReplied(
                $parsed['external_chat_id'],
                $parsed['phone_number'],
                $parsed['contact_name'],
            );

            return response()->json([
                'status' => 'replied',
                'updated_count' => $updatedCount,
            ]);
        }

        if ($parsed['contact_name'] === '' && $parsed['phone_number'] === null) {
            return response()->json([
                'message' => 'Payload wajib menyertakan contact_name atau phone_number.',
            ], 422);
        }

        $contactName = $parsed['contact_name'] !== ''
            ? $parsed['contact_name']
            : ('+'.$parsed['phone_number']);

        $existing = $this->findPendingMatch($parsed['external_chat_id'], $parsed['phone_number'], $contactName);

        if ($existing !== null) {
            $updates = [
                'last_message' => $parsed['last_message'] ?? $existing->last_message,
            ];

            if ($parsed['contact_name'] !== '' && preg_match('/[a-zA-Z]/', $parsed['contact_name']) === 1) {
                $updates['contact_name'] = Str::limit($parsed['contact_name'], 250, '');
            }

            if ($parsed['priority'] === ReplyPriority::Client) {
                $updates['priority'] = ReplyPriority::Client;
            }

            $existing->update($updates);
            $existing->touch();
            $fresh = $existing->fresh() ?? $existing;

            $botRule = $parsed['last_message'] !== null
                ? $this->chatbotEngine->processIncoming($fresh, $parsed['last_message'])
                : null;

            return response()->json([
                'status' => 'updated',
                'auto_replied' => $botRule?->name,
                'item' => $fresh->toQueuePayload(),
            ]);
        }

        $priority = $parsed['priority'] ?? $this->inferHistoricalPriority(
            $parsed['external_chat_id'],
            $parsed['phone_number'],
            $contactName,
        );

        $created = ReplyQueue::query()->create([
            'contact_name' => Str::limit($contactName, 250, ''),
            'platform' => 'WhatsApp',
            'phone_number' => $parsed['phone_number'],
            'last_message' => $parsed['last_message'],
            'external_chat_id' => $parsed['external_chat_id'],
            'priority' => $priority,
            'is_replied' => false,
        ]);

        $botRule = $parsed['last_message'] !== null
            ? $this->chatbotEngine->processIncoming($created, $parsed['last_message'])
            : null;

        return response()->json([
            'status' => 'created',
            'auto_replied' => $botRule?->name,
            'item' => $created->toQueuePayload(),
        ], 201);
    }

    /**
     * Authorize the webhook request via Bearer or X-Webhook-Token header.
     */
    private function authorizeWebhook(Request $request): ?JsonResponse
    {
        $expected = (string) config('services.whatsapp_webhook.token', '');

        if ($expected === '') {
            return response()->json([
                'message' => 'WHATSAPP_WEBHOOK_TOKEN belum dikonfigurasi di .env.',
            ], 503);
        }

        $provided = $request->bearerToken() ?? (string) $request->header('X-Webhook-Token', '');

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Token webhook WhatsApp tidak valid.',
            ], 401);
        }

        return null;
    }

    /**
     * Normalize incoming payloads from MacroDroid, Tasker, iOS Shortcuts, WAHA, or Fonnte.
     *
     * @return array{
     *     ignored: bool,
     *     reason: ?string,
     *     event: string,
     *     contact_name: string,
     *     phone_number: ?string,
     *     last_message: ?string,
     *     external_chat_id: ?string,
     *     priority: ?ReplyPriority
     * }
     */
    private function extractWebhookEvent(Request $request): array
    {
        $wahaPayload = $request->input('payload');

        if (is_array($wahaPayload)) {
            $wahaEvent = (string) $request->input('event', 'message');
            if (! in_array($wahaEvent, ['message', 'message.any'], true)) {
                return [
                    'ignored' => true,
                    'reason' => "Event WAHA {$wahaEvent} dilewati.",
                    'event' => 'ignored',
                    'contact_name' => '',
                    'phone_number' => null,
                    'last_message' => null,
                    'external_chat_id' => null,
                    'priority' => null,
                ];
            }

            $fromMe = (bool) ($wahaPayload['fromMe'] ?? false);
            $rawChatId = $fromMe
                ? (string) ($wahaPayload['to'] ?? ($wahaPayload['chatId'] ?? ($wahaPayload['from'] ?? '')))
                : (string) ($wahaPayload['from'] ?? ($wahaPayload['chatId'] ?? ''));

            if ($rawChatId === 'status@broadcast' || str_contains($rawChatId, '@broadcast')) {
                return [
                    'ignored' => true,
                    'reason' => 'Status broadcast diabaikan.',
                    'event' => 'ignored',
                    'contact_name' => '',
                    'phone_number' => null,
                    'last_message' => null,
                    'external_chat_id' => null,
                    'priority' => null,
                ];
            }

            $notifyName = trim((string) (
                data_get($wahaPayload, '_data.notifyName')
                ?? ($wahaPayload['notifyName'] ?? ($wahaPayload['pushName'] ?? ''))
            ));

            $phone = ReplyQueue::normalizePhoneNumber($rawChatId);
            $rawMessage = trim((string) ($wahaPayload['body'] ?? ($wahaPayload['text'] ?? '')));

            return [
                'ignored' => false,
                'reason' => null,
                'event' => $fromMe ? 'replied' : 'incoming',
                'contact_name' => $notifyName !== '' ? $notifyName : ($phone !== null ? '+'.$phone : $rawChatId),
                'phone_number' => $phone,
                'last_message' => $rawMessage !== '' ? Str::limit($rawMessage, 495, '...') : null,
                'external_chat_id' => $rawChatId !== '' ? Str::limit($rawChatId, 190, '') : null,
                'priority' => $request->input('priority') === 'client' ? ReplyPriority::Client : null,
            ];
        }

        $rawEvent = Str::lower(trim((string) $request->input('event', 'incoming')));
        $event = in_array($rawEvent, ['replied', 'outgoing', 'sent'], true) ? 'replied' : 'incoming';

        $rawPhone = $request->input('phone_number')
            ?? $request->input('phone')
            ?? $request->input('sender')
            ?? $request->input('pengirim')
            ?? $request->input('from');

        $phone = ReplyQueue::normalizePhoneNumber($rawPhone !== null ? (string) $rawPhone : null);

        $contactName = trim((string) (
            $request->input('contact_name')
            ?? $request->input('name')
            ?? $request->input('sender_name')
            ?? $request->input('push_name')
            ?? ''
        ));

        $rawMessage = trim((string) (
            $request->input('message')
            ?? $request->input('last_message')
            ?? $request->input('text')
            ?? $request->input('pesan')
            ?? $request->input('body')
            ?? ''
        ));

        if ($this->isSystemNotification($contactName, $rawMessage)) {
            return [
                'ignored' => true,
                'reason' => 'Notifikasi sistem WhatsApp diabaikan.',
                'event' => 'ignored',
                'contact_name' => '',
                'phone_number' => null,
                'last_message' => null,
                'external_chat_id' => null,
                'priority' => null,
            ];
        }

        [$normalizedContactName, $normalizedMessage, $groupChatId] = $this->normalizeGroupNotification(
            $contactName,
            $rawMessage,
        );

        $rawExternalId = trim((string) (
            $request->input('external_chat_id')
            ?? $request->input('chat_id')
            ?? ($phone !== null ? $phone.'@c.us' : ($groupChatId ?? ''))
        ));

        $rawPriority = $request->input('priority');
        $priority = is_string($rawPriority) && ReplyPriority::tryFrom($rawPriority) !== null
            ? ReplyPriority::from($rawPriority)
            : null;

        return [
            'ignored' => false,
            'reason' => null,
            'event' => $event,
            'contact_name' => $normalizedContactName,
            'phone_number' => $phone,
            'last_message' => $normalizedMessage !== '' ? Str::limit($normalizedMessage, 495, '...') : null,
            'external_chat_id' => $rawExternalId !== '' ? Str::limit($rawExternalId, 190, '') : null,
            'priority' => $priority,
        ];
    }

    /**
     * Determine whether an incoming payload is an Android WhatsApp background/system notification.
     */
    private function isSystemNotification(string $contactName, string $message): bool
    {
        $lowerName = Str::lower(trim($contactName));
        if (! in_array($lowerName, ['whatsapp', 'whatsapp business', 'wa', ''], true)) {
            return false;
        }

        if ($lowerName !== '') {
            return true;
        }

        return preg_match(
            '/memeriksa pesan baru|checking for new messages|sedang mencadangkan|backing up messages|\d+\s+(pesan|messages?)\s+(dari|from)\s+\d+/i',
            $message,
        ) === 1;
    }

    /**
     * Collapse Android WhatsApp group notification titles like "Grup A (4 pesan): Budi" into one group thread.
     *
     * @return array{0: string, 1: string, 2: ?string}
     */
    private function normalizeGroupNotification(string $contactName, string $message): array
    {
        if (preg_match('/^(.*?)\s*\(\d+\s+(?:pesan|messages?)\)\s*:\s*(.+)$/iu', $contactName, $matches) === 1) {
            $groupName = trim($matches[1]);
            $senderName = trim($matches[2]);

            if ($groupName !== '') {
                $combinedMessage = $message !== '' && $senderName !== ''
                    ? "{$senderName}: {$message}"
                    : $message;

                return [
                    $groupName,
                    $combinedMessage,
                    'wa_group_'.md5(Str::lower($groupName)),
                ];
            }
        }

        return [$contactName, $message, null];
    }

    /**
     * Find an existing pending ReplyQueue row matching the sender identifiers.
     */
    private function findPendingMatch(?string $externalChatId, ?string $phoneNumber, string $contactName = ''): ?ReplyQueue
    {
        if ($externalChatId === null && $phoneNumber === null && $contactName === '') {
            return null;
        }

        return ReplyQueue::query()
            ->pending()
            ->where(fn (Builder $query) => $this->applyContactIdentifierFilter($query, $externalChatId, $phoneNumber, $contactName))
            ->latest('id')
            ->first();
    }

    /**
     * Mark matching pending entries as replied when an outgoing WhatsApp reply webhook arrives.
     */
    private function markMatchingPendingAsReplied(?string $externalChatId, ?string $phoneNumber, string $contactName): int
    {
        if ($externalChatId === null && $phoneNumber === null && $contactName === '') {
            return 0;
        }

        return ReplyQueue::query()
            ->pending()
            ->where(fn (Builder $query) => $this->applyContactIdentifierFilter($query, $externalChatId, $phoneNumber, $contactName))
            ->update([
                'is_replied' => true,
                'updated_at' => now(),
            ]);
    }

    /**
     * Inherit client priority if the same contact was previously marked as a client.
     */
    private function inferHistoricalPriority(?string $externalChatId, ?string $phoneNumber, string $contactName = ''): ReplyPriority
    {
        if ($externalChatId === null && $phoneNumber === null && $contactName === '') {
            return ReplyPriority::Normal;
        }

        $wasClient = ReplyQueue::query()
            ->where('priority', ReplyPriority::Client)
            ->where(fn (Builder $query) => $this->applyContactIdentifierFilter($query, $externalChatId, $phoneNumber, $contactName))
            ->exists();

        return $wasClient ? ReplyPriority::Client : ReplyPriority::Normal;
    }

    /**
     * Constrain a ReplyQueue query by external_chat_id, phone_number, or fallback contact_name.
     */
    private function applyContactIdentifierFilter(
        Builder $query,
        ?string $externalChatId,
        ?string $phoneNumber,
        string $contactName = '',
    ): void {
        if ($externalChatId !== null || $phoneNumber !== null) {
            if ($externalChatId !== null) {
                $query->where('external_chat_id', $externalChatId);
            }

            if ($phoneNumber !== null) {
                if ($externalChatId !== null) {
                    $query->orWhere('phone_number', $phoneNumber);
                } else {
                    $query->where('phone_number', $phoneNumber);
                }
            }

            return;
        }

        if ($contactName !== '') {
            $query->where('contact_name', $contactName);
        }
    }
}
