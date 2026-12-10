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
            <div class="flex items-center gap-2">
                <h2 class="text-lg font-bold tracking-tight text-slate-900">Stock Opname</h2>
                <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-700/10">
                    Penyesuaian Fisik
                </span>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Summary & Action Form -->
            <form class="space-y-4" @submit.prevent="submit">
                <div class="flex flex-col gap-3 rounded-2xl border border-slate-100 bg-white p-5 shadow-xs lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-3 sm:flex-row">
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Cari nama, kode, atau kategori barang…"
                            class="w-full rounded-xl border-slate-300 text-sm shadow-xs focus:border-blue-600 focus:ring-blue-600 sm:max-w-xs"
                        />
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="Catatan opname (opsional, misal: Cek gudang mingguan)"
                            class="w-full rounded-xl border-slate-300 text-sm shadow-xs focus:border-blue-600 focus:ring-blue-600 sm:max-w-sm"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <span
                            :class="[
                                'rounded-xl px-3 py-2 text-xs font-semibold',
                                changedItems.length
                                    ? 'bg-amber-50 text-amber-800 ring-1 ring-amber-200'
                                    : 'bg-slate-100 text-slate-500',
                            ]"
                        >
                            {{ changedItems.length }} barang berubah
                        </span>
                        <button
                            v-if="changedItems.length"
                            type="button"
                            class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                            @click="resetAll"
                        >
                            Reset
                        </button>
                        <button
                            type="submit"
                            :disabled="!changedItems.length || form.processing"
                            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-blue-700 to-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-blue-500/20 transition hover:from-blue-800 hover:to-indigo-800 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ form.processing ? 'Menyimpan…' : 'Simpan Penyesuaian' }}
                        </button>
                    </div>
                </div>

                <InputError :message="form.errors.items" />

                <!-- Worksheet Table -->
                <div class="overflow-x-auto rounded-2xl border border-slate-100 bg-white shadow-xs">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-slate-100 bg-slate-50/80 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3.5">Barang</th>
                                <th class="px-5 py-3.5">Kategori</th>
                                <th class="px-5 py-3.5 text-right">Stok Sistem</th>
                                <th class="w-40 px-5 py-3.5 text-right">Stok Fisik</th>
                                <th class="px-5 py-3.5 text-right">Selisih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="!filteredProducts.length">
                                <td colspan="5" class="px-5 py-10 text-center text-slate-400">
                                    Tidak ada barang yang cocok.
                                </td>
                            </tr>
                            <tr
                                v-for="p in filteredProducts"
                                :key="p.id"
                                :class="[
                                    'transition-colors',
                                    diffFor(p) !== 0 ? 'bg-amber-50/40' : 'hover:bg-slate-50/70',
                                ]"
                            >
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-slate-800">{{ p.name }}</p>
                                    <p class="font-mono text-xs text-slate-400">{{ p.code }}</p>
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                                        {{ p.category }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-slate-700">
                                    {{ formatNumber(p.stock) }}
                                    <span class="text-xs font-normal text-slate-400">{{ p.unit }}</span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <input
                                            v-model.number="actualStocks[p.id]"
                                            type="number"
                                            min="0"
                                            class="w-24 rounded-xl border-slate-300 py-1.5 text-right text-sm font-semibold shadow-xs focus:border-blue-600 focus:ring-blue-600"
                                        />
                                        <span class="text-xs text-slate-400">{{ p.unit }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <span
                                        v-if="diffFor(p) > 0"
                                        class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-700 ring-1 ring-emerald-200"
                                    >
                                        +{{ formatNumber(diffFor(p)) }} {{ p.unit }}
                                    </span>
                                    <span
                                        v-else-if="diffFor(p) < 0"
                                        class="inline-flex rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-bold text-rose-700 ring-1 ring-rose-200"
                                    >
                                        {{ formatNumber(diffFor(p)) }} {{ p.unit }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400">Sesuai</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </form>

            <!-- Recent Opname History -->
            <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                <div class="mb-4">
                    <h3 class="font-bold text-slate-900">Riwayat Penyesuaian Terakhir</h3>
                    <p class="text-xs text-slate-500">Catatan audit perubahan stok hasil Stock Opname.</p>
                </div>

                <div v-if="!history.length" class="py-8 text-center text-sm text-slate-400">
                    Belum ada riwayat penyesuaian stok.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-slate-100 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="py-2.5 pr-4">Waktu</th>
                                <th class="py-2.5 pr-4">Barang</th>
                                <th class="py-2.5 pr-4 text-right">Sebelum → Sesudah</th>
                                <th class="py-2.5 pr-4 text-right">Selisih</th>
                                <th class="py-2.5 pr-4">Petugas</th>
                                <th class="py-2.5">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="h in history" :key="h.id" class="hover:bg-slate-50/70">
                                <td class="whitespace-nowrap py-2.5 pr-4 text-xs text-slate-500">{{ h.time }}</td>
                                <td class="py-2.5 pr-4 font-semibold text-slate-800">
                                    {{ h.product }}
                                    <span v-if="h.code" class="ml-1 font-mono text-xs font-normal text-slate-400">{{ h.code }}</span>
                                </td>
                                <td class="whitespace-nowrap py-2.5 pr-4 text-right text-slate-700">
                                    {{ formatNumber(h.before) }} → <strong>{{ formatNumber(h.after) }}</strong>
                                    <span class="text-xs text-slate-400">{{ h.unit }}</span>
                                </td>
                                <td class="whitespace-nowrap py-2.5 pr-4 text-right font-bold" :class="h.change > 0 ? 'text-emerald-600' : 'text-rose-600'">
                                    {{ h.change > 0 ? `+${formatNumber(h.change)}` : formatNumber(h.change) }}
                                </td>
                                <td class="py-2.5 pr-4 text-slate-600">{{ h.user ?? '—' }}</td>
                                <td class="py-2.5 text-xs text-slate-500">{{ h.notes ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
