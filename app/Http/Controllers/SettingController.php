<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingUpdateRequest;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function edit(Request $request): Response
    {
        $store = $request->user()->store;

        return Inertia::render('Settings/Edit', [
            'store' => [
                'app_name' => config('app.name', 'STOKARA'),
                'name' => $store->name,
                'tagline' => $store->tagline ?: 'Kelola Stok, Kendalikan Bisnis.',
                'phone' => $store->phone ?? '',
                'address' => $store->address ?? '',
                'logo_url' => $store->logo_url,
                'settings' => $store->resolvedSettings(),
            ],
            'options' => [
                'theme_colors' => Store::THEME_COLORS,
                'sidebar_styles' => Store::SIDEBAR_STYLES,
                'font_families' => Store::FONT_FAMILIES,
                'font_sizes' => Store::FONT_SIZES,
                'border_radii' => Store::BORDER_RADII,
                'printer_connections' => Store::PRINTER_CONNECTIONS,
                'printer_paper_widths' => Store::PRINTER_PAPER_WIDTHS,
                'scanner_modes' => Store::SCANNER_MODES,
            ],
        ]);
    }

    public function update(SettingUpdateRequest $request): RedirectResponse
    {
        $store = $request->user()->store;
        $data = $request->validated();

        $logoPath = $store->logo;

        if ($request->boolean('remove_logo') && $logoPath) {
            Storage::disk('public')->delete($logoPath);
            $logoPath = null;
        }

        if ($request->hasFile('logo')) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = $request->file('logo')->store('logos', 'public');
        }

        $currentSettings = $store->resolvedSettings();

        $store->update([
            'name' => $data['name'],
            'tagline' => $data['tagline'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'logo' => $logoPath,
            'settings' => [
                'theme_color' => $data['theme_color'],
                'sidebar_style' => $data['sidebar_style'],
                'font_family' => $data['font_family'],
                'font_size' => $data['font_size'],
                'border_radius' => $data['border_radius'],
                'compact_mode' => $request->boolean('compact_mode'),
                'receipt_footer' => $data['receipt_footer'] ?? '',
                'qris_static' => trim((string) ($data['qris_static'] ?? '')),
                'enable_transfer_payment' => $request->has('enable_transfer_payment')
                    ? $request->boolean('enable_transfer_payment')
                    : (bool) ($currentSettings['enable_transfer_payment'] ?? false),
                'bank_name' => trim((string) ($data['bank_name'] ?? ($currentSettings['bank_name'] ?? ''))),
                'bank_account_number' => trim((string) ($data['bank_account_number'] ?? ($currentSettings['bank_account_number'] ?? ''))),
                'bank_account_name' => trim((string) ($data['bank_account_name'] ?? ($currentSettings['bank_account_name'] ?? ''))),
                'enable_edc_payment' => $request->has('enable_edc_payment')
                    ? $request->boolean('enable_edc_payment')
                    : (bool) ($currentSettings['enable_edc_payment'] ?? false),
                'printer_connection' => $data['printer_connection'] ?? $currentSettings['printer_connection'],
                'printer_paper_width' => $data['printer_paper_width'] ?? $currentSettings['printer_paper_width'],
                'printer_auto_print' => $request->has('printer_auto_print')
                    ? $request->boolean('printer_auto_print')
                    : (bool) $currentSettings['printer_auto_print'],
                'scanner_mode' => $data['scanner_mode'] ?? $currentSettings['scanner_mode'],
                'scanner_beep' => $request->has('scanner_beep')
                    ? $request->boolean('scanner_beep')
                    : (bool) $currentSettings['scanner_beep'],
                'allow_cashier_discount' => $request->has('allow_cashier_discount')
                    ? $request->boolean('allow_cashier_discount')
                    : (bool) ($currentSettings['allow_cashier_discount'] ?? false),
            ],
        ]);

        Cookie::queue(Store::LAST_STORE_COOKIE, (string) $store->id, Store::LAST_STORE_COOKIE_MINUTES);

        $newSettings = $store->resolvedSettings();
        $changed = [];
        if (($currentSettings['qris_static'] ?? '') !== ($newSettings['qris_static'] ?? '')) {
            $changed[] = 'QRIS Merchant';
        }
        if (($currentSettings['bank_account_number'] ?? '') !== ($newSettings['bank_account_number'] ?? '')) {
            $changed[] = 'Rekening Transfer Bank';
        }
        if ((bool) ($currentSettings['allow_cashier_discount'] ?? false) !== (bool) ($newSettings['allow_cashier_discount'] ?? false)) {
            $changed[] = 'Hak Diskon Kasir';
        }
        if ($changed !== []) {
            app(\App\Services\Security\SecurityAuditService::class)->log(
                'security_setting_changed',
                'Pengaturan sensitif diubah: '.implode(', ', $changed).'.',
                'warning',
                $store->id,
                $request->user()->id,
                $request,
            );
        }

        return redirect()->route('settings.edit')
            ->with('success', 'Pengaturan toko berhasil disimpan.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $store = $request->user()->store;

        $store->update([
            'settings' => Store::DEFAULT_SETTINGS,
        ]);

        return redirect()->route('settings.edit')
            ->with('success', 'Tampilan & tema berhasil dikembalikan ke pengaturan awal.');
    }
}
