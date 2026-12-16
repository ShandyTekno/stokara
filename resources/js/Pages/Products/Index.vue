<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StockBadge from '@/Components/StockBadge.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { formatNumber, formatRupiah } from '@/utils/format';

const props = defineProps({
    products: Object,
    categories: Array,
    filters: Object,
    can: Object,
});

const search = ref(props.filters.search ?? '');
const category = ref(props.filters.category ?? '');
const perPage = ref(props.filters.per_page ?? 10);
const failedImages = ref({});
let timer = null;

watch([search, category, perPage], () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get(
            route('products.index'),
            {
                search: search.value || undefined,
                category: category.value || undefined,
                per_page: perPage.value !== 10 ? perPage.value : undefined,
            },
            { preserveState: true, replace: true },
        );
    }, 300);
});
onBeforeUnmount(() => clearTimeout(timer));

const deleting = ref(null);
const processing = ref(false);

function confirmDelete() {
    router.delete(route('products.destroy', deleting.value.id), {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => {
            processing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Data Barang" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Data Barang</h1>
        </template>

        <div class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-1 flex-wrap items-center gap-2">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari nama atau kode barang..."
                        class="field-input w-full sm:max-w-xs"
                    />
                    <select v-model="category" class="field-input w-full sm:w-56">
                        <option value="">Semua kategori</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <select v-model="perPage" class="field-input w-full sm:w-28" aria-label="Jumlah baris per halaman">
                        <option :value="10">10 / hal</option>
                        <option :value="25">25 / hal</option>
                        <option :value="50">50 / hal</option>
                        <option :value="100">100 / hal</option>
                    </select>
                </div>
                <Link v-if="can.manage" :href="route('products.create')" class="btn-primary shrink-0">
                    Tambah Barang
                </Link>
            </div>

            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="hidden sm:table-cell">Kategori</th>
                            <th class="text-right">Stok</th>
                            <th>Status</th>
                            <th class="text-right">Harga jual</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!products.data.length">
                            <td colspan="6" class="py-10 text-center text-[var(--ink-2)]">
                                {{ filters.search || filters.category ? 'Tidak ada barang yang cocok dengan filter.' : 'Belum ada data barang.' }}
                            </td>
                        </tr>
                        <template v-for="(p, index) in products.data" :key="p.id">
                            <tr
                                v-if="!category && (index === 0 || p.category !== products.data[index - 1].category)"
                                class="bg-[var(--surface-2)]"
                            >
                                <td colspan="6" class="py-2 text-[12px] font-semibold text-[var(--ink-2)]">
                                    {{ p.category || 'Tanpa Kategori' }}
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <img
                                            v-if="p.photo_url && !failedImages[p.id]"
                                            :src="p.photo_url"
                                            :alt="p.name"
                                            class="h-10 w-10 shrink-0 rounded-[6px] border border-[var(--border)] object-cover"
                                            @error="failedImages[p.id] = true"
                                        />
                                        <div class="min-w-0">
                                            <Link
                                                :href="route('products.show', p.id)"
                                                class="block truncate font-medium text-[var(--ink)] hover:text-[var(--accent)]"
                                            >
                                                {{ p.name }}
                                            </Link>
                                            <p class="sku-code">{{ p.code }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden text-[var(--ink-2)] sm:table-cell">
                                    {{ p.category ?? '-' }}
                                </td>
                                <td class="num font-medium">
                                    {{ formatNumber(p.stock) }}
                                    <span class="font-sans text-[12px] font-normal text-[var(--ink-3)]">{{ p.unit }}</span>
                                </td>
                                <td><StockBadge :status="p.status" /></td>
                                <td class="num font-medium">{{ formatRupiah(p.selling_price) }}</td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <Link :href="route('products.show', p.id)" class="btn-ghost-sm">Detail</Link>
                                        <template v-if="can.manage">
                                            <Link :href="route('products.edit', p.id)" class="btn-ghost-sm">Ubah</Link>
                                            <button type="button" class="btn-ghost-danger-sm" @click="deleting = p">
                                                Hapus
                                            </button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <Pagination :links="products.links" :from="products.from ?? 0" :to="products.to ?? 0" :total="products.total" />
        </div>

        <ConfirmModal
            :show="!!deleting"
            title="Hapus barang?"
            :message="deleting ? `Barang “${deleting.name}” akan dihapus. Riwayat transaksinya tetap tersimpan.` : ''"
            :processing="processing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AuthenticatedLayout>
</template>
