<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\StockOutReason;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockIn;
use App\Models\StockInDetail;
use App\Models\StockMovement;
use App\Models\StockOut;
use App\Models\StockOutDetail;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /** Batas stok per barang, jauh di bawah batas kolom INT UNSIGNED MySQL. */
    public const MAX_STOCK = 2_000_000_000;

    /** Batas total transaksi penjualan (kolom DECIMAL(15,2)). */
    public const MAX_SALE_TOTAL = 9_999_999_999_999;

    /**
     * Mencatat barang masuk. Atomik: gagal di satu baris membatalkan semuanya.
     *
     * @param  array{transaction_date: string, supplier_id?: ?int, notes?: ?string, items: array<int, array{product_id: int, quantity: int, is_package?: bool, price: numeric}>}  $data
     */
    public function recordStockIn(array $data, User $user): StockIn
    {
        return DB::transaction(function () use ($data, $user) {
            $storeId = $user->store_id;
            $date = Carbon::parse($data['transaction_date']);

            $this->lockStore($storeId);
            $products = $this->lockProducts($data['items'], $storeId);

            $stockIn = $this->persist(new StockIn([
                'user_id' => $user->id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'transaction_number' => $this->nextNumber(StockIn::class, 'SI', $storeId, $date),
                'transaction_date' => $date->toDateString(),
                'total_cost' => 0,
                'notes' => $data['notes'] ?? null,
            ]), $storeId);

            $total = 0.0;

            foreach (array_values($data['items']) as $i => $item) {
                /** @var Product $product */
                $product = $products[(int) $item['product_id']];
                $inputQty = (int) $item['quantity'];
                $isPackage = filter_var($item['is_package'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($isPackage && ! $product->pack_unit) {
                    throw ValidationException::withMessages([
                        "items.$i.is_package" => "Barang “{$product->name}” tidak memiliki satuan kemasan.",
                    ]);
                }

                $perPack = $isPackage ? max(1, (int) $product->units_per_pack) : 1;
                $quantity = $inputQty * $perPack;
                $before = (int) $product->stock;
                $after = $before + $quantity;

                if ($after > self::MAX_STOCK) {
                    throw ValidationException::withMessages([
                        "items.$i.quantity" => "Stok “{$product->name}” akan melebihi batas maksimum ".number_format(self::MAX_STOCK, 0, ',', '.').'.',
                    ]);
                }

                $price = (float) $item['price'];          // harga per satuan yang dipilih (kemasan atau terkecil)
                $unitCost = round($price / $perPack, 2);  // harga per satuan terkecil
                $subtotal = round($price * $inputQty, 2);
                $total += $subtotal;

                $this->persist(new StockInDetail([
                    'stock_in_id' => $stockIn->id,
                    'product_id' => $product->id,
                    'input_quantity' => $inputQty,
                    'is_package' => $isPackage,
                    'units_per_pack' => $perPack,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                    'expires_at' => ! empty($item['expires_at']) ? $item['expires_at'] : null,
                ]), $storeId);

                $product->stock = $after;
                if ($unitCost > 0) {
                    $previousCost = (float) $product->purchase_price;
                    $product->purchase_price = ($before > 0 && $previousCost > 0)
                        ? round((($before * $previousCost) + ($quantity * $unitCost)) / $after, 2)
                        : $unitCost; // harga pokok rata-rata tertimbang (weighted average)
                }
                $product->save();

                $this->recordMovement(
                    $product, $user, StockMovementType::StockIn, $quantity, $before, $after,
                    $stockIn, "Barang masuk {$stockIn->transaction_number}",
                );
            }

            $stockIn->total_cost = round($total, 2);
            $stockIn->save();

            return $stockIn;
        });
    }

    /**
     * Mencatat barang keluar (rusak, hilang, dan sebagainya). Ditolak jika melebihi stok.
     *
     * @param  array{transaction_date: string, reason: string, notes?: ?string, items: array<int, array{product_id: int, quantity: int}>}  $data
     */
    public function recordStockOut(array $data, User $user): StockOut
    {
        return DB::transaction(function () use ($data, $user) {
            $storeId = $user->store_id;
            $date = Carbon::parse($data['transaction_date']);
            $reason = StockOutReason::from($data['reason']);

            $this->lockStore($storeId);
            $products = $this->lockProducts($data['items'], $storeId);

            $stockOut = $this->persist(new StockOut([
                'user_id' => $user->id,
                'transaction_number' => $this->nextNumber(StockOut::class, 'SO', $storeId, $date),
                'transaction_date' => $date->toDateString(),
                'reason' => $reason,
                'notes' => $data['notes'] ?? null,
            ]), $storeId);

            foreach (array_values($data['items']) as $i => $item) {
                /** @var Product $product */
                $product = $products[(int) $item['product_id']];
                $quantity = (int) $item['quantity'];
                $before = (int) $product->stock; // stok terkini, sudah terkunci

                if ($quantity > $before) {
                    throw ValidationException::withMessages([
                        "items.$i.quantity" => "Stok “{$product->name}” tidak mencukupi. Tersedia {$before} {$product->unit}, diminta {$quantity}.",
                    ]);
                }

                $after = $before - $quantity;

                $this->persist(new StockOutDetail([
                    'stock_out_id' => $stockOut->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                ]), $storeId);

                $product->stock = $after;
                $product->save();

                $this->recordMovement(
                    $product, $user, StockMovementType::StockOut, -$quantity, $before, $after,
                    $stockOut, "Barang keluar {$stockOut->transaction_number} ({$reason->label()})",
                );
            }

            return $stockOut;
        });
    }

    /**
     * Mencatat penjualan. Harga diambil dari database (bukan dari klien). Atomik.
     *
     * @param  array{payment_method: string, amount_paid?: mixed, notes?: ?string, items: array<int, array{product_id: int, quantity: int}>}  $data
     */
    public function recordSale(array $data, User $user): Sale
    {
        return DB::transaction(function () use ($data, $user) {
            $storeId = $user->store_id;
            $now = now();
            $method = PaymentMethod::from($data['payment_method']);

            $this->lockStore($storeId);
            $products = $this->lockProducts($data['items'], $storeId);

            $sale = $this->persist(new Sale([
                'user_id' => $user->id,
                'invoice_number' => $this->nextNumber(Sale::class, 'INV', $storeId, $now, 'invoice_number'),
                'sold_at' => $now,
                'total_amount' => 0,
                'amount_paid' => 0,
                'change_amount' => 0,
                'payment_method' => $method,
                'notes' => $data['notes'] ?? null,
            ]), $storeId);

            $total = 0.0;

            foreach (array_values($data['items']) as $i => $item) {
                /** @var Product $product */
                $product = $products[(int) $item['product_id']];
                $quantity = (int) $item['quantity'];
                $before = (int) $product->stock; // stok terkini, sudah terkunci

                if ($quantity > $before) {
                    throw ValidationException::withMessages([
                        "items.$i.quantity" => "Stok “{$product->name}” tidak mencukupi. Tersedia {$before} {$product->unit}, diminta {$quantity}.",
                    ]);
                }

                $unitPrice = (float) $product->selling_price; // snapshot harga jual
                $unitCost = (float) $product->purchase_price; // snapshot harga beli
                $subtotal = round($unitPrice * $quantity, 2);
                $total = round($total + $subtotal, 2);

                if ($total > self::MAX_SALE_TOTAL) {
                    throw ValidationException::withMessages([
                        "items.$i.quantity" => 'Total transaksi melebihi batas maksimum.',
                    ]);
                }

                $this->persist(new SaleDetail([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                ]), $storeId);

                $after = $before - $quantity;
                $product->stock = $after;
                $product->save();

                $this->recordMovement(
                    $product, $user, StockMovementType::Sale, -$quantity, $before, $after,
                    $sale, "Penjualan {$sale->invoice_number}",
                );
            }

                $grossTotal = $total;
                $discount = round(max(0, (float) ($data['discount_amount'] ?? 0)), 2);

                if ($discount > 0 && ! $user->isAdmin()) {
                    $settings = $user->store?->resolvedSettings() ?? Store::DEFAULT_SETTINGS;
                    if (! ($settings['allow_cashier_discount'] ?? false)) {
                        throw ValidationException::withMessages([
                            'discount_amount' => 'Diskon kasir dikunci oleh pemilik toko.',
                        ]);
                    }
                }

                if ($discount > $grossTotal) {
                    throw ValidationException::withMessages([
                        'discount_amount' => 'Diskon tidak boleh melebihi total belanja.',
                    ]);
                }

                $netTotal = round($grossTotal - $discount, 2);

                if ($method === PaymentMethod::Tunai) {
                    $paid = round((float) ($data['amount_paid'] ?? 0), 2);

                    if ($paid < $netTotal) {
                        throw ValidationException::withMessages([
                            'amount_paid' => 'Uang diterima kurang dari total belanja (Rp '.number_format($netTotal, 0, ',', '.').').',
                        ]);
                    }

                    $change = round($paid - $netTotal, 2);
                } else {
                    $paid = $netTotal; // QRIS: dibayar pas
                    $change = 0.0;
                }

                $sale->total_amount = $netTotal;
                $sale->discount_amount = $discount;
                $sale->amount_paid = $paid;
                $sale->change_amount = $change;
                $sale->save();

            return $sale;
        });
    }

    /**
     * Karyawan atau admin mengajukan pembatalan transaksi (stok belum berubah sebelum disetujui admin).
     */
    public function requestVoid(Sale $sale, string $reason, User $user): Sale
    {
        if ($sale->isVoided()) {
            throw ValidationException::withMessages([
                'reason' => 'Transaksi ini sudah dibatalkan.',
            ]);
        }

        $sale->update([
            'status' => Sale::STATUS_VOID_REQUESTED,
            'void_reason' => trim($reason),
            'void_requested_by' => $user->id,
        ]);

        return $sale;
    }

    /**
     * Hanya admin: menyetujui pembatalan/retur transaksi, mengembalikan stok, dan mencatat mutasi.
     */
    public function approveVoid(Sale $sale, User $admin, ?string $reason = null): Sale
    {
        return DB::transaction(function () use ($sale, $admin, $reason): Sale {
            /** @var Sale $locked */
            $locked = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                throw ValidationException::withMessages([
                    'reason' => 'Transaksi ini sudah dibatalkan sebelumnya.',
                ]);
            }

            $locked->load('details');
            $storeId = $locked->store_id;
            $this->lockStore($storeId);

            $items = $locked->details->map(fn ($d) => ['product_id' => $d->product_id])->all();
            $products = $this->lockProducts($items, $storeId);

            foreach ($locked->details as $detail) {
                /** @var Product|null $product */
                $product = $products[$detail->product_id] ?? null;
                if (! $product) {
                    continue;
                }

                $qty = (int) $detail->quantity;
                $before = (int) $product->stock;
                $after = min(self::MAX_STOCK, $before + $qty);
                $product->stock = $after;
                $product->save();

                $this->recordMovement(
                    $product,
                    $admin,
                    StockMovementType::Adjustment,
                    $qty,
                    $before,
                    $after,
                    $locked,
                    "Pembatalan/Retur {$locked->invoice_number}",
                );
            }

            $finalReason = trim((string) ($reason ?: $locked->void_reason ?: 'Dibatalkan oleh pemilik toko'));

            $locked->update([
                'status' => Sale::STATUS_VOIDED,
                'void_reason' => $finalReason,
                'void_requested_by' => $locked->void_requested_by ?? $admin->id,
                'void_approved_by' => $admin->id,
                'voided_at' => now(),
            ]);

            return $locked;
        });
    }

    /**
     * Hanya admin: menolak pengajuan pembatalan sehingga transaksi tetap sah.
     */
    public function rejectVoid(Sale $sale): Sale
    {
        if ($sale->isVoided()) {
            throw ValidationException::withMessages([
                'reason' => 'Transaksi yang sudah dibatalkan tidak bisa dipulihkan.',
            ]);
        }

        $sale->update([
            'status' => Sale::STATUS_COMPLETED,
            'void_reason' => null,
            'void_requested_by' => null,
        ]);

        return $sale;
    }

    /**
     * Menyesuaikan stok sistem agar sesuai dengan stok fisik (Stock Opname).
     *
     * @param  array{notes?: ?string, items: array<int, array{product_id: int, actual_stock: int}>}  $data
     */
    public function recordOpname(array $data, User $user): int
    {
        return DB::transaction(function () use ($data, $user) {
            $storeId = $user->store_id;
            $products = $this->lockProducts($data['items'], $storeId);
            $noteBase = trim((string) ($data['notes'] ?? ''));
            $adjusted = 0;

            foreach ($data['items'] as $item) {
                /** @var Product $product */
                $product = $products[(int) $item['product_id']];
                $actual = (int) $item['actual_stock'];
                $before = (int) $product->stock;
                $diff = $actual - $before;

                if ($diff === 0) {
                    continue;
                }

                $product->stock = $actual;
                $product->save();

                $note = $noteBase !== ''
                    ? "Stock Opname: {$noteBase}"
                    : 'Penyesuaian stok fisik (Stock Opname)';

                $this->recordMovement(
                    $product,
                    $user,
                    StockMovementType::Adjustment,
                    $diff,
                    $before,
                    $actual,
                    $product,
                    $note,
                );

                $adjusted++;
            }

            if ($adjusted === 0) {
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada selisih stok yang perlu disesuaikan.',
                ]);
            }

            return $adjusted;
        });
    }

    /** Kunci baris toko agar penomoran transaksi tidak bisa kembar. Selalu dipanggil sebelum lockProducts. */
    private function lockStore(int $storeId): void
    {
        Store::query()->whereKey($storeId)->lockForUpdate()->first();
    }

    /** Kunci baris barang (berurutan menurut ID) dan pastikan semuanya milik toko ini. */
    private function lockProducts(array $items, int $storeId): Collection
    {
        $ids = collect($items)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $products = Product::query()
            ->where('products.store_id', $storeId)
            ->whereIn('products.id', $ids)
            ->orderBy('products.id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'items' => 'Ada barang yang tidak valid atau sudah dihapus.',
            ]);
        }

        return $products;
    }

    private function nextNumber(string $modelClass, string $prefix, int $storeId, Carbon $date, string $column = 'transaction_number'): string
    {
        $base = $prefix.'-'.$date->format('Ymd').'-';

        $last = $modelClass::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where($column, 'like', $base.'%')
            ->max($column);

        $sequence = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $base.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function recordMovement(
        Product $product,
        User $user,
        StockMovementType $type,
        int $change,
        int $before,
        int $after,
        Model $reference,
        string $notes,
    ): void {
        $this->persist(new StockMovement([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'type' => $type,
            'quantity_change' => $change,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $reference->getMorphClass(),
            'reference_id' => $reference->getKey(),
            'notes' => $notes,
        ]), $user->store_id);
    }

    /** store_id diisi eksplisit (tidak mass-assignable) sehingga service tidak bergantung pada Auth. */
    private function persist(Model $model, int $storeId): Model
    {
        $model->store_id = $storeId;
        $model->save();

        return $model;
    }
}
