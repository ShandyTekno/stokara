<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import { formatNumber, formatRupiah } from '@/utils/format';

const props = defineProps({
    products: Array,
    categories: { type: Array, default: () => [] },
});

const quickScan = ref('');
const activeCategory = ref('');
const failedImages = ref({});
const scanFeedback = ref(null);
let scanTimer = null;

const form = useForm({
    payment_method: 'tunai',
    amount_paid: '',
    notes: '',
    items: [],
});

const methods = [
    { value: 'tunai', label: 'Tunai' },
    { value: 'qris', label: 'QRIS' },
    { value: 'transfer', label: 'Transfer Bank' },
    { value: 'debit', label: 'Kartu Debit' },
    { value: 'ewallet', label: 'E-Wallet' },
];

const quickAmounts = [20000, 50000, 100000];

const filteredCatalog = computed(() => {
    const q = quickScan.value.trim().toLowerCase();
    return props.products.filter((p) => {
        if (activeCategory.value && p.category_id !== activeCategory.value) {
            return false;
        }
        if (!q) {
            return true;
        }
        return (
            p.name.toLowerCase().includes(q) ||
            p.code.toLowerCase().includes(q) ||
            (p.category && p.category.toLowerCase().includes(q))
        );
    });
});

const cartQtyMap = computed(() => {
    const map = {};
    for (const item of form.items) {
        map[item.product_id] = Number(item.quantity) || 0;
    }
    return map;
});

const qty = (line) => Number(line.quantity) || 0;
const subtotal = (line) => qty(line) * line.price;
const totalUnits = computed(() => form.items.reduce((sum, l) => sum + qty(l), 0));
const total = computed(() => form.items.reduce((sum, l) => sum + subtotal(l), 0));
const paid = computed(() => Number(form.amount_paid) || 0);
const hasPaidInput = computed(
    () => form.amount_paid !== '' && form.amount_paid !== null && form.amount_paid !== undefined,
);
const isCash = computed(() => form.payment_method === 'tunai');
const activeMethodLabel = computed(
    () => methods.find((m) => m.value === form.payment_method)?.label ?? form.payment_method,
);
const change = computed(() => paid.value - total.value);
const insufficient = computed(() => isCash.value && hasPaidInput.value && paid.value < total.value);
const invalidQty = computed(() => form.items.some((l) => qty(l) < 1 || qty(l) > l.stock));
const canSubmit = computed(
    () =>
        form.items.length > 0 &&
        !invalidQty.value &&
        (!isCash.value || (hasPaidInput.value && !insufficient.value)) &&
        !form.processing,
);

function setScanFeedback(type, text) {
    scanFeedback.value = { type, text };
    clearTimeout(scanTimer);
    scanTimer = setTimeout(() => {
        scanFeedback.value = null;
    }, 2500);
}

function addOrIncrement(p) {
    if (p.stock <= 0) {
        setScanFeedback('error', `Stok "${p.name}" sedang habis.`);
        return;
    }

    const existing = form.items.find((l) => l.product_id === p.id);
    if (existing) {
        const current = Number(existing.quantity) || 0;
        if (current < existing.stock) {
            existing.quantity = current + 1;
            setScanFeedback('ok', `+1 ${p.name} (${existing.quantity} ${p.unit})`);
        } else {
            setScanFeedback('error', `Jumlah "${p.name}" sudah mencapai batas stok (${p.stock}).`);
        }
        return;
    }

    form.items.push({
        product_id: p.id,
        name: p.name,
        code: p.code,
        unit: p.unit,
        stock: p.stock,
        price: p.selling_price,
        quantity: 1,
    });
    setScanFeedback('ok', `Ditambahkan: ${p.name} (${p.code})`);
}

function handleQuickScan() {
    const q = quickScan.value.trim().toLowerCase();
    if (!q) {
        return;
    }

    const match =
        props.products.find((p) => p.code.toLowerCase() === q) ||
        props.products.find((p) => p.name.toLowerCase() === q) ||
        filteredCatalog.value[0];

    if (!match) {
        setScanFeedback('error', `Barang "${quickScan.value.trim()}" tidak ditemukan.`);
        quickScan.value = '';
        return;
    }

    addOrIncrement(match);
    quickScan.value = '';
}

function incrementQty(line) {
    const current = Number(line.quantity) || 0;
    if (current < line.stock) {
        line.quantity = current + 1;
    }
}

function decrementQty(line) {
    const current = Number(line.quantity) || 1;
    if (current > 1) {
        line.quantity = current - 1;
    }
}

const removeLine = (index) => form.items.splice(index, 1);
const clearCart = () => {
    form.items = [];
    form.amount_paid = '';
};

const lineErrors = (index) =>
    Object.entries(form.errors)
        .filter(([key]) => key.startsWith(`items.${index}.`))
        .map(([, message]) => message);

function submit() {
    form.transform((data) => ({
        payment_method: data.payment_method,
        amount_paid: data.payment_method === 'tunai' ? data.amount_paid : null,
        notes: data.notes,
        items: data.items.map((l) => ({ product_id: l.product_id, quantity: l.quantity })),
    })).post(route('sales.store'));
}
</script>

<template>
    <Head title="Kasir (POS)" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-bold tracking-tight text-slate-900">Kasir Penjualan</h2>
                    <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-700/10">
                        POS
                    </span>
                </div>
                <Link
                    :href="route('sales.index')"
                    class="hidden items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:border-slate-300 hover:bg-slate-50 hover:text-blue-700 active:scale-[0.98] sm:inline-flex"
                >
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Riwayat Penjualan
                </Link>
            </div>
        </template>

        <!-- Mobile quick nav -->
        <div class="mb-4 flex items-center gap-2 sm:hidden">
            <Link
                :href="route('sales.index')"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs"
            >
                Riwayat Penjualan
            </Link>
        </div>

        <form class="grid gap-6 xl:grid-cols-12" @submit.prevent="submit">
            <!-- LEFT: Visual Product Catalog + Barcode Scan (7 cols) -->
            <div class="space-y-4 xl:col-span-7">
                <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-xs space-y-4">
                    <!-- Barcode / Quick Search Bar -->
                    <div class="space-y-1.5">
                        <div class="relative flex items-center">
                            <span class="pointer-events-none absolute left-3.5 text-blue-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z" />
                                </svg>
                            </span>
                            <input
                                v-model="quickScan"
                                type="text"
                                autofocus
                                placeholder="Scan barcode, ketik kode (misal BRS-001), atau cari nama barang lalu tekan Enter…"
                                class="w-full rounded-xl border-blue-200 bg-blue-50/40 py-3 pl-11 pr-24 text-sm font-medium text-slate-800 placeholder-slate-400 shadow-xs focus:border-blue-600 focus:bg-white focus:ring-blue-600"
                                @keydown.enter.prevent="handleQuickScan"
                            />
                            <kbd class="pointer-events-none absolute right-3 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-bold text-slate-500">
                                Enter ↵
                            </kbd>
                        </div>
                        <p
                            v-if="scanFeedback"
                            :class="[
                                'text-xs font-semibold',
                                scanFeedback.type === 'ok' ? 'text-emerald-600' : 'text-rose-600',
                            ]"
                        >
                            {{ scanFeedback.text }}
                        </p>
                    </div>

                    <!-- Category Filter Pills -->
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :class="[
                                'rounded-full px-3.5 py-1.5 text-xs font-semibold transition',
                                activeCategory === ''
                                    ? 'bg-blue-700 text-white shadow-xs'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                            ]"
                            @click="activeCategory = ''"
                        >
                            Semua ({{ products.length }})
                        </button>
                        <button
                            v-for="cat in categories"
                            :key="cat.id"
                            type="button"
                            :class="[
                                'rounded-full px-3.5 py-1.5 text-xs font-semibold transition',
                                activeCategory === cat.id
                                    ? 'bg-blue-700 text-white shadow-xs'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                            ]"
                            @click="activeCategory = cat.id"
                        >
                            {{ cat.name }}
                        </button>
                    </div>

                    <!-- Product Grid -->
                    <div v-if="!filteredCatalog.length" class="py-12 text-center text-sm text-slate-400">
                        Tidak ada barang yang cocok dengan pencarian.
                    </div>
                    <div v-else class="grid max-h-[65vh] grid-cols-2 gap-3 overflow-y-auto pr-1 sm:grid-cols-3">
                        <button
                            v-for="p in filteredCatalog"
                            :key="p.id"
                            type="button"
                            :disabled="p.stock <= 0"
                            :class="[
                                'group relative flex flex-col justify-between rounded-2xl border p-3 text-left transition-all duration-150',
                                p.stock <= 0
                                    ? 'cursor-not-allowed border-slate-100 bg-slate-50 opacity-55'
                                    : cartQtyMap[p.id]
                                        ? 'border-blue-500 bg-blue-50/40 shadow-sm ring-1 ring-blue-500/20'
                                        : 'border-slate-200/80 bg-white hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-sm',
                            ]"
                            @click="addOrIncrement(p)"
                        >
                            <!-- In-cart quantity badge -->
                            <span
                                v-if="cartQtyMap[p.id]"
                                class="absolute -right-1.5 -top-1.5 flex h-6 min-w-6 items-center justify-center rounded-full bg-blue-700 px-1.5 text-xs font-bold text-white shadow-sm"
                            >
                                {{ cartQtyMap[p.id] }}
                            </span>

                            <div class="flex items-start gap-2.5">
                                <img
                                    v-if="p.photo_url && !failedImages[p.id]"
                                    :src="p.photo_url"
                                    :alt="p.name"
                                    class="h-10 w-10 shrink-0 rounded-xl border border-slate-200 object-cover"
                                    @error="failedImages[p.id] = true"
                                />
                                <div
                                    v-else
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-sm font-bold text-blue-700 ring-1 ring-blue-700/10"
                                >
                                    {{ p.name.charAt(0).toUpperCase() }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-xs font-bold leading-snug text-slate-800 group-hover:text-blue-700">
                                        {{ p.name }}
                                    </p>
                                    <p class="mt-0.5 font-mono text-[10px] text-slate-400">{{ p.code }}</p>
                                </div>
                            </div>

                            <div class="mt-3 flex items-end justify-between gap-1 border-t border-slate-100 pt-2">
                                <span class="text-sm font-extrabold text-slate-900">
                                    {{ formatRupiah(p.selling_price) }}
                                </span>
                                <span
                                    :class="[
                                        'rounded-md px-1.5 py-0.5 text-[10px] font-semibold',
                                        p.stock <= 0
                                            ? 'bg-rose-100 text-rose-700'
                                            : p.stock <= 5
                                                ? 'bg-amber-100 text-amber-700'
                                                : 'bg-slate-100 text-slate-600',
                                    ]"
                                >
                                    {{ p.stock <= 0 ? 'Habis' : `${formatNumber(p.stock)} ${p.unit}` }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Cart & Payment Panel (5 cols, sticky) -->
            <div class="space-y-4 xl:col-span-5">
                <div class="sticky top-20 space-y-5 rounded-2xl border border-slate-100 bg-white p-5 shadow-xs">
                    <!-- Cart Header -->
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="font-bold text-slate-900">Keranjang Transaksi</h3>
                            <p class="text-xs text-slate-500">
                                {{ form.items.length }} jenis barang · {{ formatNumber(totalUnits) }} item
                            </p>
                        </div>
                        <button
                            v-if="form.items.length"
                            type="button"
                            class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                            @click="clearCart"
                        >
                            Kosongkan
                        </button>
                    </div>

                    <InputError :message="form.errors.items" />

                    <!-- Cart Items -->
                    <div v-if="!form.items.length" class="flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50/60 py-10 text-center">
                        <svg class="mb-2 h-8 w-8 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" />
                        </svg>
                        <p class="text-sm font-medium text-slate-600">Keranjang masih kosong</p>
                        <p class="mt-0.5 text-xs text-slate-400">Klik barang di sebelah kiri atau scan kode barang.</p>
                    </div>

                    <div v-else class="max-h-64 space-y-2.5 overflow-y-auto pr-1">
                        <div
                            v-for="(line, i) in form.items"
                            :key="line.product_id"
                            class="rounded-xl border border-slate-100 bg-slate-50/70 p-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-800">{{ line.name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ formatRupiah(line.price) }} / {{ line.unit }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="rounded-lg p-1 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                    title="Hapus"
                                    @click="removeLine(i)"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div class="mt-2.5 flex items-center justify-between gap-3">
                                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white shadow-xs">
                                    <button
                                        type="button"
                                        :disabled="qty(line) <= 1"
                                        class="flex h-8 w-8 items-center justify-center rounded-l-xl text-base font-bold text-slate-700 transition hover:bg-slate-100 disabled:opacity-40"
                                        @click="decrementQty(line)"
                                    >
                                        −
                                    </button>
                                    <input
                                        v-model.number="line.quantity"
                                        type="number"
                                        min="1"
                                        :max="line.stock"
                                        class="h-8 w-12 border-x border-y-0 border-slate-200 p-0 text-center text-sm font-bold text-slate-900 focus:ring-0"
                                    />
                                    <button
                                        type="button"
                                        :disabled="qty(line) >= line.stock"
                                        class="flex h-8 w-8 items-center justify-center rounded-r-xl text-base font-bold text-slate-700 transition hover:bg-slate-100 disabled:opacity-40"
                                        @click="incrementQty(line)"
                                    >
                                        +
                                    </button>
                                </div>

                                <span class="text-sm font-bold text-slate-900">
                                    {{ formatRupiah(subtotal(line)) }}
                                </span>
                            </div>

                            <p v-if="qty(line) > line.stock" class="mt-1 text-xs font-medium text-rose-600">
                                Melebihi stok tersedia ({{ formatNumber(line.stock) }} {{ line.unit }})
                            </p>
                            <p v-for="err in lineErrors(i)" :key="err" class="mt-1 text-xs text-rose-600">{{ err }}</p>
                        </div>
                    </div>

                    <!-- Payment Method Selection -->
                    <div class="space-y-3 border-t border-slate-100 pt-4">
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600">
                            Metode Pembayaran
                        </label>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <button
                                v-for="m in methods"
                                :key="m.value"
                                type="button"
                                :class="[
                                    'rounded-xl border px-3 py-2 text-xs font-semibold transition',
                                    form.payment_method === m.value
                                        ? 'border-blue-600 bg-blue-50 text-blue-700 ring-1 ring-blue-600/20'
                                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                                ]"
                                @click="form.payment_method = m.value"
                            >
                                {{ m.label }}
                            </button>
                        </div>
                        <InputError :message="form.errors.payment_method" />
                    </div>

                    <!-- Total & Cash Input -->
                    <div class="space-y-3 rounded-2xl bg-slate-50 p-4">
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Tagihan</span>
                            <span class="text-2xl font-extrabold text-blue-700">{{ formatRupiah(total) }}</span>
                        </div>

                        <template v-if="isCash">
                            <div>
                                <label for="amount_paid" class="block text-xs font-semibold text-slate-600">Uang Diterima</label>
                                <input
                                    id="amount_paid"
                                    v-model="form.amount_paid"
                                    type="number"
                                    min="0"
                                    step="500"
                                    placeholder="Masukkan nominal uang…"
                                    class="mt-1 block w-full rounded-xl border-slate-300 bg-white text-sm font-semibold shadow-xs focus:border-blue-600 focus:ring-blue-600"
                                />
                                <InputError :message="form.errors.amount_paid" class="mt-1" />
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    :disabled="total <= 0"
                                    class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 transition hover:bg-blue-100 disabled:opacity-40"
                                    @click="form.amount_paid = total"
                                >
                                    Uang Pas
                                </button>
                                <button
                                    v-for="amt in quickAmounts"
                                    :key="amt"
                                    type="button"
                                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                    @click="form.amount_paid = amt"
                                >
                                    {{ formatRupiah(amt) }}
                                </button>
                            </div>

                            <div
                                :class="[
                                    'flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-bold',
                                    !hasPaidInput
                                        ? 'bg-slate-200/70 text-slate-600'
                                        : insufficient
                                            ? 'bg-rose-100 text-rose-700'
                                            : 'bg-emerald-100 text-emerald-800',
                                ]"
                            >
                                <template v-if="!hasPaidInput">
                                    <span>Status</span>
                                    <span>Masukkan uang diterima</span>
                                </template>
                                <template v-else-if="insufficient">
                                    <span>Uang Kurang</span>
                                    <span>{{ formatRupiah(total - paid) }}</span>
                                </template>
                                <template v-else>
                                    <span>Kembalian</span>
                                    <span>{{ formatRupiah(change) }}</span>
                                </template>
                            </div>
                        </template>

                        <div v-else class="rounded-xl border border-blue-200/80 bg-blue-50/70 px-3.5 py-2.5 text-xs font-medium text-blue-800">
                            Pembayaran <strong>{{ activeMethodLabel }}</strong> dicatat lunas sesuai total tagihan ({{ formatRupiah(total) }}).
                        </div>

                        <div>
                            <input
                                v-model="form.notes"
                                type="text"
                                placeholder="Catatan transaksi (opsional, misal nama pembeli / no. ref)…"
                                class="block w-full rounded-xl border-slate-200 bg-white text-xs shadow-xs focus:border-blue-600 focus:ring-blue-600"
                            />
                            <InputError :message="form.errors.notes" class="mt-1" />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="!canSubmit"
                        class="w-full rounded-xl bg-gradient-to-r from-blue-700 to-indigo-700 py-3 text-sm font-bold text-white shadow-md shadow-blue-500/20 transition-all hover:from-blue-800 hover:to-indigo-800 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ form.processing ? 'Memproses Transaksi…' : `Selesaikan & Bayar (${formatRupiah(total)})` }}
                    </button>
                </div>
            </div>
        </form>
    </AuthenticatedLayout>
</template>
