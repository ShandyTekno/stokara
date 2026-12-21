<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterStoreOwnerRequest;
use App\Http\Requests\Auth\VerifyRegistrationOtpRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\RegistrationOtpService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    private const string OTP_SESSION_KEY = 'registration_otp';

    public function create(Request $request): Response
    {
        /** @var array{email?: string, store_name?: string, expires_at?: int, cooldown_until?: int}|null $otpSession */
        $otpSession = $request->session()->get(self::OTP_SESSION_KEY);

        if (is_array($otpSession) && ($otpSession['expires_at'] ?? 0) < now()->timestamp) {
            $request->session()->forget(self::OTP_SESSION_KEY);
            $otpSession = null;
        }

        return Inertia::render('Auth/Register', [
            'otpSession' => $otpSession,
            'mailIsLog' => app()->environment('local') && config('mail.default') === 'log',
        ]);
    }

    public function sendOtp(RegisterStoreOwnerRequest $request, RegistrationOtpService $otpService): RedirectResponse
    {
        if (! app(\App\Services\Security\TurnstileService::class)->verify($request->input('cf_turnstile_token'), $request->ip())) {
            return back()->withErrors([
                'cf_turnstile_token' => 'Verifikasi keamanan Turnstile gagal. Silakan coba lagi.',
            ]);
        }

        $sessionData = $otpService->send($request->validated());

        $request->session()->put(self::OTP_SESSION_KEY, $sessionData);

        return back()->with('success', "Kode verifikasi 6 digit telah dikirim ke {$sessionData['email']}.");
    }

    public function resendOtp(Request $request, RegistrationOtpService $otpService): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $sessionData = $otpService->resend($validated['email']);

        $request->session()->put(self::OTP_SESSION_KEY, $sessionData);

        return back()->with('success', "Kode verifikasi baru telah dikirim ke {$sessionData['email']}.");
    }

    public function resetOtp(Request $request): RedirectResponse
    {
        $request->session()->forget(self::OTP_SESSION_KEY);

        return back();
    }

    public function store(VerifyRegistrationOtpRequest $request, RegistrationOtpService $otpService): RedirectResponse
    {
        $data = $request->validated();
        $payload = $otpService->verifyAndConsume($data['email'], $data['otp_code']);

        // Toko dan akun pemilik dibuat atomik hanya setelah OTP email terverifikasi.
        $user = DB::transaction(function () use ($payload): User {
            if (User::where('email', $payload['email'])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah terdaftar. Silakan masuk menggunakan akun Anda.',
                ]);
            }

            $store = Store::create([
                'name' => $payload['store_name'],
                'phone' => $payload['phone'],
                'address' => $payload['address'],
            ]);

            $user = User::create([
                'store_id' => $store->id,
                'name' => $payload['name'],
                'email' => $payload['email'],
                'password' => $payload['password_hash'],
                'role' => Role::Admin,
            ]);

            $user->email_verified_at = now();
            $user->save();

            return $user;
        });

        $request->session()->forget(self::OTP_SESSION_KEY);

        event(new Registered($user));

        $token = Str::random(64);
        $user->forceFill([
            'active_session_token' => $token,
            'last_login_device' => User::describeUserAgent($request->userAgent()),
            'last_login_ip' => $request->ip(),
            'last_login_at' => now(),
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_session_token', $token);

        Cookie::queue(Store::LAST_STORE_COOKIE, (string) $user->store_id, Store::LAST_STORE_COOKIE_MINUTES);

        return redirect(route('dashboard', absolute: false))
            ->with('success', 'Pendaftaran berhasil! Toko Anda siap digunakan.');
    }
}
