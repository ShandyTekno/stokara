<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockOpnameAndEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $admin;

    private User $karyawan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create([
            'name' => 'Toko Sembako Test',
            'phone' => '081234567890',
            'address' => 'Jl. Test No. 1',
            'settings' => [
                'receipt_footer' => 'Terima kasih sudah mampir!',
            ],
        ]);

        $this->admin = User::factory()->create([
            'store_id' => $this->store->id,
            'role' => Role::Admin,
        ]);

        $this->karyawan = User::factory()->create([
            'store_id' => $this->store->id,
            'role' => Role::Karyawan,
        ]);
    }

    public function test_admin_can_perform_stock_opname_and_movement_is_recorded(): void
    {
        $product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 20,
            'min_stock' => 5,
        ]);

        $this->actingAs($this->admin)
            ->post(route('stock-opnames.store'), [
                'notes' => 'Cek gudang mingguan',
                'items' => [
                    ['product_id' => $product->id, 'actual_stock' => 17],
                ],
            ])
            ->assertRedirect(route('stock-opnames.index'));

        $product->refresh();
        $this->assertSame(17, $product->stock);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovementType::Adjustment->value,
            'quantity_change' => -3,
            'stock_before' => 20,
            'stock_after' => 17,
        ]);
    }

    public function test_karyawan_cannot_access_stock_opname(): void
    {
        $this->actingAs($this->karyawan)
            ->get(route('stock-opnames.index'))
            ->assertForbidden();
    }

    public function test_dashboard_includes_profit_stats_and_header_stock_alerts(): void
    {
        $product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 3,
            'min_stock' => 5,
            'purchase_price' => 10000,
            'selling_price' => 15000,
        ]);

        app(StockService::class)->recordSale([
            'payment_method' => 'tunai',
            'amount_paid' => 50000,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ], $this->admin);

        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.today_sales', 30000)
                ->where('stats.today_profit', 10000)
                ->where('stockAlerts.count', 1)
                ->has('stockAlerts.items', 1)
            );
    }

    public function test_sale_receipt_receives_store_settings_and_footer(): void
    {
        $product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 10,
            'selling_price' => 12000,
        ]);

        $sale = app(StockService::class)->recordSale([
            'payment_method' => 'qris',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ], $this->admin);

        $this->actingAs($this->admin)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('store.name', 'Toko Sembako Test')
                ->where('store.phone', '081234567890')
                ->where('store.receipt_footer', 'Terima kasih sudah mampir!')
            );
    }
}
