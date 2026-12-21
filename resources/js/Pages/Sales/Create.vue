<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import QrisCode from '@/Components/QrisCode.vue';
import { validateStaticQris } from '@/utils/qris';
import { formatNumber, formatRupiah } from '@/utils/format';
import { createBarcodeListener, playScanBeep } from '@/utils/posHardware';

const props = defineProps({
    products: Array,
    categories: { type: Array, default: () => [] },
});

const page = usePage();
const site = computed(() => page.props.site ?? {});
const canGiveDiscount = computed(() => {
    const isAdmin = page.props.auth?.user?.role === 'admin';
    return isAdmin || Boolean(site.value.settings?.allow_cashier_discount);
});
const scannerMode = computed(() => site.value.settings?.scanner_mode ?? 'hid');
const scannerBeep = computed(() => site.value.settings?.scanner_beep ?? true);
const qrisStatus = computed(() => validateStaticQris(site.value.settings?.qris_static ?? ''));
let stopBarcodeListener = null;

const quickScan = ref('');
const activeCategory = ref('');
const failedImages = ref({});
const scanFeedback = ref(null);
const showPaymentModal = ref(false);
const showQrisModal = ref(false);
const makeIdempotencyKey = () =>
    typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
const idempotencyKey = ref(makeIdempotencyKey());
let scanTimer = null;

const form = useForm({
    payment_method: 'tunai',
    amount_paid: '',
    discount_amount: '',
    notes: '',
    items: [],
});

const methods = computed(() => {
    const list = [
        { value: 'tunai', label: 'Tunai' },
        { value: 'qris', label: 'QRIS' },
    ];
    if (site.value.settings?.enable_transfer_payment) {
        list.push({ value: 'transfer', label: 'Transfer' });
    }
    if (site.value.settings?.enable_edc_payment) {
        list.push({ value: 'edc', label: 'Debit / EDC' });
    }
    return list;
});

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
const grossTotal = computed(() => form.items.reduce((sum, l) => sum + subtotal(l), 0));
const discount = computed(() => {
    const d = Number(form.discount_amount) || 0;
    return Math.min(Math.max(0, d), grossTotal.value);
});
const total = computed(() => Math.max(0, grossTotal.value - discount.value));
const paid = computed(() => Number(form.amount_paid) || 0);
const hasPaidInput = computed(
    () => form.amount_paid !== '' && form.amount_paid !== null && form.amount_paid !== undefined,
);
const isCash = computed(() => form.payment_method === 'tunai');
const isQris = computed(() => form.payment_method === 'qris');
const isTransfer = computed(() => form.payment_method === 'transfer');
const isEdc = computed(() => form.payment_method === 'edc');
const activeMethodLabel = computed(
    () => methods.value.find((m) => m.value === form.payment_method)?.label ?? form.payment_method,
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

function addOrIncrement(p, { beep = false } = {}) {
    if (p.stock <= 0) {
        if (beep && scannerBeep.value) {
            playScanBeep('error');
        }
        setScanFeedback('error', `Stok "${p.name}" habis.`);
        return;
    }

    const existing = form.items.find((l) => l.product_id === p.id);
    if (existing) {
        const current = Number(existing.quantity) || 0;
        if (current < existing.stock) {
            existing.quantity = current + 1;
            if (beep && scannerBeep.value) {
                playScanBeep('ok');
            }
            setScanFeedback('ok', `+1 ${p.name} (${existing.quantity} ${p.unit})`);
        } else {
            if (beep && scannerBeep.value) {
                playScanBeep('error');
            }
            setScanFeedback('error', `Stok "${p.name}" maksimal ${p.stock} ${p.unit}.`);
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
    if (beep && scannerBeep.value) {
        playScanBeep('ok');
    }
    setScanFeedback('ok', `Ditambahkan: ${p.name}`);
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
        if (scannerBeep.value) {
            playScanBeep('error');
        }
        setScanFeedback('error', `Barang "${quickScan.value.trim()}" tidak ditemukan.`);
        quickScan.value = '';
        return;
    }

    addOrIncrement(match, { beep: true });
    quickScan.value = '';
}

function handleHardwareScan(rawCode) {
    const q = rawCode.trim().toLowerCase();
    if (!q) {
        return;
    }

    const match =
        props.products.find((p) => p.code.toLowerCase() === q) ||
        props.products.find((p) => p.name.toLowerCase() === q);

    if (!match) {
        if (scannerBeep.value) {
            playScanBeep('error');
        }
        setScanFeedback('error', `Scan "${rawCode.trim()}" tidak ditemukan di katalog.`);
        return;
    }

    addOrIncrement(match, { beep: true });
}

onMounted(() => {
    if (scannerMode.value === 'hid') {
        stopBarcodeListener = createBarcodeListener(handleHardwareScan);
    }
});

onBeforeUnmount(() => {
    if (stopBarcodeListener) {
        stopBarcodeListener();
        stopBarcodeListener = null;
    }
});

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
    form.discount_amount = '';
    showPaymentModal.value = false;
};

const lineErrors = (index) =>
    Object.entries(form.errors)
        .filter(([key]) => key.startsWith(`items.${index}.`))
        .map(([, message]) => message);

function submit() {
    showQrisModal.value = false;
    form.transform((data) => ({
        payment_method: data.payment_method,
        amount_paid: data.payment_method === 'tunai' ? data.amount_paid : null,
        discount_amount: Number(data.discount_amount) || 0,
        notes: data.notes,
        idempotency_key: idempotencyKey.value,
        items: data.items.map((l) => ({ product_id: l.product_id, quantity: l.quantity })),
    })).post(route('sales.store'), {
        onError: (errors) => {
            idempotencyKey.value = makeIdempotencyKey();
            if (errors.amount_paid || errors.payment_method || errors.discount_amount) {
                showPaymentModal.value = true;
            } else {
                showPaymentModal.value = false;
            }
        },
    });
}
</script>

<template>
    <Head title="Kasir" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-3">
                <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Kasir</h1>
                <Link :href="route('sales.index')" class="btn-secondary hidden text-[13px] sm:inline-flex">
                    Riwayat penjualan
                </Link>
            </div>
        </template>

        <div class="mb-3 sm:hidden">
            <Link :href="route('sales.index')" class="btn-secondary text-[13px]">
                Riwayat penjualan
            </Link>
        </div>

        <!-- DESIGN.md §6 & §7: 2-column POS, compact product list on left, simple cart table on right -->
        <form class="grid gap-4 lg:h-[calc(100dvh-6.25rem)] lg:grid-cols-12" @submit.prevent="submit">
            <!-- LEFT: Compact Product List -->
            <section class="surface-card flex flex-col overflow-hidden lg:col-span-7">
                <div class="space-y-2.5 border-b border-[var(--border)] p-3">
                    <div class="relative flex items-center">
                        <input
                            v-model="quickScan"
                            type="text"
                            autofocus
                            placeholder="Scan barcode, ketik kode (BRS-001), atau cari nama lalu tekan Enter..."
                            class="field-input h-10 w-full pr-16"
                            @keydown.enter.prevent="handleQuickScan"
                        />
                        <span class="pointer-events-none absolute right-2.5 rounded-[4px] border border-[var(--border)] bg-[var(--surface-2)] px-1.5 py-0.5 font-mono text-[11px] text-[var(--ink-3)]">
                            Enter
                        </span>
                    </div>

                    <p
                        v-if="scanFeedback"
                        :class="[
                            'text-[12px] font-medium',
                            scanFeedback.type === 'ok' ? 'text-[var(--ok)]' : 'text-[var(--danger)]',
                        ]"
                    >
                        {{ scanFeedback.text }}
                    </p>

                    <div class="flex gap-1.5 overflow-x-auto pb-0.5">
                        <button
                            type="button"
                            :class="[
                                'shrink-0 rounded-[6px] border px-2.5 py-1 text-[12px] font-medium transition-colors duration-150',
                                activeCategory === ''
                                    ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent)]'
                                    : 'border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] hover:bg-[var(--surface-2)]',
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
                                'shrink-0 rounded-[6px] border px-2.5 py-1 text-[12px] font-medium transition-colors duration-150',
                                activeCategory === cat.id
                                    ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent)]'
                                    : 'border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] hover:bg-[var(--surface-2)]',
                            ]"
                            @click="activeCategory = cat.id"
                        >
                            {{ cat.name }}
                        </button>
                    </div>
                </div>

                <!-- Tight product rows (1px border between rows, 40px optional thumb) -->
                <div class="flex-1 divide-y divide-[var(--border)] overflow-y-auto">
                    <div v-if="!filteredCatalog.length" class="p-6 text-center text-[13px] text-[var(--ink-2)]">
                        Tidak ada barang yang cocok.
                    </div>
                    <button
                        v-for="p in filteredCatalog"
                        :key="p.id"
                        type="button"
                        :disabled="p.stock <= 0"
                        :class="[
                            'flex min-h-[56px] w-full items-center justify-between gap-3 px-3 py-2 text-left transition-colors duration-150',
                            p.stock <= 0
                                ? 'opacity-50'
                                : cartQtyMap[p.id]
                                    ? 'bg-[var(--accent-soft)]'
                                    : 'hover:bg-[var(--surface-2)]',
                        ]"
                        @click="addOrIncrement(p)"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <img
                                v-if="p.photo_url && !failedImages[p.id]"
                                :src="p.photo_url"
                                :alt="p.name"
                                class="h-10 w-10 shrink-0 rounded-[6px] border border-[var(--border)] object-cover"
                                @error="failedImages[p.id] = true"
                            />
                            <div class="min-w-0">
                                <p class="truncate text-[14px] font-medium text-[var(--ink)]">
                                    {{ p.name }}
                                    <span
                                        v-if="cartQtyMap[p.id]"
                                        class="ml-1.5 inline-flex rounded-full bg-[var(--accent)] px-1.5 py-0.5 font-mono text-[11px] font-medium text-white"
                                    >
                                        {{ cartQtyMap[p.id] }}
                                    </span>
                                </p>
                                <p class="sku-code">{{ p.code }} · {{ p.category }}</p>
                            </div>
                        </div>

                        <div class="shrink-0 text-right">
                            <p class="num text-[14px] font-semibold text-[var(--ink)]">{{ formatRupiah(p.selling_price) }}</p>
                            <p
                                :class="[
                                    'num text-[12px]',
                                    p.stock <= 0
                                        ? 'text-[var(--danger)]'
                                        : p.stock <= 5
                                            ? 'text-[var(--warn)]'
                                            : 'text-[var(--ink-3)]',
                                ]"
                            >
                                {{ p.stock <= 0 ? 'Habis' : `${formatNumber(p.stock)} ${p.unit}` }}
                            </p>
                        </div>
                    </button>
                </div>
            </section>

            <!-- RIGHT: Cart Table & Payment -->
            <section class="surface-card flex flex-col overflow-hidden lg:col-span-5">
                <div class="flex items-center justify-between border-b border-[var(--border)] px-4 py-3">
                    <div>
                        <h2 class="text-[15px] font-semibold text-[var(--ink)]">Keranjang</h2>
                        <p class="font-mono text-[12px] text-[var(--ink-3)]">
                            {{ form.items.length }} jenis · {{ formatNumber(totalUnits) }} item
                        </p>
                    </div>
                    <button v-if="form.items.length" type="button" class="btn-ghost-danger-sm" @click="clearCart">
                        Kosongkan
                    </button>
                </div>

                <InputError :message="form.errors.items" class="px-4 pt-2" />

                <!-- Simple cart table -->
                <div class="flex-1 overflow-y-auto">
                    <div v-if="!form.items.length" class="p-6 text-center text-[13px] text-[var(--ink-2)]">
                        Keranjang kosong. Pilih barang di sebelah kiri.
                    </div>
                    <table v-else class="w-full border-collapse text-[13px]">
                        <thead class="sticky top-0 bg-[var(--surface-2)] text-[12px] text-[var(--ink-2)]">
                            <tr class="border-b border-[var(--border)]">
                                <th class="px-3 py-2 text-left font-medium">Barang</th>
                                <th class="px-2 py-2 text-center font-medium">Jml</th>
                                <th class="px-3 py-2 text-right font-medium">Subtotal</th>
                                <th class="w-8 px-1 py-2" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border)]">
                            <tr v-for="(line, i) in form.items" :key="line.product_id">
                                <td class="px-3 py-2">
                                    <p class="font-medium text-[var(--ink)]">{{ line.name }}</p>
                                    <p class="sku-code">{{ formatRupiah(line.price) }}/{{ line.unit }}</p>
                                    <p v-if="qty(line) > line.stock" class="text-[11px] text-[var(--danger)]">
                                        Stok hanya {{ formatNumber(line.stock) }}
                                    </p>
                                    <p v-for="err in lineErrors(i)" :key="err" class="text-[11px] text-[var(--danger)]">{{ err }}</p>
                                </td>
                                <td class="px-2 py-2 text-center">
                                    <div class="inline-flex items-center rounded-[6px] border border-[var(--border-strong)] bg-[var(--surface)]">
                                        <button
                                            type="button"
                                            :disabled="qty(line) <= 1"
                                            class="flex h-8 w-8 items-center justify-center text-[15px] font-medium text-[var(--ink)] hover:bg-[var(--surface-2)] disabled:opacity-40"
                                            aria-label="Kurangi jumlah"
                                            @click="decrementQty(line)"
                                        >
                                            -
                                        </button>
                                        <input
                                            v-model.number="line.quantity"
                                            type="number"
                                            min="1"
                                            :max="line.stock"
                                            class="num h-8 w-11 border-x border-y-0 border-[var(--border)] p-0 text-center text-[13px] font-medium focus:ring-0"
                                            aria-label="Jumlah barang"
                                        />
                                        <button
                                            type="button"
                                            :disabled="qty(line) >= line.stock"
                                            class="flex h-8 w-8 items-center justify-center text-[15px] font-medium text-[var(--ink)] hover:bg-[var(--surface-2)] disabled:opacity-40"
                                            aria-label="Tambah jumlah"
                                            @click="incrementQty(line)"
                                        >
                                            +
                                        </button>
                                    </div>
                                </td>
                                <td class="num px-3 py-2 font-medium text-[var(--ink)]">
                                    {{ formatRupiah(subtotal(line)) }}
                                </td>
                                <td class="px-1 py-2 text-center">
                                    <button
                                        type="button"
                                        class="btn-ghost-danger-sm px-1.5"
                                        aria-label="Hapus item"
                                        @click="removeLine(i)"
                                    >
                                        ×
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Compact Cart Summary & Lanjut Pembayaran CTA -->
                <div class="space-y-3 border-t border-[var(--border)] bg-[var(--surface-2)] p-4">
                    <div class="flex items-baseline justify-between">
                        <div>
                            <span class="text-[13px] font-medium text-[var(--ink-2)]">Total Belanja</span>
                            <p v-if="discount > 0" class="text-[11px] text-[var(--ok)]">
                                Termasuk diskon {{ formatRupiah(discount) }}
                            </p>
                        </div>
                        <span class="num text-[24px] font-semibold text-[var(--ink)]">{{ formatRupiah(total) }}</span>
                    </div>

                    <button
                        type="button"
                        :disabled="form.items.length === 0 || invalidQty"
                        class="btn-primary min-h-[44px] w-full text-[15px]"
                        @click="showPaymentModal = true"
                    >
                        Lanjut Pembayaran
                    </button>
                </div>
            </section>
        </form>

        <!-- Payment Modal (Tunai / QRIS) -->
        <Modal :show="showPaymentModal" max-width="md" @close="showPaymentModal = false">
            <div class="bg-[var(--surface)] text-[var(--ink)]">
                <div class="flex items-center justify-between border-b border-[var(--border)] px-5 py-3.5">
                    <div>
                        <h3 class="text-[16px] font-semibold text-[var(--ink)]">Pembayaran</h3>
                        <p class="font-mono text-[12px] text-[var(--ink-3)]">
                            {{ form.items.length }} jenis · {{ formatNumber(totalUnits) }} item
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-[6px] p-1.5 text-[var(--ink-3)] hover:bg-[var(--surface-2)] hover:text-[var(--ink)]"
                        aria-label="Tutup pembayaran"
                        @click="showPaymentModal = false"
                    >
                        ✕
                    </button>
                </div>

                <div class="space-y-4 p-5">
                    <div
                        class="grid gap-2.5"
                        :class="methods.length <= 2 ? 'grid-cols-2' : methods.length === 3 ? 'grid-cols-3' : 'grid-cols-2 sm:grid-cols-4'"
                    >
                        <button
                            v-for="m in methods"
                            :key="m.value"
                            type="button"
                            :class="[
                                'flex h-11 items-center justify-center gap-2 rounded-[var(--radius-control)] border text-[14px] font-semibold transition-colors duration-150',
                                form.payment_method === m.value
                                    ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent)]'
                                    : 'border-[var(--border-strong)] bg-[var(--surface)] text-[var(--ink-2)] hover:text-[var(--ink)]',
                            ]"
                            @click="form.payment_method = m.value"
                        >
                            <span>{{ m.label }}</span>
                        </button>
                    </div>

                    <div v-if="canGiveDiscount" class="flex items-center justify-between gap-3">
                        <label for="discount_amount" class="text-[13px] font-medium text-[var(--ink-2)]">Diskon (Rp)</label>
                        <input
                            id="discount_amount"
                            v-model="form.discount_amount"
                            type="number"
                            min="0"
                            :max="grossTotal"
                            step="500"
                            placeholder="0"
                            class="field-input num h-9 w-36 text-sm"
                        />
                    </div>
                    <div v-else class="flex items-center justify-between text-[12px] text-[var(--ink-3)]">
                        <span>Diskon (Rp)</span>
                        <span>Dikunci oleh Pemilik</span>
                    </div>

                    <div class="rounded-[var(--radius-card)] border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3">
                        <div v-if="discount > 0" class="mb-1 flex items-baseline justify-between text-[12px] text-[var(--ink-2)]">
                            <span>Subtotal sebelum diskon</span>
                            <span class="num">{{ formatRupiah(grossTotal) }}</span>
                        </div>
                        <div class="flex items-baseline justify-between">
                            <span class="text-[13px] font-medium text-[var(--ink-2)]">Total Tagihan</span>
                            <span class="num text-[26px] font-semibold text-[var(--ink)]">{{ formatRupiah(total) }}</span>
                        </div>
                    </div>

                    <template v-if="isCash">
                        <div>
                            <label for="amount_paid" class="field-label">Uang diterima</label>
                            <input
                                id="amount_paid"
                                v-model="form.amount_paid"
                                type="number"
                                min="0"
                                step="500"
                                placeholder="Masukkan nominal"
                                class="field-input num block w-full text-left text-[15px]"
                            />
                            <InputError :message="form.errors.amount_paid" class="mt-1" />
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :disabled="total <= 0"
                                class="rounded-[var(--radius-control)] border border-[var(--border-strong)] bg-[var(--surface)] px-3 py-1.5 text-[12px] font-medium text-[var(--ink)] hover:bg-[var(--surface-2)] disabled:opacity-40"
                                @click="form.amount_paid = total"
                            >
                                Uang pas
                            </button>
                            <button
                                v-for="amt in quickAmounts"
                                :key="amt"
                                type="button"
                                class="rounded-[var(--radius-control)] border border-[var(--border-strong)] bg-[var(--surface)] px-3 py-1.5 font-mono text-[12px] text-[var(--ink-2)] hover:text-[var(--ink)]"
                                @click="form.amount_paid = amt"
                            >
                                {{ formatRupiah(amt) }}
                            </button>
                        </div>

                        <div class="flex items-center justify-between rounded-[var(--radius-control)] border border-[var(--border)] bg-[var(--surface-2)] px-3.5 py-2.5 text-[14px] font-medium">
                            <template v-if="!hasPaidInput">
                                <span class="text-[var(--ink-2)]">Status</span>
                                <span class="text-[var(--ink-3)]">Masukkan uang diterima</span>
                            </template>
                            <template v-else-if="insufficient">
                                <span class="text-[var(--danger)]">Kurang</span>
                                <span class="num text-[var(--danger)]">{{ formatRupiah(total - paid) }}</span>
                            </template>
                            <template v-else>
                                <span class="text-[var(--ok)]">Kembalian</span>
                                <span class="num text-[16px] font-semibold text-[var(--ok)]">{{ formatRupiah(change) }}</span>
                            </template>
                        </div>
                    </template>

                    <!-- Dynamic QRIS Panel (auto-filled amount, no manual input) -->
                    <div
                        v-else-if="isQris"
                        class="rounded-[var(--radius-card)] border border-[var(--border)] bg-[var(--surface-2)] p-4"
                    >
                        <div v-if="total > 0" class="flex items-center gap-4">
                            <QrisCode
                                :amount="total"
                                :merchant-name="site.store_name || site.app_name || 'STOKARA'"
                                :static-qris="site.settings?.qris_static || ''"
                                size-class="h-32 w-32 shrink-0"
                            />
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="rounded-[4px] bg-[var(--accent-soft)] px-1.5 py-0.5 text-[11px] font-semibold text-[var(--accent)]">
                                        {{ qrisStatus.valid ? 'QRIS Merchant' : 'QRIS Simulasi' }}
                                    </span>
                                    <span class="text-[11px] text-[var(--ink-3)]">Nominal otomatis</span>
                                </div>
                                <p v-if="!qrisStatus.valid" class="text-[11px] leading-snug text-amber-700">
                                    {{ qrisStatus.reason === 'empty'
                                        ? 'QRIS Merchant belum diisi di Pengaturan (masih mode simulasi).'
                                        : 'Format QRIS di Pengaturan tidak valid (harus teks QRIS Statis 000201...).' }}
                                </p>
                                <p class="truncate text-[14px] font-semibold text-[var(--ink)]">
                                    {{ site.store_name || site.app_name || 'STOKARA' }}
                                </p>
                                <p class="text-[12px] leading-snug text-[var(--ink-2)]">
                                    Nominal <strong class="num text-[var(--ink)]">{{ formatRupiah(total) }}</strong> otomatis terisi saat pelanggan scan.
                                </p>
                                <button
                                    type="button"
                                    class="btn-secondary px-2.5 py-1 text-[12px]"
                                    @click="showQrisModal = true"
                                >
                                    Perbesar QR untuk pelanggan
                                </button>
                            </div>
                        </div>
                        <p v-else class="py-2 text-center text-[12px] text-[var(--ink-3)]">
                            Pilih barang di sebelah kiri. Kode QRIS beserta nominal otomatis muncul di sini.
                        </p>
                    </div>

                    <!-- Bank Transfer Panel -->
                    <div
                        v-else-if="isTransfer"
                        class="space-y-2.5 rounded-[var(--radius-card)] border border-[var(--border)] bg-[var(--surface-2)] p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span class="rounded-[4px] bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
                                Transfer Bank
                            </span>
                            <span class="text-[11px] text-[var(--ink-3)]">Verifikasi manual kasir</span>
                        </div>
                        <div v-if="site.settings?.bank_account_number" class="space-y-1 text-[13px]">
                            <p class="font-semibold text-[var(--ink)]">
                                {{ site.settings?.bank_name || 'Bank Toko' }}
                            </p>
                            <p class="font-mono text-[16px] font-bold tracking-wide text-[var(--accent)]">
                                {{ site.settings.bank_account_number }}
                            </p>
                            <p v-if="site.settings?.bank_account_name" class="text-[12px] text-[var(--ink-2)]">
                                a.n. <strong>{{ site.settings.bank_account_name }}</strong>
                            </p>
                        </div>
                        <p v-else class="text-[12px] text-amber-700">
                            Nomor rekening belum diisi di Pengaturan. Tetap bisa konfirmasi setelah cek bukti transfer.
                        </p>
                        <p class="text-[12px] leading-snug text-[var(--ink-2)]">
                            Minta pembeli transfer sesuai total <strong class="num text-[var(--ink)]">{{ formatRupiah(total) }}</strong>, cek mutasi/bukti masuk, lalu tekan Konfirmasi.
                        </p>
                    </div>

                    <!-- Debit / EDC Panel -->
                    <div
                        v-else-if="isEdc"
                        class="space-y-2 rounded-[var(--radius-card)] border border-[var(--border)] bg-[var(--surface-2)] p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span class="rounded-[4px] bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700">
                                Kartu Debit / EDC
                            </span>
                            <span class="text-[11px] text-[var(--ink-3)]">Mesin EDC fisik</span>
                        </div>
                        <p class="text-[12px] leading-snug text-[var(--ink-2)]">
                            Gesek atau tap kartu pembeli di mesin EDC sebesar <strong class="num text-[var(--ink)]">{{ formatRupiah(total) }}</strong>. Setelah struk EDC keluar <strong>Approved</strong>, tekan Konfirmasi.
                        </p>
                    </div>

                    <input
                        v-model="form.notes"
                        type="text"
                        placeholder="Catatan (opsional, mis. nama pengirim / 4 digit kartu)"
                        class="field-input block w-full text-[13px]"
                    />

                    <div class="flex gap-2.5 pt-1">
                        <button
                            type="button"
                            class="btn-secondary min-h-[44px] px-4 text-[14px]"
                            @click="showPaymentModal = false"
                        >
                            Kembali
                        </button>
                        <button
                            type="button"
                            :disabled="!canSubmit"
                            class="btn-primary min-h-[44px] flex-1 text-[15px]"
                            @click="submit"
                        >
                            <template v-if="form.processing">Memproses...</template>
                            <template v-else-if="isCash">Bayar Tunai {{ formatRupiah(total) }}</template>
                            <template v-else>Konfirmasi {{ activeMethodLabel }} {{ formatRupiah(total) }}</template>
                        </button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Customer-Facing Enlarged QRIS Modal -->
        <Modal :show="showQrisModal" max-width="sm" @close="showQrisModal = false">
            <div class="bg-[var(--surface)] p-6 text-center text-[var(--ink)]">
                <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-[var(--accent)]">
                    Pembayaran QRIS Dinamis
                </p>
                <h3 class="mt-1 text-[18px] font-semibold text-[var(--ink)]">
                    {{ site.store_name || site.app_name || 'STOKARA' }}
                </h3>
                <p class="mt-0.5 text-[12px] text-[var(--ink-2)]">
                    {{ form.items.length }} jenis barang · {{ formatNumber(totalUnits) }} item
                </p>

                <div class="my-5 flex justify-center">
                    <QrisCode
                        v-if="total > 0"
                        :amount="total"
                        :merchant-name="site.store_name || site.app_name || 'STOKARA'"
                        :static-qris="site.settings?.qris_static || ''"
                        size-class="h-60 w-60"
                    />
                </div>

                <div class="rounded-[var(--radius-control)] border border-[var(--border)] bg-[var(--surface-2)] px-4 py-3">
                    <p class="text-[12px] text-[var(--ink-2)]">Total Tagihan (Otomatis)</p>
                    <p class="num mt-0.5 text-[26px] font-semibold text-[var(--ink)]">{{ formatRupiah(total) }}</p>
                </div>

                <p class="mt-3 text-[12px] text-[var(--ink-3)]">
                    Minta pelanggan scan QR di atas dengan GoPay, OVO, DANA, ShopeePay, atau Mobile Banking.
                </p>

                <div class="mt-5 flex flex-col gap-2 sm:flex-row">
                    <button
                        type="button"
                        class="btn-secondary flex-1 justify-center"
                        @click="showQrisModal = false"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        :disabled="!canSubmit"
                        class="btn-primary flex-1 justify-center"
                        @click="submit"
                    >
                        {{ form.processing ? 'Memproses...' : 'Sudah Dibayar' }}
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
