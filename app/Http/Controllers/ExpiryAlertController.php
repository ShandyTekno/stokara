<?php

namespace App\Http\Controllers;

use App\Enums\StockOutReason;
use App\Models\StockInDetail;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpiryAlertController extends Controller
{
    public function resolve(Request $request, StockInDetail $detail, StockService $stock): RedirectResponse
    {
        if ($detail->expiry_resolved_at !== null) {
            return back()->with('success', 'Peringatan kadaluwarsa batch ini sudah dikonfirmasi sebelumnya.');
        }

        $product = $detail->product;
        $maxStock = max(0, (int) ($product?->stock ?? 0));

        $data = $request->validate([
            'action' => ['required', Rule::in(['sold_out', 'dispose'])],
            'disposed_qty' => [
                Rule::requiredIf($request->input('action') === 'dispose'),
                'nullable',
                'integer',
                'min:1',
                'max:'.max(1, $maxStock),
            ],
        ], [
            'disposed_qty.required' => 'Masukkan jumlah barang yang dibuang/kadaluwarsa.',
            'disposed_qty.min' => 'Jumlah minimal 1.',
            'disposed_qty.max' => "Jumlah tidak boleh melebihi stok toko saat ini ({$maxStock}).",
        ]);

        if ($data['action'] === 'dispose') {
            if (! $product || $product->trashed() || $maxStock < 1) {
                return back()->withErrors([
                    'disposed_qty' => 'Stok barang di sistem saat ini 0. Pilih "Sudah Terjual / Habis di Rak".',
                ]);
            }

            $qty = (int) $data['disposed_qty'];
            $supplierName = $detail->stockIn?->supplier?->name ?? 'Tanpa pemasok';
            $invoice = $detail->stockIn?->transaction_number ?? '-';

            $stock->recordStockOut([
                'transaction_date' => today()->toDateString(),
                'reason' => StockOutReason::Kadaluarsa->value,
                'notes' => "Konfirmasi kadaluwarsa batch {$invoice} ({$supplierName})",
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => $qty,
                    ],
                ],
            ], $request->user());

            $detail->update([
                'expiry_resolved_at' => now(),
                'expiry_resolution' => 'disposed',
                'expiry_disposed_qty' => $qty,
            ]);

            return back()->with('success', "Sebanyak {$qty} {$product->unit} {$product->name} dicatat sebagai barang keluar (kadaluwarsa).");
        }

        $detail->update([
            'expiry_resolved_at' => now(),
            'expiry_resolution' => 'sold_out',
            'expiry_disposed_qty' => 0,
        ]);

        return back()->with('success', 'Batch ditandai sudah terjual / tidak ada di rak fisik.');
    }
}
