<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useTheme } from '@/composables/useTheme';

defineProps({
    wide: {
        type: Boolean,
        default: false,
    },
});

useTheme();

const page = usePage();
const site = computed(() => page.props.site ?? {});
const logoFailed = ref(false);
</script>

<template>
    <div class="grid min-h-[100dvh] bg-[var(--bg)] text-[var(--ink)] antialiased lg:grid-cols-12">
        <!-- Left Panel: Website Identity -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-[var(--accent)] px-10 py-10 text-white lg:col-span-6 lg:flex xl:col-span-7 xl:px-16 xl:py-12"
            style="background-image: linear-gradient(to right, rgba(255,255,255,0.06) 1px, transparent 1px), linear-gradient(to bottom, rgba(255,255,255,0.06) 1px, transparent 1px); background-size: 36px 36px;"
        >
            <!-- Top Brand -->
            <div class="relative z-10 flex items-center gap-3.5">
                <div
                    v-if="site.logo_url && !logoFailed"
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-[var(--radius-card)] bg-white p-1.5 shadow-sm"
                >
                    <img
                        :src="site.logo_url"
                        :alt="site.app_name || 'STOKARA'"
                        class="h-full w-full object-contain"
                        @error="logoFailed = true"
                    />
                </div>
                <div
                    v-else
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-[var(--radius-card)] bg-white/15 text-lg font-semibold tracking-tight text-white ring-1 ring-white/25"
                >
                    {{ (site.app_name || 'STOKARA').slice(0, 2).toUpperCase() }}
                </div>
                <div class="min-w-0">
                    <p class="truncate text-lg font-semibold tracking-tight text-white">
                        {{ site.app_name || 'STOKARA' }}
                    </p>
                    <p v-if="site.store_name" class="truncate text-sm text-white/75">
                        {{ site.store_name }}
                    </p>
                </div>
            </div>

            <!-- Middle Identity & Highlights -->
            <div class="relative z-10 my-auto max-w-lg py-10">
                <p class="text-xs font-medium uppercase tracking-[0.14em] text-white/70">
                    Sistem Manajemen Toko
                </p>
                <h1 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] text-white xl:text-[36px]">
                    {{ site.tagline || 'Kelola stok, kasir, dan laporan toko dalam satu layar.' }}
                </h1>
                <p class="mt-4 text-[15px] leading-relaxed text-white/80">
                    Dirancang untuk operasional harian toko sembako dan ritel: pencatatan transaksi cepat, pemantauan stok minimum otomatis, hingga rekomendasi pengadaan barang.
                </p>

                <dl class="mt-8 grid gap-4 border-t border-white/15 pt-7 sm:grid-cols-3">
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Kasir Cepat</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/70">
                            Scan barcode, hitung kembalian otomatis, dan cetak struk instan.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Stok Terpantau</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/70">
                            Konversi satuan kemasan dan peringatan stok menipis secara langsung.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Analisis AI</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/70">
                            Prioritas belanja ulang dan deteksi barang perputaran lambat.
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Bottom Footer Info -->
            <div class="relative z-10 flex flex-wrap items-center justify-between gap-2 border-t border-white/15 pt-5 text-xs text-white/70">
                <span>{{ site.store_name || site.app_name || 'STOKARA' }}</span>
                <span v-if="site.address || site.phone">
                    {{ [site.address, site.phone].filter(Boolean).join(' · ') }}
                </span>
            </div>
        </aside>

        <!-- Right Panel: Auth Form -->
        <div class="flex flex-col justify-center px-5 py-8 sm:px-8 lg:col-span-6 lg:px-10 xl:col-span-5 xl:px-14">
            <div class="mx-auto w-full" :class="wide ? 'max-w-[468px]' : 'max-w-[400px]'">
                <!-- Mobile Brand Header (shown only below lg) -->
                <div class="mb-7 flex items-center gap-3 lg:hidden">
                    <img
                        v-if="site.logo_url && !logoFailed"
                        :src="site.logo_url"
                        :alt="site.app_name || 'STOKARA'"
                        class="h-10 w-10 rounded-[var(--radius-control)] border border-[var(--border)] bg-[var(--surface)] object-contain p-1"
                        @error="logoFailed = true"
                    />
                    <div
                        v-else
                        class="flex h-10 w-10 items-center justify-center rounded-[var(--radius-control)] bg-[var(--accent)] text-sm font-semibold text-white"
                    >
                        {{ (site.app_name || 'STOKARA').slice(0, 2).toUpperCase() }}
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-base font-semibold tracking-tight text-[var(--ink)]">
                            {{ site.app_name || 'STOKARA' }}
                        </p>
                        <p v-if="site.store_name" class="truncate text-xs text-[var(--ink-2)]">
                            {{ site.store_name }}
                        </p>
                    </div>
                </div>

                <main class="surface-card p-6 sm:p-8">
                    <slot />
                </main>
            </div>
        </div>
    </div>
</template>
