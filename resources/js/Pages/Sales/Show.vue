<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BackButton from '@/Components/BackButton.vue';
import Modal from '@/Components/Modal.vue';
import { formatNumber, formatRupiah } from '@/utils/format';
import {
    buildEscPosReceipt,
    getConnectedBluetoothName,
    getConnectedUsbName,
    printViaBluetooth,
    printViaUsb,
} from '@/utils/posHardware';

const props = defineProps({ sale: Object, store: Object });

const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const settings = computed(() => page.props.site?.settings ?? {});
const printerConnection = computed(() => settings.value.printer_connection ?? 'browser');
const paperWidth = computed(() => settings.value.printer_paper_width ?? '58mm');
const autoPrint = computed(() => Boolean(settings.value.printer_auto_print ?? false));

const logoFailed = ref(false);
const printing = ref(false);
const printNotice = ref(null);

const showVoidModal = ref(false);
const voidReason = ref('');
const voidError = ref('');
const voidBusy = ref(false);

const directButtonLabel = computed(() => {
    if (printerConnection.value === 'bluetooth') {
        const name = getConnectedBluetoothName();
        return name ? `Cetak Bluetooth (${name})` : 'Cetak Bluetooth (ESC/POS)';
    }
    if (printerConnection.value === 'usb') {
        const name = getConnectedUsbName();
        return name ? `Cetak USB (${name})` : 'Cetak USB (ESC/POS)';
    }
    return 'Cetak Struk';
});

const printBrowser = () => window.print();

async function printDirect() {
    printing.value = true;
    printNotice.value = null;

    try {
        const bytes = buildEscPosReceipt(props.sale, props.store, paperWidth.value);

        if (printerConnection.value === 'bluetooth') {
            await printViaBluetooth(bytes);
            printNotice.value = { type: 'ok', text: `Struk berhasil dicetak ke printer Bluetooth (${paperWidth.value}).` };
        } else if (printerConnection.value === 'usb') {
            await printViaUsb(bytes);
            printNotice.value = { type: 'ok', text: `Struk berhasil dicetak ke printer USB (${paperWidth.value}).` };
        } else {
            printBrowser();
        }
    } catch (error) {
        printNotice.value = {
            type: 'error',
            text: error?.message || 'Gagal mencetak ke perangkat. Anda tetap bisa memakai tombol Cetak Browser.',
        };
    } finally {
        printing.value = false;
    }
}

function submitVoidAction() {
    voidError.value = '';
    if (!isAdmin.value && voidReason.value.trim().length < 3) {
        voidError.value = 'Tuliskan alasan pembatalan minimal 3 karakter.';
        return;
    }

    voidBusy.value = true;
    const targetRoute = isAdmin.value
        ? route('sales.void.approve', props.sale.id)
        : route('sales.void.request', props.sale.id);

    router.post(
        targetRoute,
        { reason: voidReason.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => {
                showVoidModal.value = false;
                voidReason.value = '';
            },
            onError: (errors) => {
                voidError.value = errors.reason || 'Gagal memproses pembatalan.';
            },
            onFinish: () => {
                voidBusy.value = false;
            },
        },
    );
}

function approvePendingVoid() {
    voidBusy.value = true;
    router.post(
        route('sales.void.approve', props.sale.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                voidBusy.value = false;
            },
        },
    );
}

function rejectPendingVoid() {
    voidBusy.value = true;
    router.post(
        route('sales.void.reject', props.sale.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                voidBusy.value = false;
            },
        },
    );
}

onMounted(() => {
    if (autoPrint.value && page.props.flash?.success && printerConnection.value === 'browser') {
        setTimeout(() => window.print(), 350);
    }
});
</script>

<template>
    <Head :title="sale.invoice_number" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Detail Penjualan</h1>
        </template>

        <div class="mx-auto max-w-2xl space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
                <BackButton :href="route('sales.index')" label="Kembali ke Penjualan" />
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="sale.status === 'completed'"
                        type="button"
                        class="btn-danger"
                        @click="showVoidModal = true"
                    >
                        {{ isAdmin ? 'Batalkan / Retur' : 'Ajukan Pembatalan' }}
                    </button>
                    <button
                        type="button"
                        :disabled="printing"
                        class="btn-secondary"
                        @click="printDirect"
                    >
                        {{ printing ? 'Mencetak...' : directButtonLabel }}
                    </button>
                    <button
                        v-if="printerConnection !== 'browser'"
                        type="button"
                        class="btn-secondary"
                        @click="printBrowser"
                    >
                        Cetak Browser
                    </button>
                    <Link :href="route('sales.create')" class="btn-primary">
                        Transaksi Baru
                    </Link>
                </div>
            </div>

            <!-- Void Status & Admin Approval Banner -->
            <div
                v-if="sale.status === 'void_requested'"
                class="flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 print:hidden sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <p class="font-bold">Menunggu Konfirmasi Pembatalan Pemilik Toko</p>
                    <p class="mt-0.5">
                        Diajukan oleh <strong>{{ sale.void_requester || 'Kasir' }}</strong>
                        <span v-if="sale.void_reason"> · Alasan: "{{ sale.void_reason }}"</span>
                    </p>
                </div>
                <div v-if="isAdmin" class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        :disabled="voidBusy"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-50"
                        @click="rejectPendingVoid"
                    >
                        Tolak
                    </button>
                    <button
                        type="button"
                        :disabled="voidBusy"
                        class="rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-700"
                        @click="approvePendingVoid"
                    >
                        Setujui & Kembalikan Stok
                    </button>
                </div>
            </div>

            <div
                v-else-if="sale.status === 'voided'"
                class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 print:hidden"
            >
                <p class="font-bold">Transaksi Dibatalkan / Retur</p>
                <p class="mt-0.5">
                    Disetujui oleh <strong>{{ sale.void_approver || 'Pemilik' }}</strong> ({{ sale.voided_at }})
                    <span v-if="sale.void_reason"> · Alasan: "{{ sale.void_reason }}"</span>. Stok barang sudah dikembalikan ke sistem.
                </p>
            </div>

            <div
                v-if="printNotice"
                class="rounded-xl border px-4 py-2.5 text-xs font-medium print:hidden"
                :class="
                    printNotice.type === 'ok'
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                        : 'border-rose-200 bg-rose-50 text-rose-800'
                "
            >
                {{ printNotice.text }}
            </div>

            <section
                class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs sm:p-8 print:mx-auto print:border-0 print:p-0 print:font-mono print:text-[11px] print:shadow-none"
                :class="paperWidth === '80mm' ? 'print:max-w-[80mm]' : 'print:max-w-[58mm]'"
            >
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
                    <h3 class="text-lg font-bold text-slate-900 print:text-sm">{{ store.name || store.app_name }}</h3>
                    <p v-if="store.address" class="mt-0.5 text-xs text-slate-500 print:text-[10px]">{{ store.address }}</p>
                    <p v-if="store.phone" class="text-xs text-slate-500 print:text-[10px]">Telp/WA: {{ store.phone }}</p>
                    <p class="mt-2 inline-block rounded-lg bg-slate-100 px-2.5 py-0.5 font-mono text-xs font-semibold text-slate-700 print:bg-transparent print:text-[10px]">
                        {{ sale.invoice_number }}
                    </p>
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-1.5 border-b border-dashed border-slate-200 py-4 text-sm print:text-[11px]">
                    <dt class="text-slate-500">Waktu</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.sold_at }}</dd>
                    <dt class="text-slate-500">Kasir</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.cashier ?? '-' }}</dd>
                    <dt class="text-slate-500">Pembayaran</dt>
                    <dd class="text-right font-medium text-slate-800">{{ sale.payment }}</dd>
                    <template v-if="sale.notes">
                        <dt class="text-slate-500">Catatan</dt>
                        <dd class="text-right font-medium text-slate-800">{{ sale.notes }}</dd>
                    </template>
                </dl>

                <table class="min-w-full text-sm print:text-[11px]">
                    <thead class="text-left text-xs font-semibold uppercase tracking-wider text-slate-500 print:text-[10px]">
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

                <dl class="mt-4 space-y-1.5 border-t border-dashed border-slate-200 pt-4 text-sm print:text-[11px]">
                    <div v-if="sale.discount_amount > 0" class="flex justify-between text-slate-600">
                        <dt>Diskon</dt>
                        <dd class="font-semibold text-rose-600">-{{ formatRupiah(sale.discount_amount) }}</dd>
                    </div>
                    <div class="flex justify-between text-base font-bold text-blue-700 print:text-xs print:text-slate-900">
                        <dt>Total</dt>
                        <dd :class="sale.status === 'voided' ? 'line-through text-slate-400' : ''">
                            {{ formatRupiah(sale.total_amount) }}
                        </dd>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <dt>{{ sale.payment }}</dt>
                        <dd class="font-semibold text-slate-800">{{ formatRupiah(sale.amount_paid) }}</dd>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <dt>Kembalian</dt>
                        <dd class="font-semibold text-emerald-700 print:text-slate-900">{{ formatRupiah(sale.change_amount) }}</dd>
                    </div>
                </dl>

                <p class="mt-6 border-t border-dashed border-slate-200 pt-4 text-center text-xs text-slate-500 print:text-[10px]">
                    {{ store.receipt_footer || 'Terima kasih atas kunjungan Anda.' }}
                </p>
            </section>
        </div>

        <!-- Modal Ajukan / Konfirmasi Pembatalan -->
        <Modal :show="showVoidModal" max-width="md" @close="showVoidModal = false">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[var(--ink)]">
                    {{ isAdmin ? 'Batalkan / Retur Transaksi?' : 'Ajukan Pembatalan Transaksi?' }}
                </h3>
                <p class="mt-1 text-xs leading-relaxed text-[var(--ink-2)]">
                    <template v-if="isAdmin">
                        Nota <strong>{{ sale.invoice_number }}</strong> akan ditandai dibatalkan dan seluruh stok barang pada nota ini otomatis dikembalikan ke inventaris.
                    </template>
                    <template v-else>
                        Pengajuan akan dikirim ke Pemilik Toko (Admin). Stok dan omzet tidak berubah sebelum Pemilik Toko menyetujuinya.
                    </template>
                </p>

                <div class="mt-4">
                    <label for="void_reason" class="field-label">Alasan pembatalan</label>
                    <input
                        id="void_reason"
                        v-model="voidReason"
                        type="text"
                        placeholder="Contoh: Pembeli batal beli / salah input barang"
                        class="field-input w-full"
                    />
                    <p v-if="voidError" class="mt-1.5 text-xs font-medium text-[var(--danger)]">
                        {{ voidError }}
                    </p>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" class="btn-secondary" :disabled="voidBusy" @click="showVoidModal = false">
                        Tutup
                    </button>
                    <button type="button" class="btn-danger" :disabled="voidBusy" @click="submitVoidAction">
                        {{ voidBusy ? 'Memproses...' : (isAdmin ? 'Ya, Batalkan & Kembalikan Stok' : 'Kirim Pengajuan') }}
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
