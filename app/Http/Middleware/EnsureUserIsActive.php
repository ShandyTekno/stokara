<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            if ($request->routeIs('session.check')) {
                return response()->json(['expired' => true], 401);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Akun Anda telah dinonaktifkan. Hubungi pemilik toko.',
            ]);
        }

        if ($user && $user->active_session_token !== null) {
            $sessionToken = $request->session()->get('active_session_token');

            if (! is_string($sessionToken) || ! hash_equals($user->active_session_token, $sessionToken)) {
                if ($request->routeIs('session.check')) {
                    return response()->json(['expired' => true], 401);
                }

                $otherDevice = $user->last_login_device ?: 'perangkat lain';

                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => "Sesi Anda berakhir karena akun ini baru saja masuk dari {$otherDevice}. Jika bukan Anda, segera ganti kata sandi.",
                ]);
            }
        }

        return $next($request);
    }
}
