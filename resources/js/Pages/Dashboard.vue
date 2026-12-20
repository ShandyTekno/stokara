<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StockBadge from '@/Components/StockBadge.vue';
import Modal from '@/Components/Modal.vue';
import LineChart from '@/Components/Charts/LineChart.vue';
import BarChart from '@/Components/Charts/BarChart.vue';
import { formatNumber, formatRupiah } from '@/utils/format';

const props = defineProps({
    stats: Object,
    salesChart: Object,
    movementChart: Object,
    lowStock: Array,
    expiringBatches: { type: Array, default: () => [] },
    activities: Array,
});

const page = usePage();
const site = computed(() => page.props.site ?? {});
const user = computed(() => page.props.auth?.user ?? {});
const isAdmin = computed(() => user.value?.role === 'admin');

const disposeTarget = ref(null);
const disposeQty = ref(1);
const disposeError = ref('');
const resolvingId = ref(null);

function expiryStatusText(item) {
    if (item.days_left < 0) {
        return `Kadaluwarsa ${Math.abs(item.days_left)} hari lalu`;
    }
    if (item.days_left === 0) {
        return 'Kadaluwarsa hari ini';
    }
    return `Sisa ${item.days_left} hari`;
}

function markSoldOut(item) {
    if (resolvingId.value) {
        return;
    }
    resolvingId.value = item.id;
    router.post(
        route('expiry-alerts.resolve', item.id),
        { action: 'sold_out' },
        {
            preserveScroll: true,
            onFinish: () => {
                resolvingId.value = null;
            },
        },
    );
}

function openDisposeModal(item) {
    disposeTarget.value = item;
    disposeQty.value = Math.min(Math.max(1, item.batch_qty), Math.max(1, item.current_stock));
    disposeError.value = '';
}

function confirmDispose() {
    if (!disposeTarget.value) {
        return;
    }
    const item = disposeTarget.value;
    resolvingId.value = item.id;
    disposeError.value = '';

    router.post(
        route('expiry-alerts.resolve', item.id),
        {
            action: 'dispose',
            disposed_qty: disposeQty.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                disposeTarget.value = null;
            },
            onError: (errors) => {
                disposeError.value = errors.disposed_qty || 'Gagal mencatat barang kadaluwarsa.';
            },
            onFinish: () => {
                resolvingId.value = null;
            },
        },
    );
}

const todayLabel = computed(() =>
    new Date().toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);

const themeColorHex = {
    blue: { solid: '#2563EB', soft: 'rgba(37, 99, 235, 0.10)' },
    emerald: { solid: '#1F5C45', soft: 'rgba(31, 92, 69, 0.10)' },
    indigo: { solid: '#4F46E5', soft: 'rgba(79, 70, 229, 0.10)' },
    rose: { solid: '#E11D48', soft: 'rgba(225, 29, 72, 0.10)' },
    amber: { solid: '#D97706', soft: 'rgba(217, 119, 6, 0.10)' },
    violet: { solid: '#7C3AED', soft: 'rgba(124, 58, 237, 0.10)' },
    slate: { solid: '#334155', soft: 'rgba(51, 65, 85, 0.10)' },
};

const activePalette = computed(() => {
    const key = site.value.settings?.theme_color || 'blue';
    return themeColorHex[key] || themeColorHex.blue;
});

const salesDatasets = computed(() => [
    {
        label: 'Penjualan',
        data: props.salesChart.values,
        borderColor: activePalette.value.solid,
        backgroundColor: activePalette.value.soft,
    },
]);
const movementDatasets = computed(() => [
    { label: 'Barang masuk', data: props.movementChart.masuk, backgroundColor: activePalette.value.solid },
    { label: 'Barang keluar', data: props.movementChart.keluar, backgroundColor: '#A3271C' },
]);
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Dashboard</h1>
        </template>

        <div class="space-y-6">
            <!-- Contextual Store Header & Quick Actions -->
            <div class="surface-card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="truncate text-[16px] font-semibold text-[var(--ink)]">
                            {{ site.store_name || 'Toko Anda' }}
                        </h2>
                        <span class="rounded-full bg-[var(--surface-2)] px-2.5 py-0.5 text-[11px] font-medium text-[var(--ink-2)] ring-1 ring-[var(--border)]">
                            {{ todayLabel }}
                        </span>
                    </div>
                    <p class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 font-mono text-[12px] text-[var(--ink-2)] [font-variant-numeric:tabular-nums]">
                        <span>{{ formatNumber(stats.total_products) }} produk</span>
                        <span class="text-[var(--ink-3)]">&middot;</span>
                        <span>{{ formatNumber(stats.total_stock) }} total unit</span>
                        <span class="text-[var(--ink-3)]">&middot;</span>
                        <span :class="stats.low_stock_count > 0 ? 'font-semibold text-[var(--warn)]' : ''">
                            {{ formatNumber(stats.low_stock_count) }} menipis
                        </span>
                        <span class="text-[var(--ink-3)]">&middot;</span>
                        <span :class="stats.out_of_stock_count > 0 ? 'font-semibold text-[var(--danger)]' : ''">
                            {{ formatNumber(stats.out_of_stock_count) }} habis
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="route('stock-ins.create')" class="btn-secondary text-[13px]">
                        + Barang Masuk
                    </Link>
                    <Link :href="route('sales.create')" class="btn-primary text-[13px]">
                        + Buka Kasir
                    </Link>
                </div>
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    title="Omzet hari ini"
                    :value="formatRupiah(stats.today_sales)"
                    :hint="`${formatNumber(stats.today_transactions)} transaksi selesai`"
                    tone="accent"
                    icon="cash"
                />
                <StatCard
                    title="Estimasi laba hari ini"
                    :value="formatRupiah(stats.today_profit ?? 0)"
                    :hint="stats.today_sales > 0 ? `Margin kotor ${stats.today_margin ?? 0}%` : 'Belum ada transaksi hari ini'"
                    tone="ok"
                    icon="trend"
                />
                <StatCard
                    title="Estimasi laba 30 hari"
                    :value="formatRupiah(stats.month_profit ?? 0)"
                    :hint="`Total omzet ${formatRupiah(stats.month_sales ?? 0)}`"
                    icon="calendar"
                />
                <StatCard
                    title="Barang habis"
                    :value="formatNumber(stats.out_of_stock_count)"
                    :hint="`${formatNumber(stats.low_stock_count)} barang menipis perlu dipantau`"
                    tone="red"
                    icon="alert"
                />
            </div>

            <!-- Expiry Alert & Owner Confirmation -->
            <section v-if="expiringBatches.length" class="surface-card overflow-hidden border-amber-200/90">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] bg-amber-50/70 px-4 py-3 sm:px-5">
                    <div>
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">
                            Peringatan Barang Kadaluwarsa & Mendekati Kadaluwarsa
                        </h2>
                        <p class="text-xs text-[var(--ink-2)]">
                            Cek fisik barang di rak dari pemasok berikut. Konfirmasi apakah sudah habis terjual atau perlu dicatat buang (kadaluwarsa).
                        </p>
                    </div>
                    <span class="rounded-full border border-amber-300 bg-white px-2.5 py-0.5 font-mono text-xs font-semibold text-amber-800">
                        {{ expiringBatches.length }} batch perlu dicek
                    </span>
                </div>

                <div class="divide-y divide-[var(--border)]">
                    <div
                        v-for="item in expiringBatches"
                        :key="item.id"
                        class="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="route('products.show', item.product_id)"
                                    class="text-[14px] font-semibold text-[var(--ink)] hover:text-[var(--accent)]"
                                >
                                    {{ item.product }}
                                </Link>
                                <span class="sku-code">{{ item.code }}</span>
                                <span
                                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        item.is_expired
                                            ? 'border-rose-200 bg-rose-50 text-rose-700'
                                            : 'border-amber-200 bg-amber-50 text-amber-800'
                                    "
                                >
                                    {{ expiryStatusText(item) }} ({{ item.expires_at }})
                                </span>
                            </div>
                            <p class="text-xs text-[var(--ink-2)]">
                                Pemasok: <strong class="font-medium text-[var(--ink)]">{{ item.supplier }}</strong>
                                &middot; Nota: <span class="font-mono">{{ item.invoice_number }}</span> ({{ item.received_date }})
                                &middot; Masuk: <strong>{{ formatNumber(item.batch_qty) }} {{ item.unit }}</strong>
                                &middot; Stok sistem saat ini: <strong>{{ formatNumber(item.current_stock) }} {{ item.unit }}</strong>
                            </p>
                        </div>

                        <div v-if="isAdmin" class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                :disabled="resolvingId === item.id"
                                class="btn-secondary text-xs"
                                @click="markSoldOut(item)"
                            >
                                Sudah Terjual / Habis di Rak
                            </button>
                            <button
                                v-if="item.current_stock > 0"
                                type="button"
                                :disabled="resolvingId === item.id"
                                class="btn-danger text-xs"
                                @click="openDisposeModal(item)"
                            >
                                Buang / Catat Kadaluwarsa
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Charts -->
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="surface-card p-4">
                    <div class="mb-4">
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">Penjualan 7 hari terakhir</h2>
                    </div>
                    <LineChart :labels="salesChart.labels" :datasets="salesDatasets" currency />
                </section>

                <section class="surface-card p-4">
                    <div class="mb-4">
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">Barang masuk dan keluar (7 hari)</h2>
                    </div>
                    <BarChart :labels="movementChart.labels" :datasets="movementDatasets" />
                </section>
            </div>

            <!-- Low Stock & Recent Activities -->
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="surface-card p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">Stok menipis dan habis</h2>
                        <Link :href="route('monitoring.index')" class="text-[13px] font-medium text-[var(--accent)] hover:underline">
                            Lihat semua
                        </Link>
                    </div>

                    <div v-if="!lowStock.length" class="py-6 text-[13px] text-[var(--ink-2)]">
                        Semua stok di atas batas minimum.
                    </div>

                    <ul v-else class="divide-y divide-[var(--border)]">
                        <li
                            v-for="p in lowStock"
                            :key="p.id"
                            class="flex items-center justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <Link
                                    :href="route('products.show', p.id)"
                                    class="block truncate text-[14px] font-medium text-[var(--ink)] hover:text-[var(--accent)]"
                                >
                                    {{ p.name }}
                                </Link>
                                <p class="sku-code">{{ p.code }} · min {{ formatNumber(p.min_stock) }} {{ p.unit }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2.5">
                                <span class="num text-[14px] font-medium text-[var(--ink)]">
                                    {{ formatNumber(p.stock) }} {{ p.unit }}
                                </span>
                                <StockBadge :status="p.status" />
                            </div>
                        </li>
                    </ul>
                </section>

                <section class="surface-card p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">Mutasi stok terbaru</h2>
                        <Link :href="route('monitoring.index')" class="text-[13px] font-medium text-[var(--accent)] hover:underline">
                            Riwayat
                        </Link>
                    </div>

                    <div v-if="!activities.length" class="py-6 text-[13px] text-[var(--ink-2)]">
                        Belum ada mutasi stok tercatat.
                    </div>

                    <ul v-else class="divide-y divide-[var(--border)]">
                        <li
                            v-for="a in activities"
                            :key="a.id"
                            class="flex items-center justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-[14px] font-medium text-[var(--ink)]">
                                    {{ a.product ?? 'Barang dihapus' }}
                                </p>
                                <p class="text-[12px] text-[var(--ink-3)]">
                                    {{ a.type }} · {{ a.user ?? 'Sistem' }} · {{ a.time }}
                                </p>
                            </div>
                            <span
                                :class="[
                                    'num shrink-0 text-[13px] font-medium',
                                    a.change > 0 ? 'text-[var(--ok)]' : 'text-[var(--danger)]',
                                ]"
                            >
                                {{ a.change > 0 ? `+${formatNumber(a.change)}` : formatNumber(a.change) }} {{ a.unit }}
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <!-- Modal Konfirmasi Jumlah Kadaluwarsa -->
        <Modal :show="Boolean(disposeTarget)" max-width="md" @close="disposeTarget = null">
            <div v-if="disposeTarget" class="p-6">
                <h3 class="text-base font-semibold text-[var(--ink)]">
                    Catat Barang Kadaluwarsa
                </h3>
                <p class="mt-1 text-xs leading-relaxed text-[var(--ink-2)]">
                    Produk <strong>{{ disposeTarget.product }}</strong> dari pemasok <strong>{{ disposeTarget.supplier }}</strong>
                    (kadaluwarsa {{ disposeTarget.expires_at }}). Masukkan jumlah fisik yang masih ada di rak dan harus dibuang:
                </p>

                <div class="mt-4">
                    <label for="dispose_qty" class="field-label">
                        Jumlah dibuang (maks. {{ formatNumber(disposeTarget.current_stock) }} {{ disposeTarget.unit }})
                    </label>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            id="dispose_qty"
                            v-model.number="disposeQty"
                            type="number"
                            min="1"
                            :max="disposeTarget.current_stock"
                            class="field-input num w-32"
                        />
                        <span class="text-sm text-[var(--ink-2)]">{{ disposeTarget.unit }}</span>
                    </div>
                    <p v-if="disposeError" class="mt-1.5 text-xs font-medium text-[var(--danger)]">
                        {{ disposeError }}
                    </p>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button
                        type="button"
                        class="btn-secondary"
                        :disabled="resolvingId === disposeTarget.id"
                        @click="disposeTarget = null"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="btn-danger"
                        :disabled="resolvingId === disposeTarget.id || !disposeQty || disposeQty < 1"
                        @click="confirmDispose"
                    >
                        {{ resolvingId === disposeTarget.id ? 'Menyimpan...' : 'Konfirmasi & Kurangi Stok' }}
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
