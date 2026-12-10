<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BackButton from '@/Components/BackButton.vue';
import { formatNumber, formatRupiah } from '@/utils/format';

defineProps({ sale: Object, store: Object });

const logoFailed = ref(false);
const printReceipt = () => window.print();
</script>

<template>
    <Head :title="sale.invoice_number" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-2">
                <h2 class="text-lg font-bold tracking-tight text-slate-900">Detail Penjualan</h2>
                <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-700/10">
                    Struk
                </span>
            </div>
        </template>

        <div class="mx-auto max-w-2xl space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
                <BackButton :href="route('sales.index')" label="Kembali ke Penjualan" />
                <div class="flex items-center gap-2.5">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 active:scale-[0.98]"
                        @click="printReceipt"
                    >
                        <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z" />
                        </svg>
                        Cetak Struk
                    </button>
                    <Link
                        :href="route('sales.create')"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-700 to-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-blue-500/20 transition hover:from-blue-800 hover:to-indigo-800 active:scale-[0.98]"
                    >
                        + Transaksi Baru
                    </Link>
                </div>
            </div>

            <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs sm:p-8 print:border-0 print:p-0 print:shadow-none">
                <div class="border-b border-dashed border-slate-200 pb-5 text-center">
                    <div
                        v-if="store.logo_url && !logoFailed"
                        class="mx-auto mb-2.5 flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl border border-slate-100 bg-slate-50 p-1"
                    >
                        <img
                            :src="store.logo_url"
                            :alt="store.name"
                            class="h-full w-full object-contain"
                            @error="logoFailed = true"
                        />
                    </div>
                    <h3 class="text-lg font-bold text-slate-900">{{ store.name || store.app_name }}</h3>
                    <p v-if="store.address" class="mt-0.5 text-xs text-slate-500">{{ store.address }}</p>
                    <p v-if="store.phone" class="text-xs text-slate-500">Telp/WA: {{ store.phone }}</p>
                    <p class="mt-2 inline-block rounded-lg bg-slate-100 px-2.5 py-0.5 font-mono text-xs font-semibold text-slate-700 print:bg-transparent">
                        {{ sale.invoice_number }}
                    </p>
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-1.5 border-b border-dashed border-slate-200 py-4 text-sm">
                    <dt class="text-slate-500">Waktu</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.sold_at }}</dd>
                    <dt class="text-slate-500">Kasir</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.cashier ?? '—' }}</dd>
                    <dt class="text-slate-500">Pembayaran</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.payment }}</dd>
                    <template v-if="sale.notes">
                        <dt class="text-slate-500">Catatan</dt>
                        <dd class="text-right font-medium text-slate-800">{{ sale.notes }}</dd>
                    </template>
                </dl>

                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="py-3 pr-2">Barang</th>
                            <th class="py-3 pr-2 text-right">Jml</th>
                            <th class="py-3 pr-2 text-right">Harga</th>
                            <th class="py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="d in sale.details" :key="d.id" class="align-top">
                            <td class="py-2.5 pr-2">
                                <Link
                                    v-if="!d.product_deleted"
                                    :href="route('products.show', d.product_id)"
                                    class="font-semibold text-slate-800 hover:text-blue-700 print:no-underline"
                                >
                                    {{ d.product }}
                                </Link>
                                <span v-else class="font-medium text-slate-400">{{ d.product }} (dihapus)</span>
                            </td>
                            <td class="py-2.5 pr-2 text-right text-slate-700">{{ formatNumber(d.quantity) }} {{ d.unit }}</td>
                            <td class="py-2.5 pr-2 text-right text-slate-700">{{ formatRupiah(d.unit_price) }}</td>
                            <td class="py-2.5 text-right font-semibold text-slate-900">{{ formatRupiah(d.subtotal) }}</td>
                        </tr>
                    </tbody>
                </table>

                <dl class="mt-4 space-y-1.5 border-t border-dashed border-slate-200 pt-4 text-sm">
                    <div class="flex justify-between text-base font-bold text-blue-700">
                        <dt>Total</dt>
                        <dd>{{ formatRupiah(sale.total_amount) }}</dd>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <dt>{{ sale.payment }}</dt>
                        <dd class="font-semibold text-slate-800">{{ formatRupiah(sale.amount_paid) }}</dd>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <dt>Kembalian</dt>
                        <dd class="font-semibold text-emerald-700">{{ formatRupiah(sale.change_amount) }}</dd>
                    </div>
                </dl>

                <p class="mt-6 border-t border-dashed border-slate-200 pt-4 text-center text-xs text-slate-500">
                    {{ store.receipt_footer || 'Terima kasih atas kunjungan Anda.' }}
                </p>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
