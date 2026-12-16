<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import { formatNumber } from '@/utils/format';

const props = defineProps({
    products: Array,
    history: Array,
});

const search = ref('');
const actualStocks = reactive({});

function syncFromProps() {
    for (const p of props.products) {
        actualStocks[p.id] = p.stock;
    }
}
syncFromProps();
watch(() => props.products, syncFromProps, { deep: true });

const filteredProducts = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) {
        return props.products;
    }
    return props.products.filter(
        (p) =>
            p.name.toLowerCase().includes(q) ||
            p.code.toLowerCase().includes(q) ||
            p.category.toLowerCase().includes(q),
    );
});

const changedItems = computed(() =>
    props.products
        .map((p) => {
            const raw = actualStocks[p.id];
            const actual = raw === '' || raw === null || raw === undefined ? p.stock : Math.max(0, Number(raw) || 0);
            return {
                product_id: p.id,
                name: p.name,
                system_stock: p.stock,
                actual_stock: actual,
                diff: actual - p.stock,
            };
        })
        .filter((item) => item.diff !== 0),
);

const form = useForm({
    notes: '',
    items: [],
});

function diffFor(p) {
    const raw = actualStocks[p.id];
    if (raw === '' || raw === null || raw === undefined) {
        return 0;
    }
    return (Number(raw) || 0) - p.stock;
}

function resetAll() {
    syncFromProps();
    form.clearErrors();
}

function submit() {
    form.transform(() => ({
        notes: form.notes,
        items: changedItems.value.map((i) => ({
            product_id: i.product_id,
            actual_stock: i.actual_stock,
        })),
    })).post(route('stock-opnames.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.notes = '';
        },
    });
}
</script>

<template>
    <Head title="Stock Opname" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Stock Opname</h1>
        </template>

        <div class="space-y-6">
            <form class="space-y-4" @submit.prevent="submit">
                <div class="surface-card flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row">
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Cari nama, kode, atau kategori..."
                            class="field-input w-full sm:max-w-xs"
                        />
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="Catatan opname (opsional)"
                            class="field-input w-full sm:max-w-sm"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-[12px] text-[var(--ink-2)]">
                            {{ changedItems.length }} barang berubah
                        </span>
                        <button v-if="changedItems.length" type="button" class="btn-secondary" @click="resetAll">
                            Reset
                        </button>
                        <button type="submit" :disabled="!changedItems.length || form.processing" class="btn-primary">
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Penyesuaian' }}
                        </button>
                    </div>
                </div>

                <InputError :message="form.errors.items" />

                <div class="data-table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="hidden sm:table-cell">Kategori</th>
                                <th class="text-right">Stok sistem</th>
                                <th class="w-40 text-right">Stok fisik</th>
                                <th class="text-right">Selisih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!filteredProducts.length">
                                <td colspan="5" class="py-10 text-center text-[var(--ink-2)]">
                                    Tidak ada barang yang cocok.
                                </td>
                            </tr>
                            <tr
                                v-for="p in filteredProducts"
                                :key="p.id"
                                :class="diffFor(p) !== 0 ? 'bg-[var(--warn-soft)]/40' : ''"
                            >
                                <td>
                                    <p class="font-medium text-[var(--ink)]">{{ p.name }}</p>
                                    <p class="sku-code">{{ p.code }}</p>
                                </td>
                                <td class="hidden text-[var(--ink-2)] sm:table-cell">{{ p.category }}</td>
                                <td class="num font-medium">
                                    {{ formatNumber(p.stock) }}
                                    <span class="font-sans text-[12px] text-[var(--ink-3)]">{{ p.unit }}</span>
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <input
                                            v-model.number="actualStocks[p.id]"
                                            type="number"
                                            min="0"
                                            class="field-input num w-24"
                                            :aria-label="`Stok fisik ${p.name}`"
                                        />
                                        <span class="text-[12px] text-[var(--ink-3)]">{{ p.unit }}</span>
                                    </div>
                                </td>
                                <td class="num">
                                    <span v-if="diffFor(p) > 0" class="font-medium text-[var(--ok)]">
                                        +{{ formatNumber(diffFor(p)) }} {{ p.unit }}
                                    </span>
                                    <span v-else-if="diffFor(p) < 0" class="font-medium text-[var(--danger)]">
                                        {{ formatNumber(diffFor(p)) }} {{ p.unit }}
                                    </span>
                                    <span v-else class="font-sans text-[12px] text-[var(--ink-3)]">Sesuai</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </form>

            <section class="space-y-3">
                <h2 class="text-[15px] font-semibold text-[var(--ink)]">Riwayat penyesuaian terakhir</h2>
                <div class="data-table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Barang</th>
                                <th class="text-right">Sebelum → Sesudah</th>
                                <th class="text-right">Selisih</th>
                                <th class="hidden md:table-cell">Petugas</th>
                                <th class="hidden lg:table-cell">Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!history.length">
                                <td colspan="6" class="py-8 text-center text-[var(--ink-2)]">
                                    Belum ada riwayat penyesuaian stok.
                                </td>
                            </tr>
                            <tr v-for="h in history" :key="h.id">
                                <td class="whitespace-nowrap font-mono text-[12px] text-[var(--ink-3)]">{{ h.time }}</td>
                                <td>
                                    <p class="font-medium text-[var(--ink)]">{{ h.product }}</p>
                                    <p v-if="h.code" class="sku-code">{{ h.code }}</p>
                                </td>
                                <td class="num whitespace-nowrap">
                                    {{ formatNumber(h.before) }} → {{ formatNumber(h.after) }} {{ h.unit }}
                                </td>
                                <td class="num font-medium" :class="h.change > 0 ? 'text-[var(--ok)]' : 'text-[var(--danger)]'">
                                    {{ h.change > 0 ? `+${formatNumber(h.change)}` : formatNumber(h.change) }}
                                </td>
                                <td class="hidden text-[var(--ink-2)] md:table-cell">{{ h.user ?? '-' }}</td>
                                <td class="hidden text-[13px] text-[var(--ink-2)] lg:table-cell">{{ h.notes ?? '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
