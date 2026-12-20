<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SingleDeviceSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_logging_in_from_second_device_kicks_first_device_with_warning(): void
    {
        $store = Store::factory()->create();
        $owner = User::factory()->create([
            'store_id' => $store->id,
            'role' => Role::Admin,
            'email' => 'owner@example.com',
            'password' => 'password123',
        ]);

        // Perangkat 1 login
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0')
            ->post('/login', [
                'email' => 'owner@example.com',
                'password' => 'password123',
            ])
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionMissing('warning');

        $tokenDevice1 = session('active_session_token');
        $this->assertNotNull($tokenDevice1);

        // Simulasikan perangkat 2 login dengan sesi baru
        $this->flushSession();
        auth()->logout();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0')
            ->post('/login', [
                'email' => 'owner@example.com',
                'password' => 'password123',
            ])
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionHas('warning');

        $tokenDevice2 = session('active_session_token');
        $this->assertNotSame($tokenDevice1, $tokenDevice2);

        // Perangkat 1 memakai token lama: otomatis dikeluarkan dengan peringatan
        $responseDevice1 = $this->actingAs($owner->fresh())
            ->withSession(['active_session_token' => $tokenDevice1])
            ->get(route('dashboard'));

        $responseDevice1->assertRedirect(route('login'));
        $responseDevice1->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_normal_logout_clears_active_session_so_next_login_has_no_warning(): void
    {
        $store = Store::factory()->create();
        $owner = User::factory()->create([
            'store_id' => $store->id,
            'role' => Role::Admin,
            'email' => 'owner2@example.com',
            'password' => 'password123',
        ]);

        $this->post('/login', [
            'email' => 'owner2@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->post('/logout')->assertRedirect('/');
        $this->assertNull($owner->fresh()->active_session_token);

        $this->post('/login', [
            'email' => 'owner2@example.com',
            'password' => 'password123',
        ])
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionMissing('warning');
    }
}
