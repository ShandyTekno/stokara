<script setup>
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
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
const isRememberedStore = computed(() => Boolean(site.value.is_remembered_store));
const appName = computed(() => site.value.app_name || 'STOKARA');
const brandTitle = computed(() => (isRememberedStore.value ? site.value.store_name : appName.value));
const brandSubtitle = computed(() =>
    isRememberedStore.value
        ? `Dikelola dengan ${appName.value}`
        : site.value.store_name || 'Platform Manajemen Stok & Kasir',
);

const storeLogoFailed = ref(false);
const defaultLogoFailed = ref(false);

watch(
    () => site.value.logo_url,
    () => {
        storeLogoFailed.value = false;
    },
);

const activeLogoSrc = computed(() => {
    if (isRememberedStore.value) {
        return site.value.logo_url && !storeLogoFailed.value ? site.value.logo_url : null;
    }

    return !defaultLogoFailed.value ? '/images/stokara-logo.jpg' : null;
});

const handleLogoError = () => {
    if (isRememberedStore.value) {
        storeLogoFailed.value = true;
    } else {
        defaultLogoFailed.value = true;
    }
};

const forgetRememberedStore = () => {
    router.post(route('login.forget-store'));
};
</script>

<template>
    <div class="flex min-h-[100dvh] flex-col bg-[var(--bg)] text-[var(--ink)] antialiased lg:grid lg:grid-cols-12">
        <!-- Mobile Top Brand Banner (shown below lg) -->
        <header
            class="relative overflow-hidden rounded-b-[28px] bg-[var(--accent)] px-5 pb-12 pt-7 text-white shadow-sm lg:hidden"
            style="background-image: linear-gradient(to right, rgba(255,255,255,0.07) 1px, transparent 1px), linear-gradient(to bottom, rgba(255,255,255,0.07) 1px, transparent 1px); background-size: 28px 28px;"
        >
            <div class="mx-auto flex w-full items-center justify-between gap-3" :class="wide ? 'max-w-[468px]' : 'max-w-[420px]'">
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white p-1.5 shadow-sm"
                    >
                        <img
                            v-if="activeLogoSrc"
                            :src="activeLogoSrc"
                            :alt="brandTitle"
                            class="h-full w-full object-contain"
                            @error="handleLogoError"
                        />
                        <svg
                            v-else
                            class="h-6 w-6 text-[var(--accent)]"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z"
                            />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-base font-semibold tracking-tight text-white">
                            {{ brandTitle }}
                        </p>
                        <p class="truncate text-xs text-white/80">
                            {{ brandSubtitle }}
                        </p>
                    </div>
                </div>

                <span
                    v-if="isRememberedStore"
                    class="shrink-0 rounded-full bg-white/15 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-white ring-1 ring-white/25"
                >
                    {{ appName }}
                </span>
            </div>

            <p
                class="mx-auto mt-3.5 w-full text-[13px] leading-snug text-white/85"
                :class="wide ? 'max-w-[468px]' : 'max-w-[420px]'"
            >
                {{ site.tagline || 'Kelola Stok, Kendalikan Bisnis.' }}
            </p>
        </header>

        <!-- Desktop Left Panel: Platform / Remembered Store Identity -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-[var(--accent)] px-10 py-10 text-white lg:col-span-6 lg:flex xl:col-span-7 xl:px-16 xl:py-12"
            style="background-image: linear-gradient(to right, rgba(255,255,255,0.06) 1px, transparent 1px), linear-gradient(to bottom, rgba(255,255,255,0.06) 1px, transparent 1px); background-size: 36px 36px;"
        >
            <!-- Top Brand -->
            <div class="relative z-10 flex items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3.5">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white p-1.5 shadow-sm"
                    >
                        <img
                            v-if="activeLogoSrc"
                            :src="activeLogoSrc"
                            :alt="brandTitle"
                            class="h-full w-full object-contain"
                            @error="handleLogoError"
                        />
                        <svg
                            v-else
                            class="h-7 w-7 text-[var(--accent)]"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z"
                            />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold tracking-tight text-white">
                            {{ brandTitle }}
                        </p>
                        <p class="truncate text-sm text-white/80">
                            {{ brandSubtitle }}
                        </p>
                    </div>
                </div>

                <span
                    v-if="isRememberedStore"
                    class="shrink-0 rounded-full bg-white/15 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.12em] text-white ring-1 ring-white/25"
                >
                    {{ appName }}
                </span>
            </div>

            <!-- Middle Identity & Highlights -->
            <div class="relative z-10 my-auto max-w-lg py-10">
                <p class="text-xs font-medium uppercase tracking-[0.14em] text-white/75">
                    {{ isRememberedStore ? `Portal Toko · ${appName}` : 'Sistem Manajemen Toko' }}
                </p>
                <h1 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] text-white xl:text-[36px]">
                    {{ site.tagline || 'Kelola Stok, Kendalikan Bisnis.' }}
                </h1>
                <p class="mt-4 text-[15px] leading-relaxed text-white/80">
                    Dirancang untuk operasional harian toko sembako dan ritel: pencatatan transaksi cepat, pemantauan stok minimum otomatis, hingga rekomendasi pengadaan barang.
                </p>

                <dl class="mt-8 grid gap-4 border-t border-white/15 pt-7 sm:grid-cols-3">
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Kasir Cepat</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/75">
                            Scan barcode, QRIS otomatis, hitung kembalian, dan cetak struk instan.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Stok Terpantau</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/75">
                            Konversi satuan kemasan dan peringatan stok menipis secara langsung.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[13px] font-semibold text-white">Analisis AI</dt>
                        <dd class="mt-1 text-xs leading-relaxed text-white/75">
                            Prioritas belanja ulang dan deteksi barang perputaran lambat.
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Bottom Footer Info -->
            <div class="relative z-10 flex flex-wrap items-center justify-between gap-2 border-t border-white/15 pt-5 text-xs text-white/75">
                <span>
                    <template v-if="isRememberedStore">
                        Dikelola dengan <strong class="font-semibold text-white">{{ appName }}</strong>
                    </template>
                    <template v-else>
                        {{ appName }} · Platform Manajemen Stok & Kasir
                    </template>
                </span>
                <span v-if="site.address || site.phone" class="truncate">
                    {{ [site.address, site.phone].filter(Boolean).join(' · ') }}
                </span>
            </div>
        </aside>

        <!-- Right Panel: Auth Form -->
        <div class="relative z-10 -mt-7 flex flex-1 flex-col justify-start px-4 pb-8 sm:px-6 lg:col-span-6 lg:mt-0 lg:justify-center lg:px-10 lg:py-8 xl:col-span-5 xl:px-14">
            <div class="mx-auto w-full" :class="wide ? 'max-w-[468px]' : 'max-w-[420px]'">
                <main class="surface-card p-5 shadow-md sm:p-8 lg:shadow-xs">
                    <slot />
                </main>

                <div
                    v-if="isRememberedStore"
                    class="mt-4 flex flex-wrap items-center justify-between gap-2 px-1 text-xs text-[var(--ink-2)]"
                >
                    <span>Dikelola dengan <strong class="font-semibold text-[var(--ink)]">{{ appName }}</strong></span>
                    <button
                        type="button"
                        class="min-h-[32px] font-medium text-[var(--accent)] hover:underline"
                        @click="forgetRememberedStore"
                    >
                        Bukan toko ini? Reset tampilan
                    </button>
                </div>

                <p
                    v-else
                    class="mt-5 text-center text-xs text-[var(--ink-2)] lg:hidden"
                >
                    {{ appName }} · Solusi Manajemen Stok & Kasir UMKM
                </p>
            </div>
        </div>
    </div>
</template>
