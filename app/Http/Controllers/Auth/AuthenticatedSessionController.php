<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        $warning = null;

        if ($user) {
            $hadActiveOtherDevice = $user->active_session_token !== null;
            $previousDevice = $user->last_login_device;

            $token = Str::random(64);
            $user->forceFill([
                'active_session_token' => $token,
                'last_login_device' => User::describeUserAgent($request->userAgent()),
                'last_login_ip' => $request->ip(),
                'last_login_at' => now(),
            ])->save();

            $request->session()->put('active_session_token', $token);

            if ($hadActiveOtherDevice) {
                $deviceInfo = $previousDevice ? " ({$previousDevice})" : '';
                $warning = "Perhatian: Akun ini sebelumnya sedang aktif di perangkat lain{$deviceInfo}. Sesi di perangkat tersebut telah dikeluarkan otomatis demi keamanan.";

                app(\App\Services\Security\SecurityAuditService::class)->log(
                    'session_takeover',
                    "Login baru dari {$user->last_login_device} menggantikan sesi sebelumnya{$deviceInfo}.",
                    'high',
                    $user->store_id,
                    $user->id,
                    $request,
                );
            }

            if ($user->store_id) {
                Cookie::queue(
                    Store::LAST_STORE_COOKIE,
                    (string) $user->store_id,
                    Store::LAST_STORE_COOKIE_MINUTES,
                );
            }
        }

        $redirect = redirect()->intended(route('dashboard', absolute: false));

        return $warning ? $redirect->with('warning', $warning) : $redirect;
    }

    /**
     * Clear the remembered store cookie so login returns to neutral STOKARA branding.
     */
    public function forgetStore(): RedirectResponse
    {
        Cookie::queue(Cookie::forget(Store::LAST_STORE_COOKIE));

        return redirect()->route('login');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            $request->user()->forceFill(['active_session_token' => null])->save();
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
