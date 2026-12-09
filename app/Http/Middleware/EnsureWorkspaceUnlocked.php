<?php

namespace App\Http\Middleware;

use App\Models\SecuritySetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceUnlocked
{
    /**
     * Redirect locked browser sessions to the single-user PIN screen.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $security = SecuritySetting::current();

        if (! $security->isLockActive() || $request->session()->get('hustleos_pin_unlocked') === true) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Aplikasi terkunci PIN. Buka kunci terlebih dahulu.',
                'locked' => true,
                'redirect' => route('lock.show'),
            ], 423);
        }

        return redirect()->guest(route('lock.show'));
    }
}
