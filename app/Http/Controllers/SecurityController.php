<?php

namespace App\Http\Controllers;

use App\Models\SecuritySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SecurityController extends Controller
{
    /**
     * Render the single-user PIN lock screen when PIN protection is active.
     */
    public function showLock(Request $request): View|RedirectResponse
    {
        $security = SecuritySetting::current();

        if (! $security->isLockActive() || $request->session()->get('hustleos_pin_unlocked') === true) {
            return redirect()->route('dashboard.index');
        }

        return view('lock');
    }

    /**
     * Verify the entered PIN and unlock the workspace session.
     */
    public function unlock(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
        ]);

        $security = SecuritySetting::current();

        if (! $security->verifyPin((string) $validated['pin'])) {
            $message = 'PIN salah! Silakan periksa kembali.';

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $message,
                ], 422);
            }

            return back()->withErrors(['pin' => $message]);
        }

        $request->session()->regenerate();
        $request->session()->put('hustleos_pin_unlocked', true);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => route('dashboard.index'),
            ]);
        }

        return redirect()->intended(route('dashboard.index'));
    }

    /**
     * Lock the active workspace session immediately.
     */
    public function lock(Request $request): RedirectResponse|JsonResponse
    {
        $request->session()->forget('hustleos_pin_unlocked');
        $security = SecuritySetting::current();

        if (! $security->isLockActive()) {
            $message = 'Pasang PIN terlebih dahulu untuk mengunci layar.';

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 422);
            }

            return redirect()->route('dashboard.index')->with('warning', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'locked' => true,
                'redirect' => route('lock.show'),
            ]);
        }

        return redirect()->route('lock.show');
    }

    /**
     * Configure or update the 4-6 digit workspace security PIN.
     */
    public function updatePin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_pin' => ['nullable', 'string'],
            'pin' => ['required', 'digits_between:4,6'],
            'pin_confirmation' => ['required', 'same:pin'],
        ]);

        $security = SecuritySetting::current();

        if ($security->isLockActive()) {
            $currentPin = (string) ($validated['current_pin'] ?? '');
            if ($currentPin === '' || ! $security->verifyPin($currentPin)) {
                return response()->json([
                    'message' => 'PIN saat ini salah atau belum diisi.',
                ], 422);
            }
        }

        $security->update([
            'pin_enabled' => true,
            'pin_hash' => Hash::make((string) $validated['pin']),
            'pin_updated_at' => now(),
        ]);

        $request->session()->put('hustleos_pin_unlocked', true);

        return response()->json([
            'message' => 'PIN keamanan berhasil disimpan & diaktifkan!',
            'pin_enabled' => true,
        ]);
    }

    /**
     * Disable the workspace security PIN after confirming the current PIN.
     */
    public function disablePin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_pin' => ['required', 'string'],
        ]);

        $security = SecuritySetting::current();

        if (! $security->isLockActive()) {
            return response()->json([
                'message' => 'PIN keamanan memang belum aktif.',
                'pin_enabled' => false,
            ]);
        }

        if (! $security->verifyPin((string) $validated['current_pin'])) {
            return response()->json([
                'message' => 'PIN saat ini tidak cocok.',
            ], 422);
        }

        $security->update([
            'pin_enabled' => false,
            'pin_hash' => null,
            'pin_updated_at' => now(),
        ]);

        $request->session()->forget('hustleos_pin_unlocked');

        return response()->json([
            'message' => 'PIN keamanan berhasil dinonaktifkan.',
            'pin_enabled' => false,
        ]);
    }
}
