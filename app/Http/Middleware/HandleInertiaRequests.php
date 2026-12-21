<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Models\Store;
use App\Services\Security\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
        $user = $request->user();
        $storeData = null;
        $isRememberedStore = false;

        if ($user && $user->store_id) {
            $storeData = $this->cachedStoreData((int) $user->store_id);
        } elseif (! $user && ! $request->routeIs('register*')) {
            $lastStoreId = $request->cookie(Store::LAST_STORE_COOKIE);

            if (is_string($lastStoreId) && ctype_digit($lastStoreId) && (int) $lastStoreId > 0) {
                $storeData = $this->cachedStoreData((int) $lastStoreId);

                if ($storeData !== null) {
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
                    'store' => $storeData ? [
                        'id' => $storeData['id'],
                        'name' => $storeData['name'],
                    ] : null,
                ] : null,
            ],
            'site' => [
                'app_name' => config('app.name', 'STOKARA'),
                'store_name' => ($storeData['name'] ?? null) ?: ($user ? 'Toko' : 'Platform Manajemen Stok & Kasir'),
                'tagline' => ($storeData['tagline'] ?? null) ?: 'Kelola Stok, Kendalikan Bisnis.',
                'phone' => $storeData['phone'] ?? null,
                'address' => $storeData['address'] ?? null,
                'logo_url' => $storeData['logo_url'] ?? null,
                'is_remembered_store' => $isRememberedStore,
                'turnstile_site_key' => app(TurnstileService::class)->isEnabled()
                    ? config('services.turnstile.site_key')
                    : null,
                'settings' => $storeData['settings'] ?? Store::DEFAULT_SETTINGS,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'stockAlerts' => fn () => ($user && $user->store_id)
                ? $this->stockAlerts((int) $user->store_id)
                : null,
        ];
    }

    /**
     * @return array{id: int, name: string, tagline: ?string, phone: ?string, address: ?string, logo_url: ?string, settings: array<string, mixed>}|null
     */
    private function cachedStoreData(int $storeId): ?array
    {
        return Cache::remember(Store::profileCacheKey($storeId), 120, static function () use ($storeId): ?array {
            $store = Store::find($storeId);

            if (! $store) {
                return null;
            }

            return [
                'id' => $store->id,
                'name' => $store->name,
                'tagline' => $store->tagline,
                'phone' => $store->phone,
                'address' => $store->address,
                'logo_url' => $store->logo_url,
                'settings' => $store->resolvedSettings(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function stockAlerts(int $storeId): array
    {
        return Cache::remember(Store::stockAlertsCacheKey($storeId), 60, static function (): array {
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
        });
    }
}
