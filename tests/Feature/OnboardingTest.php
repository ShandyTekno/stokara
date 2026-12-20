<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_sees_onboarding_not_completed_until_dismissed(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create([
            'store_id' => $store->id,
            'role' => Role::Admin,
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.onboarding_completed', false)
            );

        $this->actingAs($user)
            ->post(route('onboarding.complete'))
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->onboarding_completed_at);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.onboarding_completed', true)
            );
    }

    public function test_karyawan_can_complete_onboarding_too(): void
    {
        $store = Store::factory()->create();
        $karyawan = User::factory()->create([
            'store_id' => $store->id,
            'role' => Role::Karyawan,
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($karyawan)
            ->post(route('onboarding.complete'))
            ->assertRedirect();

        $this->assertNotNull($karyawan->fresh()->onboarding_completed_at);
    }

    public function test_guest_cannot_complete_onboarding(): void
    {
        $this->post(route('onboarding.complete'))
            ->assertRedirect(route('login'));
    }
}
