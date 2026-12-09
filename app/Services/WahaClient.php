<?php

namespace App\Services;

use App\Models\ReplyQueue;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WahaClient
{
    /**
     * Get the current WAHA session status.
     *
     * @return array{reachable: bool, status: string, me: ?array<string, mixed>, error: ?string}
     */
    public function sessionStatus(): array
    {
        try {
            $response = $this->request(2, 1)->get($this->url("/api/sessions/{$this->session()}"));

            if ($response->status() === 404) {
                return [
                    'reachable' => true,
                    'status' => 'STOPPED',
                    'me' => null,
                    'error' => null,
                ];
            }

            if (! $response->successful()) {
                return [
                    'reachable' => true,
                    'status' => 'ERROR',
                    'me' => null,
                    'error' => "WAHA mengembalikan HTTP {$response->status()}.",
                ];
            }

            $data = $response->json();

            return [
                'reachable' => true,
                'status' => (string) ($data['status'] ?? 'STOPPED'),
                'me' => is_array($data['me'] ?? null) ? $data['me'] : null,
                'error' => null,
            ];
        } catch (Throwable) {
            return [
                'reachable' => false,
                'status' => 'OFFLINE',
                'me' => null,
                'error' => 'WAHA belum menyala. Buka Docker Desktop lalu jalankan: docker compose up -d',
            ];
        }
    }

    /**
     * Start or cleanly restart the configured WAHA session so QR scanning becomes available.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public function startSession(): array
    {
        try {
            $session = $this->session();
            $current = $this->sessionStatus();

            if (in_array($current['status'], ['FAILED', 'SCAN_QR_CODE', 'STARTING'], true)) {
                $this->request()->post($this->url("/api/sessions/{$session}/stop"));
            }

            $response = $this->request()->post($this->url("/api/sessions/{$session}/start"));

            if ($response->status() === 404) {
                $response = $this->request()->post($this->url('/api/sessions'), [
                    'name' => $session,
                    'start' => true,
                ]);
            }

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'status' => 'ERROR',
                    'message' => "Gagal memulai sesi WAHA (HTTP {$response->status()}).",
                ];
            }

            $status = (string) ($response->json('status') ?? 'STARTING');

            return [
                'ok' => true,
                'status' => $status,
                'message' => "Sesi WAHA dimulai ({$status}).",
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'status' => 'OFFLINE',
                'message' => 'Tidak dapat terhubung ke WAHA. Pastikan Docker berjalan (docker compose up -d).',
            ];
        }
    }

    /**
     * Request an 8-character pairing code so the user can link WhatsApp via phone number instead of QR.
     *
     * @return array{ok: bool, code: ?string, message: string}
     */
    public function requestPairingCode(string $rawPhone): array
    {
        $normalized = ReplyQueue::normalizePhoneNumber($rawPhone);

        if ($normalized === null) {
            return [
                'ok' => false,
                'code' => null,
                'message' => 'Format nomor WA tidak valid. Gunakan format 0812... atau 62812...',
            ];
        }

        try {
            $response = $this->request()->post($this->url("/api/{$this->session()}/auth/request-code"), [
                'phoneNumber' => $normalized,
            ]);

            if (! $response->successful()) {
                $detail = (string) ($response->json('message') ?? "HTTP {$response->status()}");

                return [
                    'ok' => false,
                    'code' => null,
                    'message' => "Gagal meminta kode pairing: {$detail}",
                ];
            }

            $code = trim((string) ($response->json('code') ?? ''));

            if ($code === '') {
                return [
                    'ok' => false,
                    'code' => null,
                    'message' => 'WAHA tidak mengembalikan kode pairing. Pastikan sesi berstatus SCAN_QR_CODE.',
                ];
            }

            return [
                'ok' => true,
                'code' => $code,
                'message' => 'Kode pairing siap! Masukkan di WhatsApp HP.',
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'code' => null,
                'message' => 'Tidak dapat terhubung ke WAHA untuk meminta kode pairing.',
            ];
        }
    }

    /**
     * Fetch the raw PNG QR code image from WAHA for linking WhatsApp.
     */
    public function qrPng(): ?string
    {
        try {
            $response = $this->request(4, 1)
                ->withHeaders(['Accept' => 'image/png'])
                ->get($this->url("/api/{$this->session()}/auth/qr"));

            if (! $response->successful()) {
                return null;
            }

            $contentType = (string) $response->header('Content-Type');
            if (! str_contains($contentType, 'image/')) {
                return null;
            }

            return $response->body();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Send a WhatsApp text message through WAHA.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendText(string $chatId, string $text): array
    {
        try {
            $response = $this->request()->post($this->url('/api/sendText'), [
                'session' => $this->session(),
                'chatId' => $chatId,
                'text' => $text,
            ]);

            if (! $response->successful()) {
                $detail = (string) ($response->json('message') ?? "HTTP {$response->status()}");
                Log::warning('WAHA sendText gagal', [
                    'chat_id' => $chatId,
                    'status' => $response->status(),
                    'detail' => $detail,
                ]);

                return [
                    'ok' => false,
                    'message' => "Gagal kirim via WAHA: {$detail}",
                ];
            }

            return [
                'ok' => true,
                'message' => 'Pesan WhatsApp berhasil dikirim!',
            ];
        } catch (Throwable $exception) {
            Log::warning('WAHA tidak terjangkau saat kirim pesan', [
                'chat_id' => $chatId,
                'error' => $exception->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'WAHA belum berjalan. Jalankan Docker Desktop & docker compose up -d terlebih dahulu.',
            ];
        }
    }

    /**
     * Build an authenticated HTTP client for WAHA.
     */
    private function request(int $timeout = 8, int $connectTimeout = 2): PendingRequest
    {
        $headers = ['Accept' => 'application/json'];
        $apiKey = (string) config('services.waha.api_key', '');

        if ($apiKey !== '') {
            $headers['X-Api-Key'] = $apiKey;
        }

        return Http::timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->withHeaders($headers);
    }

    /**
     * Build a full WAHA endpoint URL.
     */
    private function url(string $path): string
    {
        $base = rtrim((string) config('services.waha.base_url', 'http://127.0.0.1:3000'), '/');

        return $base.$path;
    }

    /**
     * Get the configured WAHA session name.
     */
    private function session(): string
    {
        return (string) config('services.waha.session', 'default');
    }
}
