<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavIcon from '@/Components/NavIcon.vue';
import OnboardingGuide from '@/Components/OnboardingGuide.vue';
import { useTheme } from '@/composables/useTheme';

useTheme();

const page = usePage();
const user = computed(() => page.props.auth.user);
const site = computed(() => page.props.site ?? {});
const flash = computed(() => page.props.flash ?? {});
const stockAlerts = computed(() => page.props.stockAlerts ?? { count: 0, low_stock: 0, out_of_stock: 0, items: [] });
const isAdmin = computed(() => user.value?.role === 'admin');
const sidebarOpen = ref(false);
const logoFailed = ref(false);
const guideOpen = ref(false);
const guideFirstTime = ref(false);

const openManualGuide = () => {
    guideFirstTime.value = false;
    guideOpen.value = true;
};

const closeGuide = () => {
    guideOpen.value = false;
};

const completeOnboarding = () => {
    guideOpen.value = false;
    guideFirstTime.value = false;

    router.post(
        route('onboarding.complete'),
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
};

const adminGroups = [
    {
        label: null,
        items: [
            { label: 'Dashboard', route: 'dashboard', pattern: 'dashboard', icon: 'home' },
            { label: 'Kasir', route: 'sales.create', pattern: 'sales.*', icon: 'cart', primary: true },
        ],
    },
    {
        label: 'OPERASIONAL STOK',
        items: [
            { label: 'Monitoring Stok', route: 'monitoring.index', pattern: 'monitoring.*', icon: 'chart' },
            { label: 'Barang Masuk', route: 'stock-ins.index', pattern: 'stock-ins.*', icon: 'download' },
            { label: 'Barang Keluar', route: 'stock-outs.index', pattern: 'stock-outs.*', icon: 'upload' },
            { label: 'Stock Opname', route: 'stock-opnames.index', pattern: 'stock-opnames.*', icon: 'clipboard' },
        ],
    },
    {
        label: 'DATA MASTER',
        items: [
            { label: 'Data Barang', route: 'products.index', pattern: 'products.*', icon: 'box' },
            { label: 'Kategori', route: 'categories.index', pattern: 'categories.*', icon: 'tag' },
            { label: 'Pemasok', route: 'suppliers.index', pattern: 'suppliers.*', icon: 'users' },
        ],
    },
    {
        label: 'ANALISIS',
        items: [
            { label: 'Analisis AI', route: 'ai.analysis', pattern: 'ai.analysis*', icon: 'sparkles' },
            { label: 'AI Assistant', route: 'ai.assistant', pattern: 'ai.assistant*', icon: 'chat' },
            { label: 'Laporan', route: 'reports.index', pattern: 'reports.*', icon: 'document' },
        ],
    },
    {
        label: 'ADMIN',
        items: [
            { label: 'Pengguna', route: 'users.index', pattern: 'users.*', icon: 'users' },
            { label: 'Aktivitas', route: 'activities.index', pattern: 'activities.*', icon: 'clock' },
            { label: 'Keamanan', route: 'security.index', pattern: 'security.*', icon: 'cog' },
            { label: 'Pengaturan', route: 'settings.edit', pattern: 'settings.*', icon: 'cog' },
        ],
    },
];

// DESIGN.md §5: Karyawan hanya melihat Kasir, Monitoring Stok, Barang Masuk, Barang Keluar
const karyawanGroups = [
    {
        label: null,
        items: [
            { label: 'Kasir', route: 'sales.create', pattern: 'sales.*', icon: 'cart', primary: true },
        ],
    },
    {
        label: 'OPERASIONAL STOK',
        items: [
            { label: 'Monitoring Stok', route: 'monitoring.index', pattern: 'monitoring.*', icon: 'chart' },
            { label: 'Barang Masuk', route: 'stock-ins.index', pattern: 'stock-ins.*', icon: 'download' },
            { label: 'Barang Keluar', route: 'stock-outs.index', pattern: 'stock-outs.*', icon: 'upload' },
        ],
    },
];

const visibleGroups = computed(() => {
    const groups = isAdmin.value ? adminGroups : karyawanGroups;
    return groups.map((group) => ({
        ...group,
        items: group.items
            .filter((i) => route().has(i.route))
            .map((i) => ({
                ...i,
                active: route().current(i.pattern),
            })),
    }));
});

const roleLabel = computed(() => (isAdmin.value ? 'Admin' : 'Karyawan'));

function onKeydown(e) {
    if (e.key === 'Escape' && sidebarOpen.value) {
        sidebarOpen.value = false;
    }
}
let sessionTimer = null;
let checkingSession = false;

async function verifyActiveSession() {
    if (checkingSession || typeof window === 'undefined' || document.visibilityState === 'hidden') {
        return;
    }
    checkingSession = true;
    try {
        const res = await fetch(route('session.check'), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (res.status === 401 || (res.redirected && res.url.includes('/login'))) {
            window.location.reload();
        }
    } catch {
        // Abaikan error jaringan sementara agar tidak mengganggu kasir saat offline sesaat.
    } finally {
        checkingSession = false;
    }
}

const onVisibilityOrFocus = () => {
    if (document.visibilityState === 'visible') {
        verifyActiveSession();
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('focus', onVisibilityOrFocus);
    document.addEventListener('visibilitychange', onVisibilityOrFocus);
    sessionTimer = setInterval(verifyActiveSession, 15000);

    if (user.value && !user.value.onboarding_completed) {
        guideFirstTime.value = true;
        guideOpen.value = true;
    }
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('focus', onVisibilityOrFocus);
    document.removeEventListener('visibilitychange', onVisibilityOrFocus);
    if (sessionTimer) {
        clearInterval(sessionTimer);
    }
});
</script>

<template>
    <div class="min-h-[100dvh] bg-[var(--bg)] text-[var(--ink)] antialiased">
        <!-- Overlay -->
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-black/30 transition-opacity duration-150"
            @click="sidebarOpen = false"
        />

        <!-- Sidebar Drawer -->
        <aside
            :class="[
                'fixed inset-y-0 left-0 z-40 flex w-60 flex-col border-r border-[var(--sidebar-border)] bg-[var(--sidebar-bg)] text-[var(--sidebar-ink)] transition-transform duration-150 ease-out print:hidden',
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
            ]"
            aria-label="Navigasi utama"
        >
            <!-- Store Brand -->
            <div class="flex h-14 items-center justify-between gap-2 border-b border-[var(--sidebar-border)] px-4">
                <div class="flex min-w-0 items-center gap-2.5">
                    <img
                        v-if="site.logo_url && !logoFailed"
                        :src="site.logo_url"
                        :alt="site.app_name || 'STOKARA'"
                        class="h-7 w-7 shrink-0 rounded-[6px] border border-[var(--sidebar-border)] bg-white object-contain"
                        @error="logoFailed = true"
                    />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold tracking-tight text-[var(--sidebar-ink)]">
                            {{ site.app_name || 'STOKARA' }}
                        </p>
                        <p class="truncate text-[12px] text-[var(--sidebar-ink-3)]">
                            {{ site.store_name || user?.store?.name || 'Toko' }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="flex h-8 w-8 items-center justify-center rounded-[6px] text-[var(--sidebar-ink-2)] transition-colors duration-150 hover:bg-[var(--sidebar-hover)] hover:text-[var(--sidebar-ink)]"
                    aria-label="Tutup menu navigasi"
                    @click="sidebarOpen = false"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Grouped Navigation -->
            <nav class="flex-1 overflow-y-auto px-3 py-3">
                <div
                    v-for="(group, gi) in visibleGroups"
                    :key="group.label ?? gi"
                    :class="gi > 0 ? 'mt-4' : ''"
                >
                    <p
                        v-if="group.label"
                        class="mb-1 px-2.5 text-[11px] font-medium tracking-wide text-[var(--sidebar-ink-3)]"
                    >
                        {{ group.label }}
                    </p>
                    <div class="space-y-0.5">
                        <Link
                            v-for="item in group.items"
                            :key="item.route"
                            :href="route(item.route)"
                            prefetch
                            :class="[
                                'flex min-h-[36px] items-center gap-2.5 rounded-[var(--radius-control)] px-2.5 py-1.5 text-[14px] transition-colors duration-150',
                                item.primary && !item.active
                                    ? 'bg-[var(--sidebar-primary-bg)] font-medium text-[var(--sidebar-primary-ink)] hover:opacity-90'
                                    : item.active
                                        ? 'bg-[var(--sidebar-active-bg)] font-medium text-[var(--sidebar-active-ink)]'
                                        : 'text-[var(--sidebar-ink-2)] hover:bg-[var(--sidebar-hover)] hover:text-[var(--sidebar-ink)]',
                            ]"
                            @click="sidebarOpen = false"
                        >
                            <NavIcon :name="item.icon" class="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ item.label }}</span>
                        </Link>
                    </div>
                </div>
            </nav>

            <!-- User Footer (no green dot) -->
            <div class="border-t border-[var(--sidebar-border)] px-4 py-3">
                <p class="truncate text-[13px] font-medium text-[var(--sidebar-ink)]">{{ user?.name }}</p>
                <p class="text-[12px] text-[var(--sidebar-ink-3)]">{{ roleLabel }}</p>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="flex min-h-[100dvh] flex-col print:block">
            <!-- Sticky Header with subtle depth -->
            <header class="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-[var(--border)] bg-[var(--surface)] px-4 shadow-[0_1px_2px_rgba(15,23,42,0.03)] print:hidden">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[6px] border border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] transition-colors duration-150 hover:bg-[var(--surface-2)] hover:text-[var(--ink)]"
                        :aria-expanded="sidebarOpen"
                        aria-label="Buka menu navigasi"
                        @click="sidebarOpen = true"
                    >
                        <NavIcon name="menu" class="h-[18px] w-[18px]" aria-hidden="true" />
                    </button>
                    <div class="min-w-0 truncate">
                        <slot name="header" />
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <!-- Panduan Penggunaan Button -->
                    <button
                        type="button"
                        title="Panduan Penggunaan"
                        aria-label="Buka panduan penggunaan"
                        class="flex h-9 w-9 items-center justify-center rounded-[6px] border border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] transition-colors duration-150 hover:bg-[var(--surface-2)] hover:text-[var(--ink)]"
                        @click="openManualGuide"
                    >
                        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
                        </svg>
                    </button>

                    <!-- Stock Notification Bell (badge only when count > 0) -->
                    <Dropdown align="right" width="80">
                        <template #trigger>
                            <button
                                type="button"
                                class="relative flex h-9 w-9 items-center justify-center rounded-[6px] border border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] transition-colors duration-150 hover:bg-[var(--surface-2)] hover:text-[var(--ink)]"
                                aria-label="Notifikasi stok"
                            >
                                <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                                </svg>
                                <span
                                    v-if="stockAlerts.count > 0"
                                    class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--danger)] px-1 font-mono text-[10px] font-medium text-white"
                                >
                                    {{ stockAlerts.count > 99 ? '99+' : stockAlerts.count }}
                                </span>
                            </button>
                        </template>
                        <template #content>
                            <div class="w-80 max-w-[90vw]">
                                <div class="flex items-center justify-between border-b border-[var(--border)] px-4 py-2.5">
                                    <div>
                                        <p class="text-[13px] font-semibold text-[var(--ink)]">Notifikasi stok</p>
                                        <p class="text-[12px] text-[var(--ink-3)]">
                                            {{ stockAlerts.out_of_stock }} habis · {{ stockAlerts.low_stock }} menipis
                                        </p>
                                    </div>
                                </div>

                                <div v-if="!stockAlerts.items.length" class="px-4 py-5 text-center text-[13px] text-[var(--ink-2)]">
                                    Semua stok berada di atas batas minimum.
                                </div>

                                <div v-else class="max-h-64 divide-y divide-[var(--border)] overflow-y-auto">
                                    <Link
                                        v-for="item in stockAlerts.items"
                                        :key="item.id"
                                        :href="route('products.show', item.id)"
                                        class="flex items-center justify-between gap-2 px-4 py-2.5 transition-colors duration-150 hover:bg-[var(--surface-2)]"
                                    >
                                        <div class="min-w-0">
                                            <p class="truncate text-[13px] font-medium text-[var(--ink)]">{{ item.name }}</p>
                                            <p class="sku-code">{{ item.code }}</p>
                                        </div>
                                        <span
                                            :class="[
                                                'shrink-0 rounded-full px-2 py-0.5 font-mono text-[12px] font-medium',
                                                item.stock <= 0
                                                    ? 'bg-[var(--danger-soft)] text-[var(--danger)]'
                                                    : 'bg-[var(--warn-soft)] text-[var(--warn)]',
                                            ]"
                                        >
                                            {{ item.stock }} {{ item.unit }}
                                        </span>
                                    </Link>
                                </div>

                                <div class="border-t border-[var(--border)] p-2">
                                    <Link
                                        :href="route('monitoring.index')"
                                        class="block rounded-[6px] py-1.5 text-center text-[13px] font-medium text-[var(--accent)] transition-colors duration-150 hover:bg-[var(--accent-soft)]"
                                    >
                                        Buka Monitoring Stok
                                    </Link>
                                </div>
                            </div>
                        </template>
                    </Dropdown>

                    <!-- User Dropdown -->
                    <Dropdown align="right" width="48">
                        <template #trigger>
                            <button
                                type="button"
                                class="flex h-9 items-center gap-2 rounded-[6px] border border-[var(--border)] bg-[var(--surface)] px-2.5 text-[13px] font-medium text-[var(--ink)] transition-colors duration-150 hover:bg-[var(--surface-2)]"
                            >
                                <span class="hidden sm:inline">{{ user?.name }}</span>
                                <span class="sm:hidden">{{ user?.name?.charAt(0).toUpperCase() }}</span>
                                <svg class="h-3.5 w-3.5 text-[var(--ink-3)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                        </template>
                        <template #content>
                            <div class="border-b border-[var(--border)] px-4 py-2 sm:hidden">
                                <p class="truncate text-[13px] font-medium text-[var(--ink)]">{{ user?.name }}</p>
                                <p class="text-[12px] text-[var(--ink-3)]">{{ roleLabel }}</p>
                            </div>
                            <DropdownLink :href="route('profile.edit')">Profil Saya</DropdownLink>
                            <DropdownLink v-if="isAdmin" :href="route('settings.edit')">Pengaturan</DropdownLink>
                            <button
                                type="button"
                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-none"
                                @click="openManualGuide"
                            >
                                Panduan Penggunaan
                            </button>
                            <DropdownLink :href="route('logout')" method="post" as="button">Keluar</DropdownLink>
                        </template>
                    </Dropdown>
                </div>
            </header>

            <!-- Page Content -->
            <main class="page-enter flex-1 p-3 sm:p-6">
                <div
                    v-if="flash.success"
                    role="status"
                    class="mb-4 rounded-[8px] border border-[var(--accent)] bg-[var(--accent-soft)] px-4 py-3 text-[14px] font-medium text-[var(--accent)]"
                >
                    {{ flash.success }}
                </div>
                <div
                    v-if="flash.warning"
                    role="alert"
                    class="mb-4 rounded-[8px] border border-amber-300 bg-amber-50 px-4 py-3 text-[14px] font-medium text-amber-900"
                >
                    {{ flash.warning }}
                </div>
                <div
                    v-if="flash.error"
                    role="alert"
                    class="mb-4 rounded-[8px] border border-[var(--danger)] bg-[var(--danger-soft)] px-4 py-3 text-[14px] font-medium text-[var(--danger)]"
                >
                    {{ flash.error }}
                </div>

                <slot />
            </main>
        </div>

        <OnboardingGuide
            :show="guideOpen"
            :is-admin="isAdmin"
            :first-time="guideFirstTime"
            :store-name="site.store_name || 'Toko Anda'"
            :user-name="user?.name || 'Pengguna'"
            @close="closeGuide"
            @complete="completeOnboarding"
        />
    </div>
</template>
