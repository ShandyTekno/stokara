<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StockOutReason;
use App\Models\Product;
use App\Models\StockInDetail;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpiryAlertTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $admin;

    private User $karyawan;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create();
        $this->admin = User::factory()->create(['store_id' => $this->store->id, 'role' => Role::Admin]);
        $this->karyawan = User::factory()->create(['store_id' => $this->store->id, 'role' => Role::Karyawan]);
        $this->supplier = Supplier::factory()->create(['store_id' => $this->store->id, 'name' => 'PT Segar Jaya']);
        $this->product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 20,
            'purchase_price' => 5000,
        ]);
    }

    public function test_stock_in_saves_expiry_date_and_appears_on_dashboard(): void
    {
        $this->actingAs($this->admin)->post(route('stock-ins.store'), [
            'transaction_date' => today()->toDateString(),
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'is_package' => false,
                    'price' => 5000,
                    'expires_at' => today()->addDays(4)->toDateString(),
                ],
            ],
        ])->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('expiringBatches', 1)
                ->where('expiringBatches.0.supplier', 'PT Segar Jaya')
                ->where('expiringBatches.0.days_left', 4)
            );
    }

    public function test_owner_can_mark_expired_batch_as_sold_out_without_changing_stock(): void
    {
        $this->actingAs($this->admin)->post(route('stock-ins.store'), [
            'transaction_date' => today()->toDateString(),
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'is_package' => false,
                    'price' => 5000,
                    'expires_at' => today()->subDays(1)->toDateString(),
                ],
            ],
        ]);

        $detail = StockInDetail::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('expiry-alerts.resolve', $detail), ['action' => 'sold_out'])
            ->assertRedirect();

        $this->assertSame(25, $this->product->fresh()->stock);
        $this->assertSame('sold_out', $detail->fresh()->expiry_resolution);
        $this->assertNotNull($detail->fresh()->expiry_resolved_at);

        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->has('expiringBatches', 0));
    }

    public function test_owner_can_dispose_expired_qty_which_records_stock_out(): void
    {
        $this->actingAs($this->admin)->post(route('stock-ins.store'), [
            'transaction_date' => today()->toDateString(),
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'is_package' => false,
                    'price' => 5000,
                    'expires_at' => today()->toDateString(),
                ],
            ],
        ]);

        $detail = StockInDetail::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('expiry-alerts.resolve', $detail), [
                'action' => 'dispose',
                'disposed_qty' => 4,
            ])
            ->assertRedirect();

        $this->assertSame(26, $this->product->fresh()->stock);
        $this->assertSame('disposed', $detail->fresh()->expiry_resolution);
        $this->assertSame(4, $detail->fresh()->expiry_disposed_qty);
        $this->assertDatabaseHas('stock_outs', [
            'store_id' => $this->store->id,
            'reason' => StockOutReason::Kadaluarsa->value,
        ]);
    }

    public function test_karyawan_cannot_resolve_expiry_alerts(): void
    {
        $this->actingAs($this->admin)->post(route('stock-ins.store'), [
            'transaction_date' => today()->toDateString(),
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'is_package' => false,
                    'price' => 5000,
                    'expires_at' => today()->toDateString(),
                ],
            ],
        ]);

        $detail = StockInDetail::firstOrFail();

        $this->actingAs($this->karyawan)
            ->post(route('expiry-alerts.resolve', $detail), ['action' => 'sold_out'])
            ->assertForbidden();
    }
}
