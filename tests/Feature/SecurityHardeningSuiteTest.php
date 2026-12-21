<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Product;
use App\Models\SecurityLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityHardeningSuiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_karyawan_cannot_access_security_center(): void
    {
        $store = Store::factory()->create();
        $karyawan = User::factory()->karyawan()->for($store)->create();

        $this->actingAs($karyawan)
            ->get(route('security.index'))
            ->assertForbidden();
    }

    public function test_security_center_is_strictly_isolated_per_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();
        $adminA = User::factory()->for($storeA)->create(['role' => Role::Admin]);

        $logA = new SecurityLog([
            'event' => 'login_failed',
            'severity' => 'warning',
            'description' => 'Kejadian Toko A',
        ]);
        $logA->store_id = $storeA->id;
        $logA->save();

        $logB = new SecurityLog([
            'event' => 'login_failed',
            'severity' => 'high',
            'description' => 'Rahasia Toko B',
        ]);
        $logB->store_id = $storeB->id;
        $logB->save();

        $this->actingAs($adminA)
            ->get(route('security.index'))
            ->assertOk()
            ->assertSee('Kejadian Toko A')
            ->assertDontSee('Rahasia Toko B');
    }

    public function test_store_logo_rejects_svg_upload_to_prevent_xss(): void
    {
        $store = Store::factory()->create();
        $admin = User::factory()->for($store)->create(['role' => Role::Admin]);
        $svg = UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml');

        $this->actingAs($admin)
            ->post(route('settings.update'), [
                'name' => $store->name,
                'theme_color' => 'blue',
                'sidebar_style' => 'dark',
                'font_family' => 'figtree',
                'font_size' => 'md',
                'border_radius' => 'rounded',
                'logo' => $svg,
            ])
            ->assertSessionHasErrors('logo');
    }

    public function test_sale_idempotency_prevents_double_stock_deduction(): void
    {
        $store = Store::factory()->create();
        $admin = User::factory()->for($store)->create(['role' => Role::Admin]);
        $product = Product::factory()->for($store)->create([
            'stock' => 20,
            'selling_price' => 10000,
            'purchase_price' => 8000,
        ]);

        $payload = [
            'payment_method' => PaymentMethod::Tunai->value,
            'amount_paid' => 20000,
            'idempotency_key' => 'idem-test-12345',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ];

        $this->actingAs($admin)->post(route('sales.store'), $payload)->assertRedirect();
        $this->actingAs($admin)->post(route('sales.store'), $payload)->assertRedirect();

        $this->assertSame(18, $product->fresh()->stock);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_failed_login_and_price_change_write_security_audit_logs(): void
    {
        $store = Store::factory()->create();
        $admin = User::factory()->for($store)->create(['role' => Role::Admin, 'email' => 'owner@toko.test']);
        $product = Product::factory()->for($store)->create([
            'code' => 'BRG-01',
            'name' => 'Gula',
            'purchase_price' => 10000,
            'selling_price' => 12000,
        ]);

        $this->post('/login', [
            'email' => 'owner@toko.test',
            'password' => 'salah-banget',
        ]);

        $this->assertDatabaseHas('security_logs', [
            'store_id' => $store->id,
            'event' => 'login_failed',
        ]);

        $this->actingAs($admin)
            ->put(route('products.update', $product), [
                'code' => 'BRG-01',
                'name' => 'Gula',
                'purchase_price' => 11000,
                'selling_price' => 14000,
                'unit' => $product->unit,
                'units_per_pack' => 1,
                'min_stock' => $product->min_stock,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('security_logs', [
            'store_id' => $store->id,
            'event' => 'price_changed',
        ]);
    }

    public function test_turnstile_blocks_login_when_configured_and_token_invalid(): void
    {
        config([
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'https://challenges.cloudflare.com/*' => Http::response(['success' => false], 200),
        ]);

        $user = User::factory()->create(['role' => Role::Admin]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'cf_turnstile_token' => 'bad-token',
        ])->assertSessionHasErrors('cf_turnstile_token');

        $this->assertGuest();
    }
}
