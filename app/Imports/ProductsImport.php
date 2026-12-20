<?php

namespace App\Imports;

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProductsImport implements ToCollection, WithHeadingRow
{
    public int $imported = 0;

    public int $skipped = 0;

    /** @var array<int, string> */
    public array $errors = [];

    public function __construct(
        private readonly User $user,
        private readonly ProductService $productService,
    ) {}

    public function collection(Collection $rows): void
    {
        $store = $this->user->store;
        $storeId = (int) $this->user->store_id;

        DB::transaction(function () use ($rows, $store, $storeId): void {
            $rowNumber = 1;

            foreach ($rows as $row) {
                $rowNumber++;

                if ($this->imported + $this->skipped >= 500) {
                    $this->errors[] = 'Batas maksimal 500 baris per impor tercapai.';
                    break;
                }

                $name = trim((string) ($row['nama_barang'] ?? $row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $rawCode = strtoupper(trim((string) ($row['kode_opsional'] ?? $row['kode'] ?? $row['code'] ?? '')));
                $code = $rawCode !== '' ? substr($rawCode, 0, 50) : $this->productService->generateCode($name, $storeId);

                $exists = Product::withTrashed()
                    ->where('store_id', $storeId)
                    ->where('code', $code)
                    ->exists();

                if ($exists) {
                    $this->skipped++;
                    $this->errors[] = "Baris {$rowNumber}: kode \"{$code}\" sudah terdaftar.";
                    continue;
                }

                $catName = trim((string) ($row['kategori'] ?? $row['category'] ?? ''));
                $categoryId = null;
                if ($catName !== '') {
                    $category = Category::where('store_id', $storeId)->where('name', $catName)->first();
                    if (! $category) {
                        $category = $store->categories()->create(['name' => substr($catName, 0, 100)]);
                    }
                    $categoryId = $category->id;
                }

                $supName = trim((string) ($row['pemasok'] ?? $row['supplier'] ?? ''));
                $supplierId = null;
                if ($supName !== '') {
                    $supplier = Supplier::where('store_id', $storeId)->where('name', $supName)->first();
                    if (! $supplier) {
                        $supplier = $store->suppliers()->create(['name' => substr($supName, 0, 120)]);
                    }
                    $supplierId = $supplier->id;
                }

                $unit = trim((string) ($row['satuan'] ?? $row['unit'] ?? 'pcs')) ?: 'pcs';
                $packUnit = trim((string) ($row['satuan_kemasan'] ?? $row['pack_unit'] ?? ''));
                $unitsPerPack = max(1, (int) ($row['isi_kemasan'] ?? $row['units_per_pack'] ?? 1));
                $purchasePrice = max(0, (float) ($row['harga_beli'] ?? $row['purchase_price'] ?? 0));
                $sellingPrice = max(0, (float) ($row['harga_jual'] ?? $row['selling_price'] ?? 0));
                $initialStock = max(0, (int) ($row['stok_awal'] ?? $row['initial_stock'] ?? 0));
                $minStock = max(0, (int) ($row['stok_minimum'] ?? $row['min_stock'] ?? 5));
                $photoUrl = trim((string) ($row['url_gambar'] ?? $row['photo_url'] ?? ''));
                $validPhoto = (str_starts_with($photoUrl, 'http://') || str_starts_with($photoUrl, 'https://'))
                    ? substr($photoUrl, 0, 1000)
                    : null;

                $product = $store->products()->make([
                    'category_id' => $categoryId,
                    'supplier_id' => $supplierId,
                    'code' => $code,
                    'name' => substr($name, 0, 150),
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'unit' => substr($unit, 0, 20),
                    'pack_unit' => $packUnit !== '' ? substr($packUnit, 0, 20) : null,
                    'units_per_pack' => $packUnit !== '' ? $unitsPerPack : 1,
                    'min_stock' => $minStock,
                ]);
                $product->stock = $initialStock;
                $product->photo = $validPhoto;
                $product->save();

                if ($initialStock > 0) {
                    $store->stockMovements()->create([
                        'product_id' => $product->id,
                        'user_id' => $this->user->id,
                        'type' => StockMovementType::InitialStock,
                        'quantity_change' => $initialStock,
                        'stock_before' => 0,
                        'stock_after' => $initialStock,
                        'description' => 'Impor barang via Excel',
                    ]);
                }

                $this->imported++;
            }
        });
    }
}
