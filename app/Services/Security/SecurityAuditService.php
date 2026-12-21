<?php

namespace App\Services\Security;

use App\Models\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityAuditService
{
    /**
     * Catat kejadian keamanan atau audit penting tanpa mengganggu alur transaksi utama.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $event,
        string $description,
        string $severity = 'info',
        ?int $storeId = null,
        ?int $userId = null,
        ?Request $request = null,
        array $metadata = [],
    ): void {
        try {
            $req = $request ?? (app()->runningInConsole() ? null : request());

            $entry = new SecurityLog([
                'user_id' => $userId,
                'event' => Str::limit($event, 60, ''),
                'severity' => in_array($severity, ['info', 'warning', 'high', 'critical'], true) ? $severity : 'info',
                'ip_address' => $req?->ip(),
                'user_agent' => $req?->userAgent() ? Str::limit((string) $req->userAgent(), 255, '') : null,
                'description' => Str::limit($description, 500, ''),
                'metadata' => $metadata ?: null,
            ]);
            $entry->store_id = $storeId;
            $entry->save();
        } catch (\Throwable) {
            // Audit logging tidak boleh menjatuhkan transaksi bisnis utama.
        }
    }
}
