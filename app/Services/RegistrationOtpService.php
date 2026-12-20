<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class RegistrationOtpService
{
    public const int OTP_TTL_MINUTES = 10;

    public const int RESEND_COOLDOWN_SECONDS = 60;

    public const int MAX_ATTEMPTS = 5;

    /**
     * Generate, cache, and email a 6-digit registration OTP code.
     *
     * @param  array{store_name: string, phone: string, address: string, name: string, email: string, password: string}  $validated
     * @return array{email: string, store_name: string, expires_at: int, cooldown_until: int}
     */
    public function send(array $validated): array
    {
        $email = strtolower(trim($validated['email']));
        $cooldownRemaining = $this->cooldownRemaining($email);

        if ($cooldownRemaining > 0) {
            throw ValidationException::withMessages([
                'email' => "Tunggu {$cooldownRemaining} detik sebelum mengirim ulang kode verifikasi.",
            ]);
        }

        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::OTP_TTL_MINUTES);
        $cooldownUntil = now()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        $record = [
            'otp_hash' => Hash::make($otpCode),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
            'payload' => [
                'store_name' => trim($validated['store_name']),
                'phone' => trim($validated['phone']),
                'address' => trim($validated['address']),
                'name' => trim($validated['name']),
                'email' => $email,
                'password_hash' => Hash::make($validated['password']),
            ],
        ];

        Cache::put($this->otpCacheKey($email), $record, $expiresAt);
        Cache::put($this->cooldownCacheKey($email), $cooldownUntil->timestamp, $cooldownUntil);

        Mail::to($email)->send(new RegistrationOtpMail(
            otpCode: $otpCode,
            ownerName: $record['payload']['name'],
            storeName: $record['payload']['store_name'],
            expiresMinutes: self::OTP_TTL_MINUTES,
        ));

        return [
            'email' => $email,
            'store_name' => $record['payload']['store_name'],
            'expires_at' => $expiresAt->timestamp,
            'cooldown_until' => $cooldownUntil->timestamp,
        ];
    }

    /**
     * Re-issue a fresh 6-digit OTP code for an active pending registration.
     *
     * @return array{email: string, store_name: string, expires_at: int, cooldown_until: int}
     */
    public function resend(string $email): array
    {
        $normalizedEmail = strtolower(trim($email));
        $cooldownRemaining = $this->cooldownRemaining($normalizedEmail);

        if ($cooldownRemaining > 0) {
            throw ValidationException::withMessages([
                'otp_code' => "Tunggu {$cooldownRemaining} detik sebelum mengirim ulang kode verifikasi.",
            ]);
        }

        $key = $this->otpCacheKey($normalizedEmail);

        /** @var array{payload?: array{store_name: string, phone: string, address: string, name: string, email: string, password_hash: string}}|null $existing */
        $existing = Cache::get($key);

        if (! is_array($existing) || ! isset($existing['payload'])) {
            throw ValidationException::withMessages([
                'otp_code' => 'Sesi pendaftaran sudah kedaluwarsa. Silakan lengkapi data pendaftaran kembali.',
            ]);
        }

        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::OTP_TTL_MINUTES);
        $cooldownUntil = now()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        $record = [
            'otp_hash' => Hash::make($otpCode),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
            'payload' => $existing['payload'],
        ];

        Cache::put($key, $record, $expiresAt);
        Cache::put($this->cooldownCacheKey($normalizedEmail), $cooldownUntil->timestamp, $cooldownUntil);

        Mail::to($normalizedEmail)->send(new RegistrationOtpMail(
            otpCode: $otpCode,
            ownerName: $record['payload']['name'],
            storeName: $record['payload']['store_name'],
            expiresMinutes: self::OTP_TTL_MINUTES,
        ));

        return [
            'email' => $normalizedEmail,
            'store_name' => $record['payload']['store_name'],
            'expires_at' => $expiresAt->timestamp,
            'cooldown_until' => $cooldownUntil->timestamp,
        ];
    }

    /**
     * Verify a 6-digit OTP code and return the cached registration payload.
     *
     * @return array{store_name: string, phone: string, address: string, name: string, email: string, password_hash: string}
     */
    public function verifyAndConsume(string $email, string $otpCode): array
    {
        $normalizedEmail = strtolower(trim($email));
        $key = $this->otpCacheKey($normalizedEmail);

        /** @var array{otp_hash: string, attempts: int, expires_at: int, payload: array{store_name: string, phone: string, address: string, name: string, email: string, password_hash: string}}|null $record */
        $record = Cache::get($key);

        if (! is_array($record) || ($record['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($key);

            throw ValidationException::withMessages([
                'otp_code' => 'Kode verifikasi sudah kedaluwarsa atau belum dikirim. Silakan kirim ulang kode.',
            ]);
        }

        if (! Hash::check(trim($otpCode), $record['otp_hash'])) {
            $attempts = ((int) ($record['attempts'] ?? 0)) + 1;
            $remaining = self::MAX_ATTEMPTS - $attempts;

            if ($remaining <= 0) {
                Cache::forget($key);

                throw ValidationException::withMessages([
                    'otp_code' => 'Terlalu banyak percobaan salah. Silakan kirim ulang kode verifikasi baru.',
                ]);
            }

            $record['attempts'] = $attempts;
            $remainingSeconds = max(1, $record['expires_at'] - now()->timestamp);
            Cache::put($key, $record, now()->addSeconds($remainingSeconds));

            throw ValidationException::withMessages([
                'otp_code' => "Kode verifikasi tidak cocok. Sisa percobaan: {$remaining} kali.",
            ]);
        }

        Cache::forget($key);
        Cache::forget($this->cooldownCacheKey($normalizedEmail));

        return $record['payload'];
    }

    public function cooldownRemaining(string $email): int
    {
        $until = Cache::get($this->cooldownCacheKey(strtolower(trim($email))));

        if (! is_int($until)) {
            return 0;
        }

        return max(0, $until - now()->timestamp);
    }

    private function otpCacheKey(string $email): string
    {
        return 'registration_otp:'.hash('sha256', $email);
    }

    private function cooldownCacheKey(string $email): string
    {
        return 'registration_otp_cooldown:'.hash('sha256', $email);
    }
}
