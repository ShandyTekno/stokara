<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Store extends Model
{
    use HasFactory;

    public const string LAST_STORE_COOKIE = 'stokara_last_store_id';

    public const int LAST_STORE_COOKIE_MINUTES = 60 * 24 * 180;

    protected static function booted(): void
    {
        static::saved(function (Store $store): void {
            Cache::forget(self::profileCacheKey($store->id));
        });

        static::deleted(function (Store $store): void {
            Cache::forget(self::profileCacheKey($store->id));
        });
    }

    public static function profileCacheKey(int $storeId): string
    {
        return "store_profile:{$storeId}";
    }

    public static function stockAlertsCacheKey(int $storeId): string
    {
        return "store_stock_alerts:{$storeId}";
    }

    public const array THEME_COLORS = [
        'blue' => 'Biru Samudra',
        'emerald' => 'Hijau Zamrud',
        'indigo' => 'Indigo Modern',
        'rose' => 'Merah Mawar',
        'amber' => 'Kuning Amber',
        'violet' => 'Ungu Violet',
        'slate' => 'Abu Elegan',
    ];

    public const array SIDEBAR_STYLES = [
        'dark' => 'Gelap Elegan',
        'colored' => 'Warna Tema',
        'light' => 'Terang Minimalis',
    ];

    public const array FONT_FAMILIES = [
        'figtree' => 'Figtree',
        'inter' => 'Inter',
        'plus-jakarta-sans' => 'Plus Jakarta Sans',
        'poppins' => 'Poppins',
        'nunito' => 'Nunito',
        'roboto' => 'Roboto',
    ];

    public const array FONT_SIZES = [
        'sm' => 'Kecil (Kompak)',
        'md' => 'Normal (Standar)',
        'lg' => 'Besar (Nyaman)',
    ];

    public const array BORDER_RADII = [
        'sharp' => 'Tajam',
        'rounded' => 'Membulat (Standar)',
        'pill' => 'Ekstra Bulat',
    ];

    public const array PRINTER_CONNECTIONS = [
        'browser' => 'Cetak Browser / Driver USB & Bluetooth OS',
        'bluetooth' => 'Bluetooth Thermal Langsung (ESC/POS)',
        'usb' => 'Kabel USB Thermal Langsung (WebUSB ESC/POS)',
    ];

    public const array PRINTER_PAPER_WIDTHS = [
        '58mm' => '58 mm (Kertas Thermal Standar / 32 karakter)',
        '80mm' => '80 mm (Kertas Thermal Lebar / 48 karakter)',
    ];

    public const array SCANNER_MODES = [
        'hid' => 'USB / Bluetooth Scanner (Keyboard HID Global)',
        'manual' => 'Hanya Kolom Pencarian (Tanpa Listener Global)',
    ];

    public const array DEFAULT_SETTINGS = [
        'theme_color' => 'blue',
        'sidebar_style' => 'dark',
        'font_family' => 'figtree',
        'font_size' => 'md',
        'border_radius' => 'rounded',
        'compact_mode' => false,
        'receipt_footer' => 'Terima kasih telah berbelanja!',
        'qris_static' => '',
        'enable_transfer_payment' => false,
        'bank_name' => '',
        'bank_account_number' => '',
        'bank_account_name' => '',
        'enable_edc_payment' => false,
        'printer_connection' => 'browser',
        'printer_paper_width' => '58mm',
        'printer_auto_print' => false,
        'scanner_mode' => 'hid',
        'scanner_beep' => true,
        'allow_cashier_discount' => false,
    ];

    protected $fillable = [
        'name',
        'app_name',
        'tagline',
        'phone',
        'address',
        'logo',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->logo) {
                return null;
            }

            if (str_starts_with($this->logo, 'data:')
                || str_starts_with($this->logo, 'http://')
                || str_starts_with($this->logo, 'https://')) {
                return $this->logo;
            }

            return asset('storage/'.$this->logo);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedSettings(): array
    {
        return array_merge(self::DEFAULT_SETTINGS, $this->settings ?? []);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
