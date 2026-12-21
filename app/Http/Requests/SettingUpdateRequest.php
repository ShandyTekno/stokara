<?php

namespace App\Http\Requests;

use App\Models\Store;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'theme_color' => ['required', 'string', Rule::in(array_keys(Store::THEME_COLORS))],
            'sidebar_style' => ['required', 'string', Rule::in(array_keys(Store::SIDEBAR_STYLES))],
            'font_family' => ['required', 'string', Rule::in(array_keys(Store::FONT_FAMILIES))],
            'font_size' => ['required', 'string', Rule::in(array_keys(Store::FONT_SIZES))],
            'border_radius' => ['required', 'string', Rule::in(array_keys(Store::BORDER_RADII))],
            'compact_mode' => ['nullable', 'boolean'],
            'receipt_footer' => ['nullable', 'string', 'max:200'],
            'qris_static' => ['nullable', 'string', 'max:512'],
            'enable_transfer_payment' => ['nullable', 'boolean'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'enable_edc_payment' => ['nullable', 'boolean'],
            'printer_connection' => ['nullable', 'string', Rule::in(array_keys(Store::PRINTER_CONNECTIONS))],
            'printer_paper_width' => ['nullable', 'string', Rule::in(array_keys(Store::PRINTER_PAPER_WIDTHS))],
            'printer_auto_print' => ['nullable', 'boolean'],
            'scanner_mode' => ['nullable', 'string', Rule::in(array_keys(Store::SCANNER_MODES))],
            'scanner_beep' => ['nullable', 'boolean'],
            'allow_cashier_discount' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama toko',
            'tagline' => 'tagline',
            'phone' => 'nomor telepon',
            'address' => 'alamat toko',
            'logo' => 'logo toko',
            'theme_color' => 'warna tema',
            'sidebar_style' => 'gaya sidebar',
            'font_family' => 'jenis font',
            'font_size' => 'ukuran font',
            'border_radius' => 'bentuk sudut',
            'receipt_footer' => 'catatan struk',
            'qris_static' => 'kode QRIS statis',
            'printer_connection' => 'koneksi printer struk',
            'printer_paper_width' => 'ukuran kertas thermal',
            'scanner_mode' => 'mode barcode scanner',
        ];
    }
}
