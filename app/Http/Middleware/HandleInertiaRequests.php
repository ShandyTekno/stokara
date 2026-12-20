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
        $isRememberedStore = false;

        if (! $user && ! $request->routeIs('register*')) {
            $lastStoreId = $request->cookie(Store::LAST_STORE_COOKIE);

            if (is_string($lastStoreId) && ctype_digit($lastStoreId) && (int) $lastStoreId > 0) {
                $remembered = Store::find((int) $lastStoreId);

                if ($remembered) {
                    $store = $remembered;
                    $isRememberedStore = true;
                }
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'onboarding_completed' => (bool) $user->onboarding_completed_at,
                    'role' => $user->role->value,
                    'store' => $user->store ? [
                        'id' => $user->store->id,
                        'name' => $user->store->name,
                    ] : null,
                ] : null,
            ],
            'site' => [
                'app_name' => config('app.name', 'STOKARA'),
                'store_name' => $store?->name ?: ($user ? 'Toko' : 'Platform Manajemen Stok & Kasir'),
                'tagline' => $store?->tagline ?: 'Kelola Stok, Kendalikan Bisnis.',
                'phone' => $store?->phone,
                'address' => $store?->address,
                'logo_url' => $store?->logo_url,
                'is_remembered_store' => $isRememberedStore,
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
        $counts = Product::query()
            ->selectRaw('SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS out_count, SUM(CASE WHEN stock > 0 AND stock <= min_stock THEN 1 ELSE 0 END) AS low_count')
            ->first();

        $lowCount = (int) ($counts->low_count ?? 0);
        $outCount = (int) ($counts->out_count ?? 0);
        $totalCount = $lowCount + $outCount;

        $items = $totalCount === 0
            ? []
            : Product::query()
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
            'count' => $totalCount,
            'low_stock' => $lowCount,
            'out_of_stock' => $outCount,
            'items' => $items,
        ];
    }
}
