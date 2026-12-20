<?php

namespace Tests\Feature\Auth;

use App\Mail\RegistrationOtpMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_with_email_otp(): void
    {
        Mail::fake();

        $this->post('/register/send-otp', [
            'store_name' => 'Toko Test',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10, Bandung',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasNoErrors();

        $otpCode = null;
        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail) use (&$otpCode): bool {
            $otpCode = $mail->otpCode;

            return $mail->hasTo('test@example.com');
        });

        $this->assertNotNull($otpCode);

        $response = $this->post('/register', [
            'email' => 'test@example.com',
            'otp_code' => $otpCode,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
