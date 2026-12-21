<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\SaleRequest;
use App\Models\Product;
use App\Models\Sale;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'payment' => ['nullable', Rule::enum(PaymentMethod::class)],
        ]);

        $search = $filters['search'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $payment = $filters['payment'] ?? null;
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $base = Sale::query()
            ->when($search, fn ($q, $s) => $q->where('invoice_number', 'like', "%{$s}%"))
            ->when($from, fn ($q, $d) => $q->whereDate('sold_at', '>=', $d))
            ->when($to, fn ($q, $d) => $q->whereDate('sold_at', '<=', $d))
            ->when($payment, fn ($q, $m) => $q->where('payment_method', $m));

        $sales = (clone $base)
            ->with(['user:id,name', 'voidRequester:id,name'])
            ->withCount('details')
            ->withSum('details', 'quantity')
            ->latest('sold_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'invoice_number' => $s->invoice_number,
                'sold_at' => $s->sold_at->format('d/m/Y H:i'),
                'items' => $s->details_count,
                'total_units' => (int) $s->details_sum_quantity,
                'total_amount' => (float) $s->total_amount,
                'discount_amount' => (float) $s->discount_amount,
                'payment' => $s->payment_method->label(),
                'payment_value' => $s->payment_method->value,
                'status' => $s->status ?? Sale::STATUS_COMPLETED,
                'void_reason' => $s->void_reason,
                'user' => $s->user?->name,
            ]);

        $activeBase = (clone $base)->notVoided();

        return Inertia::render('Sales/Index', [
            'sales' => $sales,
            'summary' => [
                'count' => (clone $activeBase)->count(),
                'total_amount' => (float) (clone $activeBase)->sum('total_amount'),
                'cash_total' => (float) (clone $activeBase)->where('payment_method', PaymentMethod::Tunai->value)->sum('total_amount'),
                'qris_total' => (float) (clone $activeBase)->where('payment_method', PaymentMethod::Qris->value)->sum('total_amount'),
                'void_requested_count' => Sale::where('status', Sale::STATUS_VOID_REQUESTED)->count(),
            ],
            'filters' => [
                'search' => $request->input('search', ''),
                'from' => $request->input('from', ''),
                'to' => $request->input('to', ''),
                'payment' => $request->input('payment', ''),
            ],
        ]);
    }

    public function create(): Response
    {
        $products = Product::query()
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'category_id', 'code', 'name', 'unit', 'stock', 'selling_price', 'photo'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'category' => $p->category?->name ?? 'Lainnya',
                'code' => $p->code,
                'name' => $p->name,
                'unit' => $p->unit,
                'stock' => $p->stock,
                'selling_price' => (float) $p->selling_price,
                'photo_url' => $p->photo_url,
            ]);

        $categories = $products
            ->pluck('category', 'category_id')
            ->filter()
            ->map(fn (string $name, $id) => ['id' => $id, 'name' => $name])
            ->values();

        return Inertia::render('Sales/Create', [
            'products' => $products,
            'categories' => $categories,
        ]);
    }

    public function store(SaleRequest $request, StockService $stock): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $idemKey = $validated['idempotency_key'] ?? null;
        $cacheKey = $idemKey ? "sale_idem:{$user->store_id}:{$user->id}:{$idemKey}" : null;

        if ($cacheKey && ! Cache::add($cacheKey, 'processing', now()->addMinutes(5))) {
            $existingId = Cache::get($cacheKey);
            if (is_int($existingId)) {
                return redirect()->route('sales.show', $existingId)
                    ->with('warning', 'Transaksi ini sudah tercatat sebelumnya (anti-duplikat).');
            }

            return redirect()->route('sales.index')
                ->with('warning', 'Transaksi sedang diproses, silakan cek daftar penjualan.');
        }

        try {
            $sale = $stock->recordSale($validated, $user);
        } catch (\Throwable $e) {
            if ($cacheKey) {
                Cache::forget($cacheKey);
            }
            throw $e;
        }

        if ($cacheKey) {
            Cache::put($cacheKey, $sale->id, now()->addMinutes(5));
        }

        $message = "Penjualan {$sale->invoice_number} berhasil dicatat.";
        if ($sale->payment_method === PaymentMethod::Tunai && (float) $sale->change_amount > 0) {
            $message .= ' Kembalian Rp '.number_format((float) $sale->change_amount, 0, ',', '.').'.';
        }

        return redirect()->route('sales.show', $sale)->with('success', $message);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $sale->load(['user:id,name', 'voidRequester:id,name', 'voidApprover:id,name', 'details.product']);
        $store = $request->user()->store;
        $settings = $store ? $store->resolvedSettings() : [];

        return Inertia::render('Sales/Show', [
            'store' => [
                'name' => $store?->name,
                'app_name' => $store?->app_name ?: config('app.name', 'STOKARA'),
                'phone' => $store?->phone,
                'address' => $store?->address,
                'logo_url' => $store?->logo_url,
                'receipt_footer' => $settings['receipt_footer'] ?? 'Terima kasih atas kunjungan Anda.',
            ],
            'sale' => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sold_at' => $sale->sold_at->format('d/m/Y H:i'),
                'cashier' => $sale->user?->name,
                'payment' => $sale->payment_method->label(),
                'payment_value' => $sale->payment_method->value,
                'total_amount' => (float) $sale->total_amount,
                'discount_amount' => (float) $sale->discount_amount,
                'amount_paid' => (float) $sale->amount_paid,
                'change_amount' => (float) $sale->change_amount,
                'notes' => $sale->notes,
                'status' => $sale->status ?? Sale::STATUS_COMPLETED,
                'void_reason' => $sale->void_reason,
                'void_requester' => $sale->voidRequester?->name,
                'void_approver' => $sale->voidApprover?->name,
                'voided_at' => $sale->voided_at?->format('d/m/Y H:i'),
                'details' => $sale->details->map(fn ($d) => [
                    'id' => $d->id,
                    'product_id' => $d->product_id,
                    'product' => $d->product?->name,
                    'code' => $d->product?->code,
                    'unit' => $d->product?->unit,
                    'product_deleted' => (bool) $d->product?->trashed(),
                    'quantity' => (int) $d->quantity,
                    'unit_price' => (float) $d->unit_price,
                    'subtotal' => (float) $d->subtotal,
                ])->values(),
            ],
        ]);
    }

    public function requestVoid(Request $request, Sale $sale, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 3 karakter.',
        ]);

        $stock->requestVoid($sale, $data['reason'], $request->user());

        app(\App\Services\Security\SecurityAuditService::class)->log(
            'sale_void_requested',
            "Pengajuan pembatalan/retur struk {$sale->invoice_number}: {$data['reason']}.",
            'warning',
            $request->user()->store_id,
            $request->user()->id,
            $request,
        );

        return back()->with('success', 'Pengajuan pembatalan dikirim. Menunggu konfirmasi pemilik toko.');
    }

    public function approveVoid(Request $request, Sale $sale, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $stock->approveVoid($sale, $request->user(), $data['reason'] ?? null);

        app(\App\Services\Security\SecurityAuditService::class)->log(
            'sale_void_approved',
            "Pembatalan/retur struk {$sale->invoice_number} disetujui (Rp".number_format((float) $sale->total_amount, 0, ',', '.').').',
            'high',
            $request->user()->store_id,
            $request->user()->id,
            $request,
        );

        return back()->with('success', "Transaksi {$sale->invoice_number} dibatalkan dan stok barang telah dikembalikan.");
    }

    public function rejectVoid(Request $request, Sale $sale, StockService $stock): RedirectResponse
    {
        $stock->rejectVoid($sale);

        app(\App\Services\Security\SecurityAuditService::class)->log(
            'sale_void_rejected',
            "Pengajuan pembatalan struk {$sale->invoice_number} ditolak.",
            'info',
            $request->user()->store_id,
            $request->user()->id,
            $request,
        );

        return back()->with('success', "Pengajuan pembatalan {$sale->invoice_number} ditolak. Transaksi tetap berlaku.");
    }
}
