<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Http\Requests\StockOpnameRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    public function index(): Response
    {
        $products = Product::query()
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'category_id', 'code', 'name', 'stock', 'min_stock', 'unit'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'category' => $p->category?->name ?? 'Tanpa Kategori',
                'stock' => (int) $p->stock,
                'min_stock' => (int) $p->min_stock,
                'unit' => $p->unit,
            ]);

        $history = StockMovement::query()
            ->where('type', StockMovementType::Adjustment->value)
            ->with(['product:id,name,code,unit', 'user:id,name'])
            ->latest()
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'product' => $m->product?->name ?? 'Barang dihapus',
                'code' => $m->product?->code,
                'unit' => $m->product?->unit,
                'before' => (int) $m->stock_before,
                'after' => (int) $m->stock_after,
                'change' => (int) $m->quantity_change,
                'user' => $m->user?->name,
                'notes' => $m->notes,
                'time' => $m->created_at->format('d/m/Y H:i'),
            ]);

        return Inertia::render('StockOpnames/Index', [
            'products' => $products,
            'history' => $history,
        ]);
    }

    public function store(StockOpnameRequest $request, StockService $stock): RedirectResponse
    {
        $count = $stock->recordOpname($request->validated(), $request->user());

        return redirect()->route('stock-opnames.index')
            ->with('success', "Stock opname berhasil disimpan. {$count} barang telah disesuaikan.");
    }
}
