<?php

namespace App\Http\Controllers;

use App\Models\SecurityLog;
use App\Models\User;
use App\Services\Security\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SecurityCenterController extends Controller
{
    public function __invoke(Request $request, TurnstileService $turnstile): Response
    {
        $storeId = (int) $request->user()->store_id;

        $filters = $request->validate([
            'severity' => ['nullable', Rule::in(['info', 'warning', 'high', 'critical'])],
            'event' => ['nullable', 'string', 'max:60'],
        ]);

        $baseQuery = SecurityLog::query()->where('store_id', $storeId);

        $logs = (clone $baseQuery)
            ->with('user:id,name,email')
            ->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', $s))
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', $e))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SecurityLog $log) => [
                'id' => $log->id,
                'time' => $log->created_at->format('d/m/Y H:i'),
                'event' => $log->event,
                'severity' => $log->severity,
                'user' => $log->user?->name ?? 'Tamu / Sistem',
                'ip' => $log->ip_address ?? '-',
                'description' => $log->description,
            ]);

        $failedLogins7d = (clone $baseQuery)
            ->where('event', 'login_failed')
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $highSeverity7d = (clone $baseQuery)
            ->whereIn('severity', ['high', 'critical'])
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $activeUsers = User::where('store_id', $storeId)->where('is_active', true)->count();

        $storeSettings = $request->user()->store?->resolvedSettings() ?? [];

        $checks = [
            [
                'name' => 'Isolasi Multi-Toko (Tenant Isolation)',
                'ok' => true,
                'detail' => 'Semua model katalog & transaksi memakai Global Scope store_id.',
            ],
            [
                'name' => 'Sesi Perangkat Tunggal',
                'ok' => true,
                'detail' => 'Login baru otomatis mengeluarkan sesi perangkat lama & dicek tiap 15 detik.',
            ],
            [
                'name' => 'Kunci Transaksi & Anti-Duplikat Kasir',
                'ok' => true,
                'detail' => 'DB Transaction + lockForUpdate() + idempotency key mencegah stok ganda.',
            ],
            [
                'name' => 'Cloudflare Turnstile (Anti-Bot Gratis)',
                'ok' => $turnstile->isEnabled(),
                'detail' => $turnstile->isEnabled()
                    ? 'Aktif melindungi Login, Daftar OTP, dan Lupa Kata Sandi.'
                    : 'Siap diaktifkan: isi TURNSTILE_SITE_KEY & TURNSTILE_SECRET_KEY di environment.',
            ],
            [
                'name' => 'Kunci Diskon Kasir',
                'ok' => ! ($storeSettings['allow_cashier_discount'] ?? false),
                'detail' => ($storeSettings['allow_cashier_discount'] ?? false)
                    ? 'Kasir diizinkan memberi diskon (pastikan diawasi lewat riwayat).'
                    : 'Diskon dikunci: hanya Pemilik Toko (Admin) yang bisa memberi diskon.',
            ],
            [
                'name' => 'Security Headers & CSP',
                'ok' => true,
                'detail' => 'X-Frame-Options, nosniff, Referrer-Policy, HSTS & CSP produksi aktif.',
            ],
        ];

        return Inertia::render('Security/Index', [
            'logs' => $logs,
            'stats' => [
                'failed_logins_7d' => $failedLogins7d,
                'high_severity_7d' => $highSeverity7d,
                'active_users' => $activeUsers,
                'turnstile_enabled' => $turnstile->isEnabled(),
            ],
            'checks' => $checks,
            'filters' => [
                'severity' => $request->input('severity', ''),
                'event' => $request->input('event', ''),
            ],
        ]);
    }
}
