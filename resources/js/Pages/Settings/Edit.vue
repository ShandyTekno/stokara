<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import InputError from '@/Components/InputError.vue';
import { applyTheme } from '@/composables/useTheme';
import { validateStaticQris } from '@/utils/qris';
import {
    buildEscPosReceipt,
    buildPlainTextReceipt,
    buildSampleReceiptData,
    connectBluetoothPrinter,
    connectUsbPrinter,
    disconnectBluetoothPrinter,
    disconnectUsbPrinter,
    getConnectedBluetoothName,
    getConnectedUsbName,
    getHardwareCapabilities,
    playScanBeep,
    printViaBluetooth,
    printViaUsb,
} from '@/utils/posHardware';

const props = defineProps({
    store: Object,
    options: Object,
});

const page = usePage();
const activeTab = ref('identity');
const logoPreview = ref(props.store.logo_url || null);
const showResetModal = ref(false);
const resetting = ref(false);

const form = useForm({
    name: props.store.name ?? '',
    tagline: props.store.tagline ?? '',
    phone: props.store.phone ?? '',
    address: props.store.address ?? '',
    logo: null,
    remove_logo: false,
    theme_color: props.store.settings?.theme_color ?? 'blue',
    sidebar_style: props.store.settings?.sidebar_style ?? 'dark',
    font_family: props.store.settings?.font_family ?? 'figtree',
    font_size: props.store.settings?.font_size ?? 'md',
    border_radius: props.store.settings?.border_radius ?? 'rounded',
    compact_mode: Boolean(props.store.settings?.compact_mode ?? false),
    receipt_footer: props.store.settings?.receipt_footer ?? '',
    qris_static: props.store.settings?.qris_static ?? '',
    enable_transfer_payment: Boolean(props.store.settings?.enable_transfer_payment ?? false),
    bank_name: props.store.settings?.bank_name ?? '',
    bank_account_number: props.store.settings?.bank_account_number ?? '',
    bank_account_name: props.store.settings?.bank_account_name ?? '',
    enable_edc_payment: Boolean(props.store.settings?.enable_edc_payment ?? false),
    printer_connection: props.store.settings?.printer_connection ?? 'browser',
    printer_paper_width: props.store.settings?.printer_paper_width ?? '58mm',
    printer_auto_print: Boolean(props.store.settings?.printer_auto_print ?? false),
    scanner_mode: props.store.settings?.scanner_mode ?? 'hid',
    scanner_beep: props.store.settings?.scanner_beep ?? true,
    allow_cashier_discount: Boolean(props.store.settings?.allow_cashier_discount ?? false),
});

const showQrisHelp = ref(false);
const qrisCheck = computed(() => validateStaticQris(form.qris_static));
const hwCaps = ref(getHardwareCapabilities());
const btName = ref(getConnectedBluetoothName());
const usbName = ref(getConnectedUsbName());
const hwBusy = ref(false);
const hwStatus = ref(null);
const testScanInput = ref('');
const testScanResult = ref(null);

onMounted(() => {
    hwCaps.value = getHardwareCapabilities();
    btName.value = getConnectedBluetoothName();
    usbName.value = getConnectedUsbName();
});

const receiptPreviewText = computed(() => {
    const sample = buildSampleReceiptData({
        name: form.name || props.store.name,
        address: form.address || props.store.address,
        phone: form.phone || props.store.phone,
        receipt_footer: form.receipt_footer || 'Terima kasih telah berbelanja!',
    });

    return buildPlainTextReceipt(sample.sale, sample.store, form.printer_paper_width);
});

async function handleConnectBluetooth() {
    hwBusy.value = true;
    hwStatus.value = null;
    try {
        btName.value = await connectBluetoothPrinter();
        hwStatus.value = { type: 'ok', text: `Printer Bluetooth terhubung: ${btName.value}` };
    } catch (error) {
        hwStatus.value = { type: 'error', text: error?.message || 'Gagal menghubungkan printer Bluetooth.' };
    } finally {
        hwBusy.value = false;
    }
}

function handleDisconnectBluetooth() {
    disconnectBluetoothPrinter();
    btName.value = null;
    hwStatus.value = { type: 'info', text: 'Koneksi printer Bluetooth diputuskan.' };
}

async function handleConnectUsb() {
    hwBusy.value = true;
    hwStatus.value = null;
    try {
        usbName.value = await connectUsbPrinter();
        hwStatus.value = { type: 'ok', text: `Printer USB terhubung: ${usbName.value}` };
    } catch (error) {
        hwStatus.value = { type: 'error', text: error?.message || 'Gagal menghubungkan printer USB.' };
    } finally {
        hwBusy.value = false;
    }
}

function handleDisconnectUsb() {
    disconnectUsbPrinter();
    usbName.value = null;
    hwStatus.value = { type: 'info', text: 'Koneksi printer USB diputuskan.' };
}

async function handleTestPrint() {
    hwBusy.value = true;
    hwStatus.value = null;
    const sample = buildSampleReceiptData({
        name: form.name || props.store.name,
        address: form.address || props.store.address,
        phone: form.phone || props.store.phone,
        receipt_footer: form.receipt_footer || 'Terima kasih telah berbelanja!',
    });

    try {
        if (form.printer_connection === 'bluetooth') {
            const bytes = buildEscPosReceipt(sample.sale, sample.store, form.printer_paper_width);
            await printViaBluetooth(bytes);
            btName.value = getConnectedBluetoothName();
            hwStatus.value = { type: 'ok', text: 'Struk uji berhasil dikirim ke printer Bluetooth (ESC/POS).' };
        } else if (form.printer_connection === 'usb') {
            const bytes = buildEscPosReceipt(sample.sale, sample.store, form.printer_paper_width);
            await printViaUsb(bytes);
            usbName.value = getConnectedUsbName();
            hwStatus.value = { type: 'ok', text: 'Struk uji berhasil dikirim ke printer USB (ESC/POS).' };
        } else {
            const win = window.open('', '_blank', 'width=360,height=560');
            if (!win) {
                throw new Error('Popup diblokir browser. Izinkan popup untuk mengetes cetak browser.');
            }
            const widthCss = form.printer_paper_width === '80mm' ? '80mm' : '58mm';
            const escaped = receiptPreviewText.value
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            win.document.write(
                `<!DOCTYPE html><html><head><title>Tes Struk STOKARA</title><style>@page{size:${widthCss} auto;margin:2mm;}body{font-family:monospace;font-size:11px;white-space:pre;margin:4mm;}</style></head><body>${escaped}</body></html>`,
            );
            win.document.close();
            win.focus();
            win.print();
            hwStatus.value = { type: 'ok', text: `Dialog cetak browser (${form.printer_paper_width}) dibuka.` };
        }
    } catch (error) {
        hwStatus.value = { type: 'error', text: error?.message || 'Tes cetak gagal.' };
    } finally {
        hwBusy.value = false;
    }
}

function triggerTestScan(simulatedCode = null) {
    const code = (simulatedCode ?? testScanInput.value).trim();
    if (!code) {
        return;
    }
    if (form.scanner_beep) {
        playScanBeep('ok');
    }
    testScanResult.value = {
        code,
        mode: simulatedCode ? 'Simulasi Scanner' : 'Input Scanner / Keyboard',
        time: new Date().toLocaleTimeString('id-ID'),
    };
    testScanInput.value = '';
}

// Live preview immediately as admin tweaks appearance controls
watch(
    () => ({
        theme_color: form.theme_color,
        sidebar_style: form.sidebar_style,
        font_family: form.font_family,
        font_size: form.font_size,
        border_radius: form.border_radius,
        compact_mode: form.compact_mode,
    }),
    (previewSettings) => {
        applyTheme(previewSettings);
    },
    { deep: true },
);

// Revert to saved settings if leaving without saving
onBeforeUnmount(() => {
    applyTheme(page.props.site?.settings);
});

const colorSwatches = {
    blue: { bg: '#2563eb', soft: '#eff6ff', ring: '#93c5fd', desc: 'Klasik & profesional' },
    emerald: { bg: '#059669', soft: '#ecfdf5', ring: '#6ee7b7', desc: 'Segar & alami' },
    indigo: { bg: '#4f46e5', soft: '#eef2ff', ring: '#a5b4fc', desc: 'Modern & dinamis' },
    rose: { bg: '#e11d48', soft: '#fff1f2', ring: '#fda4af', desc: 'Hangat & berani' },
    amber: { bg: '#d97706', soft: '#fffbeb', ring: '#fcd34d', desc: 'Cerah & energik' },
    violet: { bg: '#7c3aed', soft: '#f5f3ff', ring: '#c4b5fd', desc: 'Kreatif & elegan' },
    slate: { bg: '#334155', soft: '#f8fafc', ring: '#cbd5e1', desc: 'Minimalis & monokrom' },
};

const fontCssMap = {
    figtree: "'Figtree', sans-serif",
    inter: "'Inter', sans-serif",
    'plus-jakarta-sans': "'Plus Jakarta Sans', sans-serif",
    poppins: "'Poppins', sans-serif",
    nunito: "'Nunito', sans-serif",
    roboto: "'Roboto', sans-serif",
};

const tabs = [
    { id: 'identity', label: 'Identitas Toko', desc: 'Nama toko, logo, kontak & struk' },
    { id: 'appearance', label: 'Warna & Tampilan', desc: 'Tema warna, sidebar & sudut' },
    { id: 'typography', label: 'Font & Tipografi', desc: 'Jenis huruf & ukuran teks' },
    { id: 'hardware', label: 'Perangkat Kasir', desc: 'Scanner & printer Bluetooth/USB' },
    { id: 'about', label: 'Tentang & Panduan', desc: 'Fungsi fitur & asal data tabel' },
];

const featureGuides = [
    {
        name: 'Dashboard',
        group: 'Ringkasan',
        desc: 'Menampilkan omzet hari ini, jumlah transaksi, grafik tren penjualan, dan ringkasan barang yang stoknya mulai menipis.',
    },
    {
        name: 'Kasir (Penjualan)',
        group: 'Transaksi',
        desc: 'Memproses belanja pembeli lewat pencarian barang atau scan barcode, tombol - dan +, pembayaran standar Tunai (kembalian otomatis) atau QRIS dinamis, serta metode opsional Transfer Bank & Kartu Debit / EDC jika diaktifkan di Pengaturan.',
    },
    {
        name: 'Data Barang',
        group: 'Data Master',
        desc: 'Menyimpan seluruh daftar produk toko lengkap dengan kode SKU otomatis dari nama barang, harga beli (modal), harga jual, satuan stok, dan urutan rapi per kategori.',
    },
    {
        name: 'Kategori & Pemasok',
        group: 'Data Master',
        desc: 'Mengelompokkan barang agar mudah dicari dan menyimpan informasi supplier atau agen tempat kulakan.',
    },
    {
        name: 'Barang Masuk',
        group: 'Operasional Stok',
        desc: 'Mencatat stok baru dari pemasok saat kulakan. Setiap pencatatan otomatis menambah jumlah stok barang.',
    },
    {
        name: 'Barang Keluar',
        group: 'Operasional Stok',
        desc: 'Mencatat stok keluar di luar penjualan, seperti barang rusak, kedaluwarsa, hilang, atau dipakai sendiri. Jumlah stok otomatis berkurang.',
    },
    {
        name: 'Monitoring Stok',
        group: 'Operasional Stok',
        desc: 'Memantau barang dengan status Habis (stok 0) dan Menipis (stok sama dengan atau di bawah batas minimum) agar tidak kehabisan saat ramai.',
    },
    {
        name: 'Stock Opname',
        group: 'Operasional Stok',
        desc: 'Mencocokkan stok yang tercatat di sistem dengan hitungan fisik nyata di rak/gudang, lalu menyesuaikan selisihnya secara tercatat.',
    },
    {
        name: 'Analisis AI',
        group: 'Analisis',
        desc: 'Menyajikan 3 tabel penting: prioritas belanja ulang, barang berisiko habis, dan barang perputaran lambat, dilengkapi penjelasan bahasa sederhana dari AI.',
    },
    {
        name: 'AI Assistant',
        group: 'Analisis',
        desc: 'Fitur chat untuk bertanya langsung tentang kondisi toko, misalnya barang paling laris, stok kritis, atau ringkasan penjualan.',
    },
    {
        name: 'Laporan (PDF & Excel)',
        group: 'Analisis',
        desc: 'Menyediakan rekap Penjualan, Stok, Barang Masuk/Keluar, serta Laba Kotor yang bisa difilter per tanggal dan diunduh ke format PDF atau Excel.',
    },
    {
        name: 'Pengguna, Aktivitas & Pengaturan',
        group: 'Admin',
        desc: 'Menambah akun Karyawan/Kasir khusus toko Anda, memantau log aktivitas transaksi, serta mengatur identitas toko, tema warna, font, kode QRIS, dan metode pembayaran tambahan (Transfer Bank & Debit / EDC).',
    },
];

const tableSources = [
    {
        table: 'Tabel Data Barang',
        source: 'Diisi saat Anda menambah produk di menu Data Barang. Kolom Stok diperbarui otomatis dari Barang Masuk (+), Penjualan Kasir (-), Barang Keluar (-), dan Stock Opname.',
    },
    {
        table: 'Tabel Riwayat Penjualan & Omzet',
        source: 'Otomatis terbentuk setiap kali transaksi diselesaikan di menu Kasir. Total Transaksi dihitung dari jumlah (Harga Jual x Qty) seluruh item pada struk.',
    },
    {
        table: 'Tabel Monitoring Stok & Notifikasi',
        source: 'Otomatis menyaring produk dari Data Barang yang jumlah stoknya kurang dari atau sama dengan Stok Minimum (Menipis) atau bernilai 0 (Habis).',
    },
    {
        table: 'Tabel Barang Masuk & Barang Keluar',
        source: 'Berasal dari pencatatan kulakan di menu Barang Masuk dan pencatatan rusak/keluar di Barang Keluar. Semua perubahan tercatat ke buku mutasi stok.',
    },
    {
        table: 'Tabel Stock Opname (Selisih)',
        source: 'Mengambil Stok Sistem dari Data Barang lalu membandingkannya dengan Stok Fisik yang Anda input saat hitung rak. Rumus Selisih = Stok Fisik dikurangi Stok Sistem.',
    },
    {
        table: 'Tabel Laporan Laba Kotor (PDF / Excel)',
        source: 'Dihitung otomatis dari transaksi Penjualan pada rentang tanggal terpilih: Penjualan dikurangi Harga Pokok (Harga Beli saat transaksi x Qty).',
    },
    {
        table: 'Tabel Analisis AI (3 Bagian)',
        source: 'Dihitung oleh rumus sistem dari riwayat Penjualan 30 hari terakhir dan Stok saat ini (rata-rata terjual per hari, estimasi hari habis, dan saran restock). AI hanya menjelaskan hasil angkanya.',
    },
    {
        table: 'Tabel Aktivitas Pengguna',
        source: 'Terisi otomatis oleh sistem setiap kali Admin atau Karyawan menyimpan transaksi penjualan, barang masuk, barang keluar, atau stock opname.',
    },
];

const hasUnsavedAppearance = computed(() => {
    const saved = props.store.settings ?? {};
    return (
        form.theme_color !== (saved.theme_color ?? 'blue') ||
        form.sidebar_style !== (saved.sidebar_style ?? 'dark') ||
        form.font_family !== (saved.font_family ?? 'figtree') ||
        form.font_size !== (saved.font_size ?? 'md') ||
        form.border_radius !== (saved.border_radius ?? 'rounded') ||
        form.compact_mode !== Boolean(saved.compact_mode ?? false)
    );
});

function onLogoChange(event) {
    const file = event.target.files?.[0] ?? null;
    if (!file) {
        return;
    }
    form.logo = file;
    form.remove_logo = false;
    logoPreview.value = URL.createObjectURL(file);
}

function removeLogo() {
    form.logo = null;
    form.remove_logo = true;
    logoPreview.value = null;
}

function submit() {
    form.post(route('settings.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.logo = null;
            form.remove_logo = false;
        },
    });
}

function confirmReset() {
    router.post(
        route('settings.reset'),
        {},
        {
            preserveScroll: true,
            onStart: () => (resetting.value = true),
            onSuccess: () => {
                form.theme_color = 'blue';
                form.sidebar_style = 'dark';
                form.font_family = 'figtree';
                form.font_size = 'md';
                form.border_radius = 'rounded';
                form.compact_mode = false;
                form.receipt_footer = 'Terima kasih telah berbelanja!';
            },
            onFinish: () => {
                resetting.value = false;
                showResetModal.value = false;
            },
        },
    );
}

const inputClass =
    'mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-xs transition-colors focus:border-blue-600 focus:ring-blue-600';
const labelClass = 'block text-xs font-semibold uppercase tracking-wider text-slate-600';
</script>

<template>
    <Head title="Pengaturan Website" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Pengaturan</h1>
        </template>

        <div class="mx-auto max-w-5xl space-y-6">
            <!-- Live preview notice -->
            <div
                v-if="hasUnsavedAppearance"
                class="flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 p-4 text-sm text-amber-900 shadow-xs sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <span class="flex h-2.5 w-2.5 rounded-full bg-amber-500 animate-pulse" />
                    <span class="font-medium">
                        Mode Pratinjau Langsung aktif. Klik <strong>Simpan Pengaturan</strong> untuk menerapkan perubahan secara permanen.
                    </span>
                </div>
                <button
                    type="button"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl bg-amber-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs transition hover:bg-amber-700"
                    :disabled="form.processing"
                    @click="submit"
                >
                    Simpan Sekarang
                </button>
            </div>

            <!-- Navigation Tabs -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    :class="[
                        'flex flex-col items-start rounded-2xl border p-4 text-left transition-all duration-200',
                        activeTab === tab.id
                            ? 'border-blue-600 bg-blue-50/70 shadow-sm ring-1 ring-blue-600/20'
                            : 'border-slate-200/80 bg-white hover:border-slate-300 hover:bg-slate-50/60',
                    ]"
                    @click="activeTab = tab.id"
                >
                    <span
                        :class="[
                            'text-sm font-bold',
                            activeTab === tab.id ? 'text-blue-700' : 'text-slate-800',
                        ]"
                    >
                        {{ tab.label }}
                    </span>
                    <span class="mt-0.5 text-xs text-slate-500">{{ tab.desc }}</span>
                </button>
            </div>

            <form class="space-y-6" @submit.prevent="submit">
                <!-- TAB 1: IDENTITAS WEBSITE & TOKO -->
                <div v-show="activeTab === 'identity'" class="space-y-6">
                    <!-- Brand & Logo Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Identitas & Tampilan Toko</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Ubah nama toko, logo, dan tagline toko Anda. Nama platform tetap STOKARA sebagai penyedia layanan.
                            </p>
                        </div>

                        <div class="mt-6 grid gap-6 md:grid-cols-2">
                            <!-- Logo Upload -->
                            <div class="md:col-span-2">
                                <label :class="labelClass">Logo Toko</label>
                                <div class="mt-2 flex flex-col gap-4 sm:flex-row sm:items-center">
                                    <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 p-2 shadow-xs">
                                        <img
                                            v-if="logoPreview"
                                            :src="logoPreview"
                                            alt="Preview Logo"
                                            class="h-full w-full object-contain"
                                        />
                                        <svg v-else class="h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                                        </svg>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <label
                                                class="cursor-pointer inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                                            >
                                                <span>Pilih Logo</span>
                                                <input
                                                    type="file"
                                                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                                    class="hidden"
                                                    @change="onLogoChange"
                                                />
                                            </label>
                                            <button
                                                v-if="logoPreview"
                                                type="button"
                                                class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                                                @click="removeLogo"
                                            >
                                                Hapus Logo
                                            </button>
                                        </div>
                                        <p class="text-xs text-slate-500">
                                            Format JPG, PNG, WEBP, atau SVG. Maksimal 2 MB. Disarankan rasio persegi (1:1).
                                        </p>
                                        <InputError :message="form.errors.logo" />
                                    </div>
                                </div>
                            </div>

                            <!-- Nama Platform (Tetap STOKARA) -->
                            <div>
                                <label for="app_name_locked" :class="labelClass">Nama Platform (Tetap)</label>
                                <input
                                    id="app_name_locked"
                                    :value="store.app_name || 'STOKARA'"
                                    type="text"
                                    disabled
                                    readonly
                                    class="mt-1.5 block w-full cursor-not-allowed rounded-xl border-slate-200 bg-slate-100 text-sm font-semibold text-slate-500 shadow-xs"
                                />
                                <p class="mt-1 text-[11px] text-slate-500">
                                    Branding platform STOKARA dikunci dan tidak dapat diubah.
                                </p>
                            </div>

                            <!-- Nama Toko -->
                            <div>
                                <label for="name" :class="labelClass">Nama Toko</label>
                                <input
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    required
                                    placeholder="Misal: Toko Sembako Berkah"
                                    :class="inputClass"
                                />
                                <InputError :message="form.errors.name" class="mt-1" />
                            </div>

                            <!-- Tagline -->
                            <div class="md:col-span-2">
                                <label for="tagline" :class="labelClass">Tagline / Deskripsi Singkat</label>
                                <input
                                    id="tagline"
                                    v-model="form.tagline"
                                    type="text"
                                    placeholder="Misal: Sistem Manajemen Stok & Kasir Modern"
                                    :class="inputClass"
                                />
                                <InputError :message="form.errors.tagline" class="mt-1" />
                            </div>
                        </div>
                    </div>

                    <!-- Store Contact & Receipt Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Informasi Toko & Struk</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Informasi kontak dan catatan yang ditampilkan pada profil toko dan struk transaksi.
                            </p>
                        </div>

                        <div class="mt-6 grid gap-6 md:grid-cols-2">
                            <div>
                                <label for="phone" :class="labelClass">Nomor Telepon / WhatsApp</label>
                                <input
                                    id="phone"
                                    v-model="form.phone"
                                    type="text"
                                    placeholder="08xxxxxxxxxx"
                                    :class="inputClass"
                                />
                                <InputError :message="form.errors.phone" class="mt-1" />
                            </div>

                            <div>
                                <label for="receipt_footer" :class="labelClass">Catatan Kaki Struk</label>
                                <input
                                    id="receipt_footer"
                                    v-model="form.receipt_footer"
                                    type="text"
                                    placeholder="Terima kasih telah berbelanja!"
                                    :class="inputClass"
                                />
                                <InputError :message="form.errors.receipt_footer" class="mt-1" />
                            </div>

                            <div class="md:col-span-2">
                                <label for="address" :class="labelClass">Alamat Toko</label>
                                <textarea
                                    id="address"
                                    v-model="form.address"
                                    rows="2"
                                    placeholder="Jl. Contoh No. 123, Kota..."
                                    :class="inputClass"
                                />
                                <InputError :message="form.errors.address" class="mt-1" />
                            </div>

                            <div class="md:col-span-2">
                                <div class="flex items-center gap-1.5">
                                    <label for="qris_static" :class="labelClass">Kode QRIS Statis Merchant</label>
                                    <div
                                        class="relative inline-flex items-center"
                                        @mouseenter="showQrisHelp = true"
                                        @mouseleave="showQrisHelp = false"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-[var(--accent)] bg-[var(--accent-soft)] text-[10px] font-bold leading-none text-[var(--accent)] transition hover:bg-[var(--accent)] hover:text-white"
                                            aria-label="Informasi tentang Kode QRIS Statis Merchant"
                                            :aria-expanded="showQrisHelp"
                                            @click.stop="showQrisHelp = !showQrisHelp"
                                        >
                                            !
                                        </button>

                                        <div
                                            v-show="showQrisHelp"
                                            role="tooltip"
                                            class="absolute bottom-full left-1/2 z-30 mb-2 w-80 max-w-[85vw] -translate-x-1/2 rounded-xl border border-slate-200 bg-white p-3.5 text-left text-xs leading-relaxed text-slate-600 shadow-lg sm:left-0 sm:translate-x-0"
                                        >
                                            <p class="font-bold text-slate-900">Fungsi Kode QRIS Statis Merchant</p>
                                            <p class="mt-1">
                                                Mengubah QRIS statis toko Anda menjadi <strong>QRIS Dinamis</strong> di Kasir, sehingga total belanja otomatis terisi ke dalam QR saat pembeli scan (tanpa ketik nominal ulang).
                                            </p>
                                            <p class="mt-2 font-bold text-slate-900">Cara Mendapatkannya:</p>
                                            <ol class="mt-1 list-decimal space-y-0.5 pl-4">
                                                <li>Buka aplikasi merchant Anda (DANA Bisnis, GoPay Merchant, ShopeePay, BCA/BRI/Mandiri).</li>
                                                <li>Unduh gambar QRIS Statis toko Anda.</li>
                                                <li>Scan gambar QRIS tersebut dengan aplikasi QR Scanner di HP untuk menyalin teksnya (diawali <code class="font-mono text-slate-800">000201...</code>), lalu tempel ke kolom ini.</li>
                                            </ol>
                                        </div>
                                    </div>
                                </div>
                                <textarea
                                    id="qris_static"
                                    v-model="form.qris_static"
                                    rows="2"
                                    placeholder="Tempel teks QRIS statis toko Anda (diawali 000201...) agar otomatis diisi nominal saat transaksi di Kasir"
                                    :class="[inputClass, 'font-mono text-xs']"
                                />
                                <p v-if="qrisCheck.reason === 'url'" class="mt-1 text-xs font-medium text-red-600">
                                    Teks ini adalah link QR pribadi (URL), bukan QRIS Merchant. Gunakan teks QRIS Statis dari DANA Bisnis / GoPay Merchant / bank yang diawali <code class="font-mono">000201</code>.
                                </p>
                                <p v-else-if="qrisCheck.reason === 'prefix' || qrisCheck.reason === 'tlv'" class="mt-1 text-xs font-medium text-red-600">
                                    Format QRIS belum valid (harus diawali <code class="font-mono">000201</code> dan berformat EMVCo). Jika tidak valid, Kasir akan memakai QR simulasi.
                                </p>
                                <p v-else-if="qrisCheck.reason === 'dynamic_source'" class="mt-1 text-xs font-medium text-amber-700">
                                    Terdeteksi kode QRIS Dinamis (010212). QR Dinamis biasanya punya masa kedaluwarsa singkat. Sebaiknya tempel kode QRIS <strong>Statis</strong> (010211) agar bisa dipakai terus.
                                </p>
                                <p v-else-if="qrisCheck.valid" class="mt-1 text-xs font-medium text-emerald-700">
                                    Format QRIS Statis Merchant valid. Nominal belanja akan otomatis disisipkan saat transaksi di Kasir.
                                </p>
                                <p v-else class="mt-1 text-xs text-[var(--ink-3)]">
                                    Wajib diisi teks QRIS Statis toko Anda agar pembayaran masuk langsung ke rekening toko (jika kosong, Kasir hanya menampilkan QRIS simulasi).
                                </p>
                                <InputError :message="form.errors.qris_static" class="mt-1" />
                            </div>
                        </div>
                    </div>

                    <!-- Metode Pembayaran Tambahan (Opsional) -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Metode Pembayaran Tambahan (Opsional)</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Secara standar, Kasir menyediakan <strong>Tunai</strong> dan <strong>QRIS</strong>. Aktifkan metode di bawah hanya jika toko Anda menerimanya.
                            </p>
                        </div>

                        <div class="mt-5 space-y-4">
                            <div class="rounded-xl border border-slate-200 p-4">
                                <label class="flex cursor-pointer items-start gap-3">
                                    <input
                                        v-model="form.enable_transfer_payment"
                                        type="checkbox"
                                        class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                    />
                                    <span>
                                        <strong class="block text-sm text-slate-900">Aktifkan Transfer Bank</strong>
                                        <span class="block text-xs text-slate-500">
                                            Menampilkan pilihan Transfer di Kasir beserta nomor rekening toko. Kasir mengecek mutasi/bukti masuk lalu menekan Konfirmasi.
                                        </span>
                                    </span>
                                </label>

                                <div v-if="form.enable_transfer_payment" class="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3">
                                    <div>
                                        <label for="bank_name" :class="labelClass">Nama Bank</label>
                                        <input
                                            id="bank_name"
                                            v-model="form.bank_name"
                                            type="text"
                                            placeholder="Misal: BCA / BRI / Mandiri"
                                            :class="inputClass"
                                        />
                                        <InputError :message="form.errors.bank_name" class="mt-1" />
                                    </div>
                                    <div>
                                        <label for="bank_account_number" :class="labelClass">Nomor Rekening</label>
                                        <input
                                            id="bank_account_number"
                                            v-model="form.bank_account_number"
                                            type="text"
                                            placeholder="Contoh: 1234567890"
                                            :class="[inputClass, 'font-mono']"
                                        />
                                        <InputError :message="form.errors.bank_account_number" class="mt-1" />
                                    </div>
                                    <div>
                                        <label for="bank_account_name" :class="labelClass">Atas Nama</label>
                                        <input
                                            id="bank_account_name"
                                            v-model="form.bank_account_name"
                                            type="text"
                                            placeholder="Nama pemilik rekening"
                                            :class="inputClass"
                                        />
                                        <InputError :message="form.errors.bank_account_name" class="mt-1" />
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-200 p-4">
                                <label class="flex cursor-pointer items-start gap-3">
                                    <input
                                        v-model="form.enable_edc_payment"
                                        type="checkbox"
                                        class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                    />
                                    <span>
                                        <strong class="block text-sm text-slate-900">Aktifkan Kartu Debit / Mesin EDC</strong>
                                        <span class="block text-xs text-slate-500">
                                            Menampilkan pilihan Debit / EDC di Kasir. Pembeli gesek/tap kartu di mesin EDC fisik di meja kasir, lalu kasir tekan Konfirmasi setelah struk EDC Approved.
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: WARNA & TAMPILAN -->
                <div v-show="activeTab === 'appearance'" class="space-y-6">
                    <!-- Color Theme Picker -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Palet Warna Tema</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Pilih warna utama untuk tombol, aksen, sidebar, dan elemen interaktif di seluruh halaman.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <button
                                v-for="(label, key) in options.theme_colors"
                                :key="key"
                                type="button"
                                :class="[
                                    'group relative flex items-center gap-3 rounded-xl border p-3.5 text-left transition-all duration-200',
                                    form.theme_color === key
                                        ? 'border-slate-900 bg-slate-50 shadow-sm ring-2 ring-slate-900/10'
                                        : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50',
                                ]"
                                @click="form.theme_color = key"
                            >
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-white shadow-sm transition-transform group-hover:scale-105"
                                    :style="{ backgroundColor: colorSwatches[key]?.bg || '#2563eb' }"
                                >
                                    <svg
                                        v-if="form.theme_color === key"
                                        class="h-5 w-5"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        stroke-width="2.5"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-slate-800">{{ label }}</p>
                                    <p class="truncate text-[11px] text-slate-500">{{ colorSwatches[key]?.desc }}</p>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Sidebar Style Picker -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Gaya Sidebar Navigasi</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Sesuaikan nuansa menu samping agar paling nyaman dipandang saat bekerja.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-4 sm:grid-cols-3">
                            <button
                                v-for="(label, key) in options.sidebar_styles"
                                :key="key"
                                type="button"
                                :class="[
                                    'flex flex-col overflow-hidden rounded-xl border text-left transition-all duration-200',
                                    form.sidebar_style === key
                                        ? 'border-blue-600 ring-2 ring-blue-600/20 shadow-sm'
                                        : 'border-slate-200 hover:border-slate-300',
                                ]"
                                @click="form.sidebar_style = key"
                            >
                                <!-- Mini visual mockup -->
                                <div class="flex h-20 w-full bg-slate-100 p-2 gap-2">
                                    <div
                                        :class="[
                                            'w-1/3 rounded-lg p-1.5 space-y-1',
                                            key === 'dark'
                                                ? 'bg-slate-900'
                                                : key === 'colored'
                                                    ? ''
                                                    : 'bg-white border border-slate-200',
                                        ]"
                                        :style="key === 'colored' ? { backgroundColor: colorSwatches[form.theme_color]?.bg } : {}"
                                    >
                                        <div
                                            :class="[
                                                'h-1.5 w-3/4 rounded-full',
                                                key === 'light' ? 'bg-slate-300' : 'bg-white/40',
                                            ]"
                                        />
                                        <div
                                            :class="[
                                                'h-1.5 w-full rounded-full',
                                                key === 'light' ? 'bg-blue-200' : 'bg-white/75',
                                            ]"
                                        />
                                        <div
                                            :class="[
                                                'h-1.5 w-2/3 rounded-full',
                                                key === 'light' ? 'bg-slate-200' : 'bg-white/25',
                                            ]"
                                        />
                                    </div>
                                    <div class="flex-1 rounded-lg bg-white p-1.5 space-y-1.5 border border-slate-200/60">
                                        <div class="h-2 w-1/2 rounded-full bg-slate-200" />
                                        <div class="h-8 w-full rounded-md bg-slate-50 border border-slate-100" />
                                    </div>
                                </div>
                                <div class="flex items-center justify-between bg-white px-3.5 py-2.5">
                                    <span class="text-sm font-semibold text-slate-800">{{ label }}</span>
                                    <span
                                        v-if="form.sidebar_style === key"
                                        class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700"
                                    >
                                        Aktif
                                    </span>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Border Radius & Compact Mode -->
                    <div class="grid gap-6 md:grid-cols-2">
                        <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                            <h3 class="text-base font-bold text-slate-900">Bentuk Sudut Kartu & Tombol</h3>
                            <p class="mt-0.5 text-xs text-slate-500">Atur tingkat kelengkungan elemen antarmuka.</p>

                            <div class="mt-4 space-y-2.5">
                                <button
                                    v-for="(label, key) in options.border_radii"
                                    :key="key"
                                    type="button"
                                    :class="[
                                        'flex w-full items-center justify-between border px-4 py-3 text-sm font-medium transition-all',
                                        key === 'sharp' ? 'rounded-md' : key === 'pill' ? 'rounded-2xl' : 'rounded-xl',
                                        form.border_radius === key
                                            ? 'border-blue-600 bg-blue-50/70 text-blue-700 font-semibold'
                                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                    ]"
                                    @click="form.border_radius = key"
                                >
                                    <span>{{ label }}</span>
                                    <span
                                        :class="[
                                            'h-4 w-4 border-2',
                                            key === 'sharp' ? 'rounded-xs' : key === 'pill' ? 'rounded-full' : 'rounded-md',
                                            form.border_radius === key ? 'border-blue-600 bg-blue-600' : 'border-slate-300',
                                        ]"
                                    />
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-col justify-between rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Mode Tampilan Padat (Compact)</h3>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Mengurangi jarak spasi pada tabel dan konten agar lebih banyak data terlihat dalam satu layar. Cocok untuk layar laptop kecil atau kasir.
                                </p>
                            </div>

                            <div class="mt-6 flex items-center justify-between rounded-xl border border-slate-200/80 bg-slate-50 p-4">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">Aktifkan Mode Padat</p>
                                    <p class="text-xs text-slate-500">
                                        {{ form.compact_mode ? 'Aktif — spasi lebih ringkas' : 'Nonaktif — spasi lega & nyaman' }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="form.compact_mode"
                                    :class="[
                                        'relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none',
                                        form.compact_mode ? 'bg-blue-600' : 'bg-slate-300',
                                    ]"
                                    @click="form.compact_mode = !form.compact_mode"
                                >
                                    <span
                                        :class="[
                                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm transition duration-200 ease-in-out',
                                            form.compact_mode ? 'translate-x-5' : 'translate-x-0',
                                        ]"
                                    />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: TIPOGRAFI (FONT & UKURAN) -->
                <div v-show="activeTab === 'typography'" class="space-y-6">
                    <!-- Font Family -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Jenis Huruf (Font Family)</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Pilih font yang paling nyaman dibaca untuk seluruh teks, angka, dan tabel pada website.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <button
                                v-for="(label, key) in options.font_families"
                                :key="key"
                                type="button"
                                :style="{ fontFamily: fontCssMap[key] }"
                                :class="[
                                    'flex flex-col justify-between rounded-xl border p-4 text-left transition-all duration-200',
                                    form.font_family === key
                                        ? 'border-blue-600 bg-blue-50/70 shadow-sm ring-2 ring-blue-600/15'
                                        : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60',
                                ]"
                                @click="form.font_family = key"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="text-sm font-bold text-slate-900">{{ label }}</span>
                                    <span
                                        v-if="form.font_family === key"
                                        class="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white"
                                    >
                                        Dipilih
                                    </span>
                                </div>
                                <p class="mt-3 text-2xl font-bold tracking-tight text-slate-800">Aa Bb 123</p>
                                <p class="mt-1 text-xs text-slate-500">Beras Medium · Rp16.500/kg</p>
                            </button>
                        </div>
                    </div>

                    <!-- Font Size -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Ukuran Teks</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Sesuaikan skala ukuran huruf di seluruh aplikasi.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-4 sm:grid-cols-3">
                            <button
                                v-for="(label, key) in options.font_sizes"
                                :key="key"
                                type="button"
                                :class="[
                                    'flex flex-col items-start rounded-xl border p-4 text-left transition-all',
                                    form.font_size === key
                                        ? 'border-blue-600 bg-blue-50/70 shadow-sm ring-2 ring-blue-600/15'
                                        : 'border-slate-200 bg-white hover:border-slate-300',
                                ]"
                                @click="form.font_size = key"
                            >
                                <span
                                    :class="[
                                        'font-bold text-slate-900',
                                        key === 'sm' ? 'text-sm' : key === 'lg' ? 'text-xl' : 'text-base',
                                    ]"
                                >
                                    Aa
                                </span>
                                <span class="mt-1.5 text-sm font-semibold text-slate-800">{{ label }}</span>
                                <span class="mt-0.5 text-xs text-slate-500">
                                    {{ key === 'sm' ? 'Lebih banyak informasi di layar' : key === 'lg' ? 'Lebih mudah dibaca dari jauh' : 'Seimbang & direkomendasikan' }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- TAB 4: PERANGKAT KASIR (SCANNER & PRINTER THERMAL) -->
                <div v-show="activeTab === 'hardware'" class="space-y-6">
                    <!-- Browser Capability Summary -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-xs">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Dukungan Perangkat Kasir (Bluetooth & Kabel USB)</h3>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Hubungkan barcode scanner dan printer struk thermal 58mm/80mm langsung dari browser. Jika belum memiliki alat fisik, Anda tetap bisa mencoba mode uji dan pratinjau struk di bawah.
                                </p>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2 text-xs">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 font-medium"
                                :class="hwCaps.hidScanner ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-500'"
                            >
                                Scanner USB / Bluetooth HID: Siap
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 font-medium"
                                :class="hwCaps.bluetooth ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700'"
                            >
                                Web Bluetooth: {{ hwCaps.bluetooth ? 'Didukung' : 'Butuh Chrome/Edge + HTTPS' }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 font-medium"
                                :class="hwCaps.usb ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700'"
                            >
                                WebUSB: {{ hwCaps.usb ? 'Didukung' : 'Butuh Chrome/Edge + HTTPS' }}
                            </span>
                        </div>
                    </div>

                    <!-- Barcode Scanner Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Barcode Scanner (Kabel USB & Bluetooth)</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Hampir semua scanner barcode USB, dongle 2.4GHz, dan Bluetooth otomatis bekerja sebagai Keyboard HID. Cukup hubungkan ke laptop atau HP lalu tembak barcode di halaman Kasir.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            <button
                                v-for="(label, key) in options.scanner_modes"
                                :key="key"
                                type="button"
                                :class="[
                                    'flex flex-col items-start rounded-xl border p-4 text-left transition-all',
                                    form.scanner_mode === key
                                        ? 'border-blue-600 bg-blue-50/70 shadow-sm ring-2 ring-blue-600/15'
                                        : 'border-slate-200 bg-white hover:border-slate-300',
                                ]"
                                @click="form.scanner_mode = key"
                            >
                                <span class="text-sm font-semibold text-slate-900">{{ label }}</span>
                                <span class="mt-1 text-xs text-slate-500">
                                    {{
                                        key === 'hid'
                                            ? 'Scan barcode dari mana saja di halaman Kasir langsung masuk keranjang tanpa perlu klik kolom cari.'
                                            : 'Scanner hanya terbaca ketika kursor diarahkan ke kolom pencarian barang.'
                                    }}
                                </span>
                            </button>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-slate-800">
                                <input
                                    v-model="form.scanner_beep"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                />
                                <span>Bunyikan suara "Beep" saat scan berhasil</span>
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                @click="playScanBeep('ok')"
                            >
                                Tes Suara Beep
                            </button>
                        </div>

                        <!-- Interactive Scanner Tester / Simulator -->
                        <div class="mt-5 rounded-xl border border-dashed border-slate-300 bg-slate-50/50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">
                                Uji & Simulasi Barcode Scanner
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Tembak barcode pakai alat scanner di kotak ini, atau klik tombol simulasi jika belum punya alat fisik.
                            </p>
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                                <input
                                    v-model="testScanInput"
                                    type="text"
                                    placeholder="Arahkan kursor ke sini lalu scan barcode (Enter)..."
                                    class="block w-full rounded-xl border-slate-300 text-sm shadow-xs focus:border-blue-600 focus:ring-blue-600"
                                    @keydown.enter.prevent="triggerTestScan()"
                                />
                                <button
                                    type="button"
                                    class="shrink-0 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700"
                                    @click="triggerTestScan('BRS-001')"
                                >
                                    Simulasi Scan (BRS-001)
                                </button>
                            </div>
                            <div
                                v-if="testScanResult"
                                class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800"
                            >
                                <span>
                                    Kode terdeteksi: <strong class="font-mono">{{ testScanResult.code }}</strong> ({{ testScanResult.mode }})
                                </span>
                                <span class="font-mono text-[11px] text-emerald-700">{{ testScanResult.time }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Thermal Receipt Printer Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Printer Struk Thermal (Bluetooth, Kabel USB & Browser)</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Mendukung printer kasir thermal 58mm dan 80mm berstandar ESC/POS (seperti Epson, Xprinter, Panda, Eppos, Iware, RPP02N).
                            </p>
                        </div>

                        <div class="mt-5 space-y-5">
                            <div>
                                <label :class="labelClass">Metode Koneksi Printer</label>
                                <div class="mt-2 grid gap-3 sm:grid-cols-3">
                                    <button
                                        v-for="(label, key) in options.printer_connections"
                                        :key="key"
                                        type="button"
                                        :class="[
                                            'flex flex-col items-start rounded-xl border p-3.5 text-left transition-all',
                                            form.printer_connection === key
                                                ? 'border-blue-600 bg-blue-50/70 shadow-sm ring-2 ring-blue-600/15'
                                                : 'border-slate-200 bg-white hover:border-slate-300',
                                        ]"
                                        @click="form.printer_connection = key"
                                    >
                                        <span class="text-xs font-bold text-slate-900">{{ label }}</span>
                                        <span class="mt-1 text-[11px] text-slate-500">
                                            {{
                                                key === 'browser'
                                                    ? 'Paling universal. Jalan di semua HP & laptop lewat dialog cetak sistem.'
                                                    : key === 'bluetooth'
                                                        ? 'Kirim langsung perintah ESC/POS tanpa dialog print (Chrome/Edge HTTPS).'
                                                        : 'Kirim langsung lewat kabel USB ke printer ESC/POS (Chrome/Edge HTTPS).'
                                            }}
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label :class="labelClass">Lebar Kertas Thermal</label>
                                    <div class="mt-2 grid gap-2.5">
                                        <button
                                            v-for="(label, key) in options.printer_paper_widths"
                                            :key="key"
                                            type="button"
                                            :class="[
                                                'rounded-xl border px-3.5 py-2.5 text-left text-xs font-semibold transition-all',
                                                form.printer_paper_width === key
                                                    ? 'border-blue-600 bg-blue-50/70 text-blue-800 ring-1 ring-blue-600/20'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300',
                                            ]"
                                            @click="form.printer_paper_width = key"
                                        >
                                            {{ label }}
                                        </button>
                                    </div>
                                </div>

                                <div class="flex flex-col justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                    <label class="flex cursor-pointer items-start gap-2.5 text-xs text-slate-700">
                                        <input
                                            v-model="form.printer_auto_print"
                                            type="checkbox"
                                            class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                        />
                                        <span>
                                            <strong class="block text-sm text-slate-900">Otomatis cetak struk setelah bayar</strong>
                                            Begitu transaksi selesai di Kasir, halaman struk langsung memicu pencetakan otomatis.
                                        </span>
                                    </label>

                                    <label class="flex cursor-pointer items-start gap-2.5 border-t border-slate-200 pt-3 text-xs text-slate-700">
                                        <input
                                            v-model="form.allow_cashier_discount"
                                            type="checkbox"
                                            class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                        />
                                        <span>
                                            <strong class="block text-sm text-slate-900">Izinkan karyawan/kasir memberi diskon</strong>
                                            Jika dimatikan, hanya Pemilik Toko (Admin) yang dapat mengisi kolom Diskon (Rp) di Kasir.
                                        </span>
                                    </label>

                                    <div class="flex flex-wrap gap-2 pt-1">
                                        <button
                                            v-if="!btName"
                                            type="button"
                                            :disabled="hwBusy"
                                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                            @click="handleConnectBluetooth"
                                        >
                                            Hubungkan Bluetooth
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800"
                                            @click="handleDisconnectBluetooth"
                                        >
                                            BT: {{ btName }} (Putus)
                                        </button>

                                        <button
                                            v-if="!usbName"
                                            type="button"
                                            :disabled="hwBusy"
                                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                            @click="handleConnectUsb"
                                        >
                                            Hubungkan Kabel USB
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800"
                                            @click="handleDisconnectUsb"
                                        >
                                            USB: {{ usbName }} (Putus)
                                        </button>

                                        <button
                                            type="button"
                                            :disabled="hwBusy"
                                            class="rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50"
                                            @click="handleTestPrint"
                                        >
                                            {{ hwBusy ? 'Memproses...' : 'Tes Cetak Struk' }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="hwStatus"
                                class="rounded-xl border px-3.5 py-2.5 text-xs font-medium"
                                :class="
                                    hwStatus.type === 'ok'
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                        : hwStatus.type === 'error'
                                            ? 'border-rose-200 bg-rose-50 text-rose-800'
                                            : 'border-slate-200 bg-slate-50 text-slate-700'
                                "
                            >
                                {{ hwStatus.text }}
                            </div>

                            <!-- Live Thermal Receipt Paper Preview -->
                            <div class="rounded-xl border border-slate-200 bg-slate-100/70 p-4">
                                <p class="mb-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">
                                    Pratinjau Kertas Struk Thermal ({{ form.printer_paper_width }})
                                </p>
                                <div class="overflow-x-auto">
                                    <pre
                                        class="mx-auto rounded-lg border border-slate-200 bg-white p-4 font-mono text-[11px] leading-snug text-slate-800 shadow-sm"
                                        :class="form.printer_paper_width === '80mm' ? 'w-fit min-w-[330px]' : 'w-fit min-w-[235px]'"
                                    >{{ receiptPreviewText }}</pre>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 5: TENTANG WEBSITE & PANDUAN FITUR -->
                <div v-show="activeTab === 'about'" class="space-y-6">
                    <!-- About Platform Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                            <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xs">
                                <img
                                    src="/images/stokara-logo.png"
                                    alt="STOKARA"
                                    class="h-full w-full object-contain"
                                />
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-lg font-bold text-slate-900">STOKARA</h3>
                                    <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700">
                                        Platform Manajemen Stok & Kasir UMKM
                                    </span>
                                </div>
                                <p class="mt-1 text-sm font-medium text-slate-700">
                                    Kelola Stok, Kendalikan Bisnis.
                                </p>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                                    STOKARA adalah sistem manajemen operasional toko berbasis web yang menggabungkan pengelolaan persediaan,
                                    kasir (POS Tunai & QRIS), pelaporan keuangan PDF/Excel, serta analisis stok berbasis AI.
                                    Setiap toko memiliki ruang data, akun karyawan, dan pengaturan tampilan masing-masing yang terpisah aman.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Features & Functions Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Penjelasan Setiap Fitur & Fungsinya</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Referensi cepat kegunaan seluruh menu yang tersedia di STOKARA.
                            </p>
                        </div>

                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="item in featureGuides"
                                :key="item.name"
                                class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-4"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-bold text-slate-900">{{ item.name }}</p>
                                    <span class="shrink-0 rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">
                                        {{ item.group }}
                                    </span>
                                </div>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                                    {{ item.desc }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Data Sources of Tables Card -->
                    <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-xs">
                        <div class="border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">Asal Data & Sumber Hitungan Setiap Tabel</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Penjelasan dari mana angka dan baris pada setiap tabel di website ini diperoleh.
                            </p>
                        </div>

                        <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                                    <tr>
                                        <th class="px-4 py-3">Nama Tabel / Modul</th>
                                        <th class="px-4 py-3">Asal Data & Cara Perhitungan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr v-for="row in tableSources" :key="row.table">
                                        <td class="align-top px-4 py-3 font-semibold text-slate-900 sm:whitespace-nowrap">
                                            {{ row.table }}
                                        </td>
                                        <td class="px-4 py-3 leading-relaxed text-slate-600">
                                            {{ row.source }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Sticky Action Footer -->
                <div
                    v-if="activeTab !== 'about'"
                    class="flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between"
                >
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        @click="showResetModal = true"
                    >
                        Reset Tampilan ke Default
                    </button>

                    <div class="flex items-center gap-3">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn-primary w-full sm:w-auto"
                        >
                            <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <ConfirmModal
            :show="showResetModal"
            title="Reset tampilan ke default?"
            message="Warna tema, gaya sidebar, jenis font, ukuran teks, dan bentuk sudut akan dikembalikan ke pengaturan awal. Identitas toko & logo tidak akan dihapus."
            :processing="resetting"
            @close="showResetModal = false"
            @confirm="confirmReset"
        />
    </AuthenticatedLayout>
</template>
