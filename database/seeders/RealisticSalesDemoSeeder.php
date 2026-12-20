<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockIn;
use App\Models\StockInDetail;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RealisticSalesDemoSeeder extends Seeder
{
    private const DEMO_NOTE = 'Transaksi harian';

    public function run(): void
    {
        $store = Store::firstOrFail();

        $alreadySeeded = Sale::withoutGlobalScopes()
            ->where('store_id', $store->id)
            ->where('notes', self::DEMO_NOTE)
            ->exists();

        if ($alreadySeeded) {
            $this->command?->warn('Data simulasi penjualan 30 hari sudah ada. Seeder dilewati.');

            return;
        }

        $admin = User::where('store_id', $store->id)
            ->where('role', Role::Admin->value)
            ->firstOrFail();

        $karyawan = User::where('store_id', $store->id)
            ->where('role', Role::Karyawan->value)
            ->first() ?? $admin;

        /** @var Collection<string, Product> $products */
        $products = Product::withoutGlobalScopes()
            ->where('store_id', $store->id)
            ->whereNull('deleted_at')
            ->get()
            ->keyBy('code');

        if ($products->isEmpty()) {
            $this->command?->error('Belum ada data barang. Jalankan DemoCatalogSeeder terlebih dahulu.');

            return;
        }

        // Seed deterministik agar hasil realistis dan konsisten.
        mt_srand(20261216);

        // Profil kecepatan jual per produk: [bobot, qty_min, qty_max]
        $profiles = [
            // Fast-moving staples
            'BRS-001' => [14, 2, 5],
            'MNY-001' => [14, 1, 3],
            'TLR-001' => [13, 6, 15],
            'MIE-001' => [13, 2, 6],
            'MIE-002' => [11, 2, 5],
            'GLA-001' => [11, 1, 3],
            'KOP-001' => [12, 3, 10],
            'AIR-001' => [10, 1, 4],
            'AYA-001' => [10, 1, 2],

            // Medium-moving daily items
            'BRS-002' => [7, 2, 5],
            'MNY-002' => [7, 1, 2],
            'MNY-003' => [5, 1, 2],
            'TPG-001' => [7, 1, 3],
            'BWG-001' => [6, 1, 2],
            'BWG-002' => [6, 1, 2],
            'KCP-001' => [5, 1, 2],
            'SAU-001' => [5, 1, 2],
            'SSU-001' => [7, 2, 6],
            'DTR-001' => [7, 3, 8],
            'SBN-001' => [6, 1, 3],
            'SBN-002' => [5, 1, 2],
            'SMP-001' => [6, 3, 8],
            'PWG-001' => [6, 3, 8],
            'GRM-001' => [4, 1, 2],
            'BSK-001' => [5, 1, 3],

            // Slow-moving (sengaja jarang terjual agar muncul di bagian Perputaran Lambat)
            'TPG-002' => [1, 1, 1],
            'TEH-001' => [1, 1, 1],
            // PST-001 (Pasta Gigi) sengaja tidak masuk pool agar 0 terjual (modal tertahan)
        ];

        // Daftar berbobot untuk sampling cepat
        $weightedPool = [];
        foreach ($profiles as $code => [$weight, $minQty, $maxQty]) {
            if (! $products->has($code)) {
                continue;
            }
            for ($w = 0; $w < $weight; $w++) {
                $weightedPool[] = $code;
            }
        }

        // Target stok akhir untuk demo Analisis AI pada hari terakhir:
        // Habis (0), Menipis / Mendesak, dan sisanya Aman
        $stopRestockLastDays = ['MNY-001', 'SBN-001', 'BRS-001', 'TLR-001', 'MIE-001', 'KOP-001', 'TPG-001', 'MNY-002', 'AYA-001'];

        $endDate = today()->startOfDay();
        $startDate = $endDate->copy()->subDays(29); // 30 hari penuh hingga hari ini

        // Lacak stok berjalan di memori (akan disinkronkan ke DB via StockMovement & Product)
        $runningStock = [];
        foreach ($products as $code => $product) {
            $runningStock[$code] = (int) $product->stock;
        }

        $totalSalesCreated = 0;
        $totalStockInsCreated = 0;
        $totalRevenue = 0.0;

        DB::transaction(function () use (
            $store,
            $admin,
            $karyawan,
            $products,
            $profiles,
            $weightedPool,
            $stopRestockLastDays,
            $startDate,
            $endDate,
            &$runningStock,
            &$totalSalesCreated,
            &$totalStockInsCreated,
            &$totalRevenue
        ): void {
            $stockInSeqByDate = [];
            $pendingSales = [];
            $pendingSaleDetails = [];
            $pendingSaleMovements = [];
            $pendingStockInDetails = [];
            $pendingStockInMovements = [];

            for ($day = $startDate->copy(); $day->lte($endDate); $day->addDay()) {
                $dateKey = $day->format('Ymd');
                $daysFromEnd = (int) $day->diffInDays($endDate);
                $isWeekend = $day->isSaturday() || $day->isSunday();
                $isPayday = $day->day >= 25 || $day->day <= 2;

                // 1. Cek restock pemasok di pagi hari (sebelum toko ramai)
                $restockItems = [];
                foreach ($products as $code => $product) {
                    if ($daysFromEnd <= 5 && in_array($code, $stopRestockLastDays, true)) {
                        continue;
                    }

                    $threshold = max((int) $product->min_stock, 15);
                    if ($runningStock[$code] <= $threshold) {
                        $perPack = max(1, (int) $product->units_per_pack);
                        $packsToBuy = $perPack >= 100 ? 1 : ($perPack >= 25 ? 2 : 3);
                        $restockItems[] = [$product, $packsToBuy, $perPack];
                    }
                }

                if ($restockItems !== []) {
                    // Kelompokkan per supplier agar transaksi barang masuk realistis
                    $bySupplier = [];
                    foreach ($restockItems as $entry) {
                        $supplierId = $entry[0]->supplier_id ?? 0;
                        $bySupplier[$supplierId][] = $entry;
                    }

                    foreach ($bySupplier as $supplierId => $entries) {
                        $stockInSeqByDate[$dateKey] = ($stockInSeqByDate[$dateKey] ?? $this->nextStockInSequence($store->id, $dateKey)) + 1;
                        $txNumber = sprintf('BM-%s-%04d', $dateKey, $stockInSeqByDate[$dateKey]);
                        $restockTime = $day->copy()->setTime(7, mt_rand(10, 45), mt_rand(0, 59));

                        $totalCost = 0.0;
                        foreach ($entries as [$product, $packs, $perPack]) {
                            $totalCost += ($packs * $perPack) * (float) $product->purchase_price;
                        }

                        $stockIn = new StockIn([
                            'user_id' => $admin->id,
                            'supplier_id' => $supplierId > 0 ? $supplierId : null,
                            'transaction_number' => $txNumber,
                            'transaction_date' => $day->toDateString(),
                            'total_cost' => $totalCost,
                            'notes' => 'Restock berkala dari pemasok',
                        ]);
                        $stockIn->store_id = $store->id;
                        $stockIn->created_at = $restockTime;
                        $stockIn->updated_at = $restockTime;
                        $stockIn->save();

                        foreach ($entries as [$product, $packs, $perPack]) {
                            $qtyAdded = $packs * $perPack;
                            $unitCost = (float) $product->purchase_price;
                            $ts = $restockTime->toDateTimeString();

                            $pendingStockInDetails[] = [
                                'store_id' => $store->id,
                                'stock_in_id' => $stockIn->id,
                                'product_id' => $product->id,
                                'input_quantity' => $packs,
                                'is_package' => true,
                                'units_per_pack' => $perPack,
                                'quantity' => $qtyAdded,
                                'unit_cost' => $unitCost,
                                'subtotal' => $qtyAdded * $unitCost,
                                'created_at' => $ts,
                                'updated_at' => $ts,
                            ];

                            $before = $runningStock[$product->code];
                            $after = $before + $qtyAdded;
                            $runningStock[$product->code] = $after;

                            $pendingStockInMovements[] = [
                                'store_id' => $store->id,
                                'product_id' => $product->id,
                                'user_id' => $admin->id,
                                'type' => StockMovementType::StockIn->value,
                                'quantity_change' => $qtyAdded,
                                'stock_before' => $before,
                                'stock_after' => $after,
                                'reference_type' => StockIn::class,
                                'reference_id' => $stockIn->id,
                                'notes' => 'Restock berkala dari pemasok',
                                'created_at' => $ts,
                                'updated_at' => $ts,
                            ];
                        }

                        $totalStockInsCreated++;
                    }
                }

                // 2. Tentukan jumlah pelanggan hari ini (5 - 15 transaksi/hari)
                if ($isWeekend || $isPayday) {
                    $txCount = mt_rand(10, 15);
                } else {
                    $txCount = mt_rand(6, 11);
                }

                $invoiceSeq = $this->nextInvoiceSequence($store->id, $dateKey);

                // Buat daftar jam transaksi terurut untuk hari tersebut
                $timestamps = [];
                for ($i = 0; $i < $txCount; $i++) {
                    // 50% pagi (07:45 - 11:45), 20% siang (12:00 - 15:30), 30% sore-malam (16:00 - 20:50)
                    $slot = mt_rand(1, 100);
                    if ($slot <= 50) {
                        $hour = mt_rand(7, 11);
                    } elseif ($slot <= 70) {
                        $hour = mt_rand(12, 15);
                    } else {
                        $hour = mt_rand(16, 20);
                    }
                    $minute = $hour === 7 ? mt_rand(45, 59) : mt_rand(0, 59);
                    $timestamps[] = $day->copy()->setTime($hour, $minute, mt_rand(0, 59));
                }
                usort($timestamps, fn (Carbon $a, Carbon $b): int => $a->timestamp <=> $b->timestamp);

                foreach ($timestamps as $soldAt) {
                    // Pilih 1 - 4 jenis barang unik dalam keranjang pelanggan
                    $basketSizeRoll = mt_rand(1, 100);
                    $basketSize = match (true) {
                        $basketSizeRoll <= 20 => 1,
                        $basketSizeRoll <= 55 => 2,
                        $basketSizeRoll <= 85 => 3,
                        default => 4,
                    };

                    $pickedCodes = [];
                    $attempts = 0;
                    while (count($pickedCodes) < $basketSize && $attempts < 25) {
                        $attempts++;
                        $code = $weightedPool[mt_rand(0, count($weightedPool) - 1)];
                        if (isset($pickedCodes[$code])) {
                            continue;
                        }
                        if ($runningStock[$code] <= 0) {
                            continue;
                        }
                        // Batasi slow-mover agar tetap lambat (maks 2 kali sebulan)
                        if (in_array($code, ['TPG-002', 'TEH-001'], true) && mt_rand(1, 100) > 12) {
                            continue;
                        }
                        $pickedCodes[$code] = true;
                    }

                    if ($pickedCodes === []) {
                        continue;
                    }

                    $invoiceSeq++;
                    $invoiceNumber = sprintf('INV-%s-%04d', $dateKey, $invoiceSeq);
                    $cashier = mt_rand(1, 100) <= 75 ? $karyawan : $admin;

                    $lineItems = [];
                    $totalAmount = 0.0;

                    foreach (array_keys($pickedCodes) as $code) {
                        $product = $products[$code];
                        [, $minQty, $maxQty] = $profiles[$code];
                        $qty = min($runningStock[$code], mt_rand($minQty, $maxQty));
                        if ($qty <= 0) {
                            continue;
                        }

                        $unitPrice = (float) $product->selling_price;
                        $unitCost = (float) $product->purchase_price;
                        $subtotal = $qty * $unitPrice;
                        $totalAmount += $subtotal;

                        $lineItems[] = [
                            'product' => $product,
                            'qty' => $qty,
                            'unit_price' => $unitPrice,
                            'unit_cost' => $unitCost,
                            'subtotal' => $subtotal,
                        ];
                    }

                    if ($lineItems === []) {
                        continue;
                    }

                    $paymentMethod = $this->pickPaymentMethod();
                    $amountPaid = $paymentMethod === PaymentMethod::Tunai
                        ? $this->roundCashTendered($totalAmount)
                        : $totalAmount;
                    $changeAmount = max(0.0, $amountPaid - $totalAmount);

                    $ts = $soldAt->toDateTimeString();
                    $pendingSales[] = [
                        'store_id' => $store->id,
                        'user_id' => $cashier->id,
                        'invoice_number' => $invoiceNumber,
                        'sold_at' => $ts,
                        'total_amount' => $totalAmount,
                        'amount_paid' => $amountPaid,
                        'change_amount' => $changeAmount,
                        'payment_method' => $paymentMethod->value,
                        'notes' => self::DEMO_NOTE,
                        'created_at' => $ts,
                        'updated_at' => $ts,
                    ];

                    foreach ($lineItems as $item) {
                        /** @var Product $product */
                        $product = $item['product'];
                        $qty = $item['qty'];

                        $pendingSaleDetails[] = [
                            'invoice_number' => $invoiceNumber,
                            'store_id' => $store->id,
                            'product_id' => $product->id,
                            'quantity' => $qty,
                            'unit_price' => $item['unit_price'],
                            'unit_cost' => $item['unit_cost'],
                            'subtotal' => $item['subtotal'],
                            'created_at' => $ts,
                            'updated_at' => $ts,
                        ];

                        $before = $runningStock[$product->code];
                        $after = $before - $qty;
                        $runningStock[$product->code] = $after;

                        $pendingSaleMovements[] = [
                            'invoice_number' => $invoiceNumber,
                            'store_id' => $store->id,
                            'product_id' => $product->id,
                            'user_id' => $cashier->id,
                            'type' => StockMovementType::Sale->value,
                            'quantity_change' => -$qty,
                            'stock_before' => $before,
                            'stock_after' => $after,
                            'reference_type' => Sale::class,
                            'notes' => "Penjualan {$invoiceNumber}",
                            'created_at' => $ts,
                            'updated_at' => $ts,
                        ];
                    }

                    $totalSalesCreated++;
                    $totalRevenue += $totalAmount;
                }
            }

            // Bulk insert semua baris agar cepat di database lokal maupun cloud (Supabase)
            foreach (array_chunk($pendingStockInDetails, 250) as $chunk) {
                DB::table('stock_in_details')->insert($chunk);
            }
            foreach (array_chunk($pendingStockInMovements, 250) as $chunk) {
                DB::table('stock_movements')->insert($chunk);
            }
            foreach (array_chunk($pendingSales, 200) as $chunk) {
                DB::table('sales')->insert($chunk);
            }

            $saleIdsByInvoice = DB::table('sales')
                ->where('store_id', $store->id)
                ->where('notes', self::DEMO_NOTE)
                ->pluck('id', 'invoice_number');

            $resolvedDetails = [];
            foreach ($pendingSaleDetails as $row) {
                $inv = $row['invoice_number'];
                unset($row['invoice_number']);
                $row['sale_id'] = $saleIdsByInvoice[$inv];
                $resolvedDetails[] = $row;
            }
            foreach (array_chunk($resolvedDetails, 250) as $chunk) {
                DB::table('sale_details')->insert($chunk);
            }

            $resolvedMovements = [];
            foreach ($pendingSaleMovements as $row) {
                $inv = $row['invoice_number'];
                unset($row['invoice_number']);
                $row['reference_id'] = $saleIdsByInvoice[$inv];
                $resolvedMovements[] = $row;
            }
            foreach (array_chunk($resolvedMovements, 250) as $chunk) {
                DB::table('stock_movements')->insert($chunk);
            }

            // 3. Sinkronkan stok akhir semua barang ke tabel products
            foreach ($products as $code => $product) {
                $product->update(['stock' => $runningStock[$code]]);
            }
        });

        $this->command?->info(sprintf(
            'Selesai: %d transaksi penjualan (30 hari: %s s.d. %s), %d transaksi restock, total omzet Rp %s.',
            $totalSalesCreated,
            $startDate->toDateString(),
            $endDate->toDateString(),
            $totalStockInsCreated,
            number_format($totalRevenue, 0, ',', '.')
        ));
    }

    private function nextInvoiceSequence(int $storeId, string $dateKey): int
    {
        $prefix = "INV-{$dateKey}-";
        $latest = Sale::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        if (! $latest) {
            return 0;
        }

        return (int) substr($latest, strlen($prefix));
    }

    private function nextStockInSequence(int $storeId, string $dateKey): int
    {
        $prefix = "BM-{$dateKey}-";
        $latest = StockIn::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('transaction_number', 'like', "{$prefix}%")
            ->orderByDesc('transaction_number')
            ->value('transaction_number');

        if (! $latest) {
            return 0;
        }

        return (int) substr($latest, strlen($prefix));
    }

    private function pickPaymentMethod(): PaymentMethod
    {
        return mt_rand(1, 100) <= 65 ? PaymentMethod::Tunai : PaymentMethod::Qris;
    }

    private function roundCashTendered(float $total): float
    {
        if ($total <= 10000) {
            return 10000.0;
        }
        if ($total <= 20000) {
            return 20000.0;
        }
        if ($total <= 50000) {
            return 50000.0;
        }
        if ($total <= 100000) {
            return 100000.0;
        }

        return (float) (ceil($total / 50000) * 50000);
    }
}
