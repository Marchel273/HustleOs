<?php

namespace App\Http\Controllers;

use App\Enums\ChatbotTriggerType;
use App\Models\ChatbotRule;
use App\Models\ChatbotSetting;
use App\Models\ReplyQueue;
use App\Services\WahaClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class WhatsAppBotController extends Controller
{
    public function __construct(
        private WahaClient $wahaClient,
    ) {}

    /**
     * Fetch the current WAHA WhatsApp session status.
     */
    public function sessionStatus(): JsonResponse
    {
        return response()->json($this->wahaClient->sessionStatus());
    }

    /**
     * Start or initialize the WAHA WhatsApp session.
     */
    public function startSession(): JsonResponse
    {
        $result = $this->wahaClient->startSession();

        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    /**
     * Proxy the WAHA QR PNG image cleanly without exposing the API key to the browser.
     */
    public function qrImage(): Response
    {
        $png = $this->wahaClient->qrPng();

        if ($png === null) {
            return response('', 404);
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Request a phone pairing code from WAHA as an alternative to QR scanning.
     */
    public function requestPairingCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'max:32'],
        ]);

        $result = $this->wahaClient->requestPairingCode($validated['phone_number']);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Send a direct WhatsApp reply from the HustleOS Reply Queue via WAHA.
     */
    public function sendReply(Request $request, ReplyQueue $replyQueue): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $chatId = $replyQueue->resolveWhatsAppChatId();

        if ($chatId === null) {
            $error = 'Kontak ini belum punya nomor WA atau ID chat WAHA.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $error], 422);
            }

            return redirect()->route('dashboard.index')->with('error', $error);
        }

        $result = $this->wahaClient->sendText($chatId, trim($validated['message']));

        if (! $result['ok']) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $result['message']], 502);
            }

            return redirect()->route('dashboard.index')->with('error', $result['message']);
        }

        $replyQueue->update([
            'is_replied' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Balasan terkirim ke {$replyQueue->contact_name}!",
                'id' => $replyQueue->id,
            ]);
        }

        return redirect()->route('dashboard.index')->with('status', "Balasan WA terkirim ke {$replyQueue->contact_name}!");
    }

    /**
     * Update global chatbot & AFK auto-reply settings.
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bot_enabled' => ['required', 'boolean'],
            'afk_mode' => ['required', 'boolean'],
            'ignore_groups' => ['required', 'boolean'],
            'cooldown_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
        ]);

        $settings = ChatbotSetting::current();
        $settings->update($validated);

        return response()->json([
            'message' => 'Pengaturan chatbot disimpan.',
            'settings' => $settings->fresh(),
        ]);
    }

    /**
     * Create a new WhatsApp chatbot rule.
     */
    public function storeRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_type' => ['required', Rule::enum(ChatbotTriggerType::class)],
            'keywords' => ['nullable', 'string', 'max:500'],
            'reply_text' => ['required', 'string', 'max:2000'],
        ]);

        $triggerType = ChatbotTriggerType::from($validated['trigger_type']);

        if ($triggerType === ChatbotTriggerType::Keyword && trim((string) ($validated['keywords'] ?? '')) === '') {
            return response()->json([
                'message' => 'Rule Kata Kunci wajib mengisi minimal 1 keyword.',
            ], 422);
        }

        $rule = ChatbotRule::query()->create([
            'name' => trim($validated['name']),
            'trigger_type' => $triggerType,
            'keywords' => $triggerType === ChatbotTriggerType::Keyword
                ? trim((string) $validated['keywords'])
                : null,
            'reply_text' => trim($validated['reply_text']),
            'is_active' => true,
            'hit_count' => 0,
        ]);

        return response()->json([
            'message' => 'Rule chatbot ditambahkan.',
            'rule' => [
                'id' => $rule->id,
                'name' => $rule->name,
                'trigger_type' => $rule->trigger_type->value,
                'trigger_label' => $rule->trigger_type->label(),
                'keywords' => $rule->keywords,
                'reply_text' => $rule->reply_text,
                'is_active' => $rule->is_active,
                'hit_count' => $rule->hit_count,
            ],
        ], 201);
    }

    /**
     * Toggle an existing chatbot rule active state.
     */
    public function toggleRule(ChatbotRule $chatbotRule): JsonResponse
    {
        $chatbotRule->update([
            'is_active' => ! $chatbotRule->is_active,
        ]);

        return response()->json([
            'id' => $chatbotRule->id,
            'is_active' => $chatbotRule->is_active,
        ]);
    }

    /**
     * Delete a chatbot rule.
     */
    public function destroyRule(ChatbotRule $chatbotRule): JsonResponse
    {
        $chatbotRule->delete();

        return response()->json([
            'message' => 'Rule chatbot dihapus.',
        ]);
    }
}
