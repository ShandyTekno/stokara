<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Mail\RegistrationOtpMail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreOwnerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'store_name' => 'Toko Berkah',
            'phone' => '081234567890',
            'address' => 'Jl. Sudirman No. 45, Kec. Coblong, Bandung',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $override);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function requestOtpAndCaptureCode(array $override = []): string
    {
        $payload = $this->payload($override);
        $email = strtolower($payload['email']);

        $this->post('/register/send-otp', $payload)->assertSessionHasNoErrors();

        $captured = null;
        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail) use ($email, &$captured): bool {
            if ($mail->hasTo($email)) {
                $captured = $mail->otpCode;

                return true;
            }

            return false;
        });

        $this->assertNotNull($captured, 'Kode OTP seharusnya terkirim lewat email.');

        return $captured;
    }

    public function test_registration_requires_otp_before_creating_store_and_admin_user(): void
    {
        Mail::fake();

        $otpCode = $this->requestOtpAndCaptureCode();

        // Sebelum OTP diverifikasi, belum ada toko atau akun spam masuk ke database.
        $this->assertDatabaseCount('stores', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();

        $response = $this->post('/register', [
            'email' => 'budi@example.com',
            'otp_code' => $otpCode,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Toko Berkah', $user->store->name);
        $this->assertSame('081234567890', $user->store->phone);
        $this->assertSame('Jl. Sudirman No. 45, Kec. Coblong, Bandung', $user->store->address);
        $this->assertDatabaseCount('stores', 1);
    }

    public function test_store_identity_fields_are_required_and_validated(): void
    {
        Mail::fake();

        $this->post('/register/send-otp', $this->payload([
            'store_name' => '',
            'phone' => '123',
            'address' => 'pendek',
        ]))->assertSessionHasErrors(['store_name', 'phone', 'address']);

        Mail::assertNothingSent();
        $this->assertGuest();
        $this->assertDatabaseCount('stores', 0);
    }

    public function test_honeypot_blocks_spam_bots(): void
    {
        Mail::fake();

        $this->post('/register/send-otp', $this->payload([
            'website' => 'https://spam.example.com',
        ]))->assertSessionHasErrors('website');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('stores', 0);
    }

    public function test_wrong_otp_is_rejected_and_locked_after_five_attempts(): void
    {
        Mail::fake();

        $otpCode = $this->requestOtpAndCaptureCode();
        $wrongCode = $otpCode === '000000' ? '999999' : '000000';

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/register', [
                'email' => 'budi@example.com',
                'otp_code' => $wrongCode,
            ])->assertSessionHasErrors('otp_code');
        }

        // Setelah 5 kali salah, bahkan kode yang benar tidak lagi berlaku.
        $this->post('/register', [
            'email' => 'budi@example.com',
            'otp_code' => $otpCode,
        ])->assertSessionHasErrors('otp_code');

        $this->assertGuest();
        $this->assertDatabaseCount('stores', 0);
    }

    public function test_resend_otp_enforces_cooldown_and_reissues_code_after_cooldown(): void
    {
        Mail::fake();

        $firstOtp = $this->requestOtpAndCaptureCode();

        // Langsung kirim ulang tanpa menunggu cooldown ditolak.
        $this->post('/register/resend-otp', ['email' => 'budi@example.com'])
            ->assertSessionHasErrors('otp_code');

        $this->travel(61)->seconds();

        $this->post('/register/resend-otp', ['email' => 'budi@example.com'])
            ->assertSessionHasNoErrors();

        $sent = Mail::sent(RegistrationOtpMail::class);
        $this->assertCount(2, $sent);
        $latestOtp = $sent->last()->otpCode;

        $this->post('/register', [
            'email' => 'budi@example.com',
            'otp_code' => $latestOtp,
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertNotEmpty($firstOtp);
    }

    public function test_role_cannot_be_injected_through_registration(): void
    {
        Mail::fake();

        $otpCode = $this->requestOtpAndCaptureCode([
            'role' => 'karyawan',
            'store_id' => 999,
        ]);

        $this->post('/register', [
            'email' => 'budi@example.com',
            'otp_code' => $otpCode,
            'role' => 'karyawan',
            'store_id' => 999,
        ]);

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertNotSame(999, $user->store_id);
    }

    public function test_each_registration_gets_its_own_isolated_store(): void
    {
        Mail::fake();

        $otpBudi = $this->requestOtpAndCaptureCode();
        $this->post('/register', ['email' => 'budi@example.com', 'otp_code' => $otpBudi]);
        auth()->logout();

        $otpSiti = $this->requestOtpAndCaptureCode([
            'email' => 'siti@example.com',
            'store_name' => 'Toko Siti',
        ]);
        $this->post('/register', ['email' => 'siti@example.com', 'otp_code' => $otpSiti]);

        $this->assertDatabaseCount('stores', 2);
        $this->assertNotSame(
            User::where('email', 'budi@example.com')->value('store_id'),
            User::where('email', 'siti@example.com')->value('store_id'),
        );
    }

    public function test_guest_auth_pages_use_neutral_platform_branding_not_first_store(): void
    {
        Store::factory()->create([
            'name' => 'Toko Rahasia Pertama',
            'app_name' => 'BRAND-PRIBADI',
            'phone' => '089999999999',
            'address' => 'Alamat Pribadi Toko 1',
            'settings' => ['theme_color' => 'rose'],
        ]);

        $this->get('/login')->assertInertia(fn (Assert $page) => $page
            ->where('site.app_name', config('app.name', 'STOKARA'))
            ->where('site.store_name', 'Platform Manajemen Stok & Kasir')
            ->where('site.phone', null)
            ->where('site.address', null)
            ->where('site.settings.theme_color', 'blue')
        );
    }

    public function test_otp_send_endpoint_is_rate_limited(): void
    {
        Mail::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/register/send-otp', $this->payload(['email' => "pemilik{$i}@example.com"]));
        }

        $this->post('/register/send-otp', $this->payload(['email' => 'pemilik6@example.com']))
            ->assertStatus(429);
    }
}
