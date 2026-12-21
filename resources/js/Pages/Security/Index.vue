<script setup>
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    logs: Object,
    stats: Object,
    checks: Array,
    filters: Object,
});

const severity = ref(props.filters?.severity ?? '');

watch(severity, () => {
    router.get(
        route('security.index'),
        { severity: severity.value || undefined },
        { preserveState: true, replace: true },
    );
});

const badgeClass = (sev) => {
    if (sev === 'critical' || sev === 'high') {
        return 'bg-red-50 text-red-700 ring-1 ring-red-600/20';
    }
    if (sev === 'warning') {
        return 'bg-amber-50 text-amber-700 ring-1 ring-amber-600/20';
    }
    return 'bg-slate-100 text-slate-700 ring-1 ring-slate-600/15';
};
</script>

<template>
    <Head title="Pusat Keamanan" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Pusat Keamanan</h1>
        </template>

        <div class="mx-auto max-w-6xl space-y-6">
            <!-- Summary KPIs -->
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="surface-card p-4">
                    <p class="text-xs font-medium text-[var(--ink-3)]">Gagal Login (7 Hari)</p>
                    <p class="num mt-1 text-2xl font-bold text-[var(--ink)]">{{ stats.failed_logins_7d }}</p>
                </div>
                <div class="surface-card p-4">
                    <p class="text-xs font-medium text-[var(--ink-3)]">Kejadian Risiko Tinggi (7 Hari)</p>
                    <p class="num mt-1 text-2xl font-bold text-red-600">{{ stats.high_severity_7d }}</p>
                </div>
                <div class="surface-card p-4">
                    <p class="text-xs font-medium text-[var(--ink-3)]">Akun Aktif Toko</p>
                    <p class="num mt-1 text-2xl font-bold text-[var(--ink)]">{{ stats.active_users }}</p>
                </div>
                <div class="surface-card p-4">
                    <p class="text-xs font-medium text-[var(--ink-3)]">Cloudflare Turnstile</p>
                    <p
                        class="mt-1 text-sm font-semibold"
                        :class="stats.turnstile_enabled ? 'text-emerald-700' : 'text-amber-700'"
                    >
                        {{ stats.turnstile_enabled ? 'Aktif (Anti-Bot)' : 'Belum Dikonfigurasi' }}
                    </p>
                </div>
            </div>

            <!-- Security Posture Checklist -->
            <section class="surface-card p-5">
                <h2 class="text-base font-semibold text-[var(--ink)]">Status Lapisan Keamanan Platform</h2>
                <p class="mt-0.5 text-xs text-[var(--ink-3)]">
                    Seluruh proteksi berjalan dengan biaya tambahan Rp0 (open-source & tier gratis).
                </p>

                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <div
                        v-for="item in checks"
                        :key="item.name"
                        class="flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface-2)] p-3.5"
                    >
                        <span
                            class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                            :class="item.ok ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
                        >
                            {{ item.ok ? '✓' : '!' }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-[var(--ink)]">{{ item.name }}</p>
                            <p class="mt-0.5 text-xs text-[var(--ink-2)]">{{ item.detail }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Audit Log Table -->
            <section class="surface-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-[var(--ink)]">Log Audit Keamanan Toko</h2>
                        <p class="text-xs text-[var(--ink-3)]">
                            Mencatat percobaan login gagal, pergantian perangkat, perubahan harga, pembatalan struk, dan pengaturan sensitif.
                        </p>
                    </div>
                    <select v-model="severity" class="field-input w-44 text-sm">
                        <option value="">Semua Tingkat</option>
                        <option value="info">Info</option>
                        <option value="warning">Peringatan</option>
                        <option value="high">Tinggi</option>
                        <option value="critical">Kritis</option>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-[var(--border)] bg-[var(--surface-2)] text-left text-xs uppercase text-[var(--ink-3)]">
                            <tr>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3">Tingkat</th>
                                <th class="px-4 py-3">Kejadian</th>
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">IP</th>
                                <th class="px-4 py-3">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border)]">
                            <tr v-if="!logs.data.length">
                                <td colspan="6" class="px-4 py-10 text-center text-sm text-[var(--ink-3)]">
                                    Belum ada catatan log keamanan.
                                </td>
                            </tr>
                            <tr v-for="log in logs.data" :key="log.id" class="hover:bg-[var(--surface-2)]/60">
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-[var(--ink-3)]">{{ log.time }}</td>
                                <td class="px-4 py-3">
                                    <span :class="['inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase', badgeClass(log.severity)]">
                                        {{ log.severity }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-[var(--ink)]">{{ log.event }}</td>
                                <td class="px-4 py-3 text-[var(--ink)]">{{ log.user }}</td>
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-[var(--ink-3)]">{{ log.ip }}</td>
                                <td class="px-4 py-3 text-[var(--ink-2)]">{{ log.description }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="logs.links?.length > 3" class="border-t border-[var(--border)] px-4 py-3">
                    <Pagination :links="logs.links" />
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
