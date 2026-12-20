<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user()?->loadMissing('store');
        $store = $user?->store;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'role' => $user->role->value,
                    'store' => $user->store ? [
                        'id' => $user->store->id,
                        'name' => $user->store->name,
                    ] : null,
                ] : null,
            ],
            'site' => [
                'app_name' => $store?->app_name ?: config('app.name', 'STOKARA'),
                'store_name' => $store?->name ?: ($user ? 'Toko' : 'Platform Manajemen Stok & Kasir'),
                'tagline' => $store?->tagline ?: 'Kelola Stok, Kendalikan Bisnis.',
                'phone' => $store?->phone,
                'address' => $store?->address,
                'logo_url' => $store?->logo_url,
                'settings' => $store ? $store->resolvedSettings() : Store::DEFAULT_SETTINGS,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'stockAlerts' => fn () => $user ? $this->stockAlerts() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stockAlerts(): array
    {
        $lowCount = Product::lowStock()->count();
        $outCount = Product::outOfStock()->count();

        $items = Product::query()
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'code', 'name', 'stock', 'min_stock', 'unit'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'stock' => $p->stock,
                'min_stock' => $p->min_stock,
                'unit' => $p->unit,
                'status' => $p->stock_status->value,
            ])
            ->all();

        return [
            'count' => $lowCount + $outCount,
            'low_stock' => $lowCount,
            'out_of_stock' => $outCount,
            'items' => $items,
        ];
    }
}
