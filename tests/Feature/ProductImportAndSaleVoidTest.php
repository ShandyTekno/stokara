<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductImportAndSaleVoidTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $admin;

    private User $karyawan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create();
        $this->admin = User::factory()->create(['store_id' => $this->store->id, 'role' => Role::Admin]);
        $this->karyawan = User::factory()->create(['store_id' => $this->store->id, 'role' => Role::Karyawan]);
    }

    public function test_admin_can_download_template_and_import_products_from_csv(): void
    {
        $this->actingAs($this->admin)
            ->get(route('products.import.template'))
            ->assertOk();

        $this->actingAs($this->karyawan)
            ->get(route('products.import.template'))
            ->assertForbidden();

        $csv = implode("\n", [
            'nama_barang,kode_opsional,kategori,pemasok,satuan,satuan_kemasan,isi_kemasan,harga_beli,harga_jual,stok_awal,stok_minimum,url_gambar',
            'Kopi Kapal Api 165g,,Minuman Sachet,Agen Kopi Jaya,bungkus,Dus,20,12000,15000,25,5,https://example.com/kopi.jpg',
            'Susu Kental Manis,SKM-001,Susu,Agen Kopi Jaya,kaleng,,1,10000,12500,15,5,',
        ]);

        $file = UploadedFile::fake()->createWithContent('barang.csv', $csv);

        $this->actingAs($this->admin)
            ->post(route('products.import'), ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('products', [
            'store_id' => $this->store->id,
            'name' => 'Kopi Kapal Api 165g',
            'stock' => 25,
            'photo' => 'https://example.com/kopi.jpg',
        ]);
        $this->assertDatabaseHas('products', [
            'store_id' => $this->store->id,
            'code' => 'SKM-001',
            'stock' => 15,
        ]);
    }

    public function test_sale_discount_is_locked_for_karyawan_unless_enabled_by_owner(): void
    {
        $product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 20,
            'purchase_price' => 10000,
            'selling_price' => 15000,
        ]);

        // Default: karyawan tidak boleh memberi diskon tanpa izin pemilik
        $this->actingAs($this->karyawan)->post(route('sales.store'), [
            'payment_method' => PaymentMethod::Tunai->value,
            'amount_paid' => 50000,
            'discount_amount' => 5000,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('discount_amount');

        // Admin selalu bisa memberi diskon
        $this->actingAs($this->admin)->post(route('sales.store'), [
            'payment_method' => PaymentMethod::Tunai->value,
            'amount_paid' => 50000,
            'discount_amount' => 5000,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        // 2 * 15.000 = 30.000 - 5.000 diskon = 25.000; kembalian = 50.000 - 25.000 = 25.000
        $this->assertEquals(25000.0, (float) $sale->total_amount);
        $this->assertEquals(5000.0, (float) $sale->discount_amount);
        $this->assertEquals(25000.0, (float) $sale->change_amount);

        // Jika pemilik mengizinkan diskon kasir, karyawan bisa memberi diskon
        $this->store->update(['settings' => ['allow_cashier_discount' => true]]);

        $this->actingAs($this->karyawan)->post(route('sales.store'), [
            'payment_method' => PaymentMethod::Tunai->value,
            'amount_paid' => 30000,
            'discount_amount' => 2000,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertRedirect();
    }

    public function test_karyawan_cannot_void_sale_without_admin_approval(): void
    {
        $product = Product::factory()->create([
            'store_id' => $this->store->id,
            'stock' => 20,
            'selling_price' => 10000,
        ]);

        $this->actingAs($this->karyawan)->post(route('sales.store'), [
            'payment_method' => PaymentMethod::Tunai->value,
            'amount_paid' => 30000,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $sale = Sale::firstOrFail();
        $this->assertSame(17, $product->fresh()->stock);

        // Karyawan mengajukan pembatalan -> stok belum kembali, status jadi void_requested
        $this->actingAs($this->karyawan)
            ->post(route('sales.void.request', $sale), ['reason' => 'Pembeli salah ambil barang'])
            ->assertRedirect();

        $this->assertSame(Sale::STATUS_VOID_REQUESTED, $sale->fresh()->status);
        $this->assertSame(17, $product->fresh()->stock);

        // Karyawan dilarang menyetujui atau menolak pembatalan sendiri
        $this->actingAs($this->karyawan)
            ->post(route('sales.void.approve', $sale))
            ->assertForbidden();

        $this->actingAs($this->karyawan)
            ->post(route('sales.void.reject', $sale))
            ->assertForbidden();

        // Admin menyetujui pembatalan -> stok kembali 20, status voided
        $this->actingAs($this->admin)
            ->post(route('sales.void.approve', $sale))
            ->assertRedirect();

        $sale->refresh();
        $this->assertSame(Sale::STATUS_VOIDED, $sale->status);
        $this->assertSame($this->admin->id, $sale->void_approved_by);
        $this->assertSame(20, $product->fresh()->stock);
    }
}
