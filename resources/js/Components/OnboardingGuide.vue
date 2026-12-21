<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    isAdmin: {
        type: Boolean,
        default: false,
    },
    firstTime: {
        type: Boolean,
        default: false,
    },
    storeName: {
        type: String,
        default: 'Toko Anda',
    },
    userName: {
        type: String,
        default: 'Pengguna',
    },
});

const emit = defineEmits(['close', 'complete']);

const activeStep = ref(0);

const steps = computed(() => {
    const base = [
        {
            id: 'overview',
            short: 'Alur Kerja',
            title: `Selamat datang di STOKARA, ${props.userName}!`,
            subtitle: props.isAdmin
                ? `Panduan singkat mengelola ${props.storeName}. Panduan ini hanya muncul sekali saat pertama kali masuk.`
                : `Panduan singkat operasional kasir dan stok di ${props.storeName}. Panduan ini hanya muncul sekali.`,
            workflow: props.isAdmin
                ? [
                    {
                        num: '1',
                        title: 'Siapkan Data Barang',
                        desc: 'Tambahkan barang, kategori, harga beli (modal), harga jual, dan batas stok minimum di menu Data Barang.',
                    },
                    {
                        num: '2',
                        title: 'Catat Stok & Jual di Kasir',
                        desc: 'Catat kulakan lewat Barang Masuk, layani pembeli di menu Kasir (Tunai atau QRIS), dan stok otomatis berkurang.',
                    },
                    {
                        num: '3',
                        title: 'Pantau Laporan & Analisis AI',
                        desc: 'Cek omzet harian di Dashboard, unduh Laporan PDF/Excel, dan lihat saran restock di Analisis AI.',
                    },
                ]
                : [
                    {
                        num: '1',
                        title: 'Buka Menu Navigasi (Garis Tiga)',
                        desc: 'Klik tombol garis tiga di pojok kiri atas untuk berpindah antara Dashboard, Kasir, dan menu stok.',
                    },
                    {
                        num: '2',
                        title: 'Layani Transaksi di Kasir',
                        desc: 'Pilih barang atau scan barcode, atur jumlah dengan tombol - dan +, lalu selesaikan pembayaran Tunai atau QRIS.',
                    },
                    {
                        num: '3',
                        title: 'Catat Barang Masuk / Keluar',
                        desc: 'Catat barang datang dari pemasok di Barang Masuk, dan barang rusak/kedaluwarsa di Barang Keluar.',
                    },
                ],
            badges: [
                {
                    label: 'Aman',
                    tone: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    desc: 'Jumlah stok masih di atas batas minimum.',
                },
                {
                    label: 'Menipis',
                    tone: 'bg-amber-50 text-amber-700 border-amber-200',
                    desc: 'Stok sudah menyentuh atau di bawah batas minimum. Segera siapkan kulakan.',
                },
                {
                    label: 'Habis',
                    tone: 'bg-rose-50 text-rose-700 border-rose-200',
                    desc: 'Stok 0 dan tidak bisa dijual sebelum diisi ulang lewat Barang Masuk.',
                },
            ],
        },
        {
            id: 'inventory',
            short: 'Stok & Tabel',
            title: 'Fitur Persediaan & Arti Kolom Tabel',
            subtitle: 'Kenali fungsi menu persediaan dan maksud setiap kolom angka pada tabel stok.',
            features: [
                {
                    name: 'Data Barang',
                    desc: 'Daftar seluruh produk toko. Kode barang dibuat otomatis dari nama barang (contoh: BRS-001) dan diurutkan rapi per kategori.',
                },
                ...(props.isAdmin
                    ? [
                        {
                            name: 'Kategori & Pemasok',
                            desc: 'Mengelompokkan barang (Beras, Minyak, Minuman, dll.) serta menyimpan kontak supplier tempat kulakan.',
                        },
                    ]
                    : []),
                {
                    name: 'Barang Masuk & Barang Keluar',
                    desc: 'Barang Masuk otomatis menambah stok saat kulakan. Barang Keluar mengurangi stok untuk barang rusak, hilang, atau dipakai sendiri.',
                },
                {
                    name: 'Monitoring Stok' + (props.isAdmin ? ' & Stock Opname' : ''),
                    desc: props.isAdmin
                        ? 'Monitoring menampilkan barang yang hampir habis. Stock Opname dipakai untuk mencocokkan stok sistem dengan hitungan fisik di rak.'
                        : 'Menampilkan daftar barang dengan stok menipis atau habis agar cepat dilaporkan ke pemilik toko.',
                },
            ],
            tableColumns: [
                { col: 'Kode / SKU', meaning: 'Kode unik barang untuk pencarian cepat atau scan barcode di kasir.' },
                { col: 'Stok / Min. Stok', meaning: 'Jumlah barang yang tersedia saat ini dibanding batas peringatan stok menipis.' },
                { col: 'Harga Beli (Modal)', meaning: 'Harga kulakan per satuan terkecil, dipakai menghitung Laba Kotor secara otomatis.' },
                { col: 'Harga Jual', meaning: 'Harga satuan yang tampil dan ditagihkan ke pembeli saat transaksi di kasir.' },
                ...(props.isAdmin
                    ? [{ col: 'Selisih (Opname)', meaning: 'Perbedaan antara stok fisik di rak dikurangi stok tercatat di sistem (+ lebih, - kurang).' }]
                    : []),
            ],
        },
        {
            id: 'pos',
            short: 'Kasir & QRIS',
            title: 'Cara Menggunakan Kasir & Tabel Penjualan',
            subtitle: 'Pencatatan penjualan cepat dalam satu layar dengan dukungan Tunai dan QRIS otomatis.',
            features: [
                {
                    name: 'Cari Barang & Scan Barcode',
                    desc: 'Ketik nama/kode barang atau arahkan scanner barcode ke kolom pencarian. Gunakan tombol - dan + untuk mengubah jumlah beli.',
                },
                {
                    name: 'Pembayaran Tunai',
                    desc: 'Masukkan uang diterima dari pembeli. Sistem otomatis menampilkan kembalian atau sisa kekurangan uang.',
                },
                {
                    name: 'Pembayaran Standar (Tunai & QRIS) + Opsi Tambahan',
                    desc: 'Secara standar tersedia Tunai dan QRIS Dinamis. Pemilik toko juga bisa mengaktifkan Transfer Bank dan Kartu Debit / EDC secara opsional di menu Pengaturan.',
                },
                {
                    name: 'Riwayat Penjualan & Cetak Struk',
                    desc: 'Setiap transaksi tersimpan otomatis dengan nomor invoice unik dan detail struk yang siap dicetak.',
                },
            ],
            tableColumns: [
                { col: 'No. Invoice', meaning: 'Nomor bukti transaksi unik berurutan berdasarkan tanggal (contoh: INV-20261220-0001).' },
                { col: 'Jenis / Total Item', meaning: 'Jumlah macam barang dan total unit yang dibeli dalam satu struk.' },
                { col: 'Total Transaksi', meaning: 'Total nominal belanja yang dibayar pembeli pada transaksi tersebut.' },
                { col: 'Pembayaran', meaning: 'Metode yang dipilih pembeli: Tunai, QRIS, Transfer Bank, atau Kartu Debit / EDC.' },
                { col: 'Kasir', meaning: 'Nama akun admin atau karyawan yang memproses transaksi tersebut.' },
            ],
        },
    ];

    if (props.isAdmin) {
        base.push({
            id: 'analytics',
            short: 'Laporan & AI',
            title: 'Laporan, Analisis AI & Pengaturan Toko',
            subtitle: 'Fitur khusus pemilik toko untuk memantau keuntungan, prediksi stok, dan mengatur identitas toko.',
            features: [
                {
                    name: 'Dashboard & Laporan (PDF / Excel)',
                    desc: 'Dashboard merangkum omzet hari ini dan grafik penjualan. Menu Laporan menyediakan rekap lengkap yang bisa diunduh ke PDF dan Excel.',
                },
                {
                    name: 'Analisis AI (3 Bagian Utama)',
                    desc: 'Menghitung otomatis: (1) Barang perlu belanja ulang, (2) Barang berisiko cepat habis, dan (3) Barang perputaran lambat, disertai penjelasan bahasa sederhana dari AI.',
                },
                {
                    name: 'AI Assistant',
                    desc: 'Ruang chat untuk bertanya langsung tentang kondisi toko, misalnya barang terlaris minggu ini atau stok yang paling mendesak.',
                },
                {
                    name: 'Pengguna & Pengaturan Toko',
                    desc: 'Tambah akun Karyawan/Kasir khusus toko Anda di menu Pengguna, serta atur Nama Toko, Logo, Warna Tema, Font, dan QRIS statis di Pengaturan.',
                },
            ],
            tableColumns: [
                { col: 'Penjualan (Omzet)', meaning: 'Total uang masuk dari seluruh transaksi penjualan pada periode laporan.' },
                { col: 'Harga Pokok (HPP)', meaning: 'Total modal (harga beli) dari seluruh barang yang terjual.' },
                { col: 'Laba Kotor', meaning: 'Keuntungan kotor = Penjualan dikurangi Harga Pokok (sebelum biaya operasional).' },
                { col: 'Saran Restock', meaning: 'Perkiraan jumlah barang yang disarankan untuk dibeli ulang berdasarkan rata-rata penjualan.' },
            ],
        });
    }

    return base;
});

const current = computed(() => steps.value[activeStep.value] ?? steps.value[0]);
const isFirstStep = computed(() => activeStep.value === 0);
const isLastStep = computed(() => activeStep.value >= steps.value.length - 1);

watch(
    () => props.show,
    (open) => {
        if (open) {
            activeStep.value = 0;
        }
    },
);

const prevStep = () => {
    if (!isFirstStep.value) {
        activeStep.value -= 1;
    }
};

const nextStep = () => {
    if (!isLastStep.value) {
        activeStep.value += 1;
    }
};

const finish = () => {
    if (props.firstTime) {
        emit('complete');
    } else {
        emit('close');
    }
};

const dismiss = () => {
    if (props.firstTime) {
        emit('complete');
    } else {
        emit('close');
    }
};

const onKeydown = (event) => {
    if (!props.show) {
        return;
    }
    if (event.key === 'Escape') {
        dismiss();
    }
};

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="show"
                class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="onboarding-guide-title"
                @click.self="dismiss"
            >
                <div
                    class="flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-2xl border border-[var(--border)] bg-[var(--surface)] shadow-2xl sm:max-h-[86dvh] sm:max-w-2xl sm:rounded-2xl"
                >
                    <!-- Header -->
                    <div class="border-b border-[var(--border)] bg-[var(--surface)] px-5 py-4 sm:px-6">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-[var(--accent-soft)] px-2.5 py-0.5 text-[11px] font-semibold text-[var(--accent)]"
                                >
                                    Panduan Penggunaan · Langkah {{ activeStep + 1 }} dari {{ steps.length }}
                                </span>
                                <h2
                                    id="onboarding-guide-title"
                                    class="mt-2 text-[17px] font-semibold leading-snug text-[var(--ink)] sm:text-[19px]"
                                >
                                    {{ current.title }}
                                </h2>
                                <p class="mt-0.5 text-[13px] text-[var(--ink-2)]">
                                    {{ current.subtitle }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] text-[var(--ink-2)] transition hover:bg-[var(--surface-2)] hover:text-[var(--ink)]"
                                aria-label="Tutup panduan"
                                @click="dismiss"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Clickable Step Pills -->
                        <div class="mt-3.5 flex gap-1.5 overflow-x-auto pb-0.5">
                            <button
                                v-for="(step, idx) in steps"
                                :key="step.id"
                                type="button"
                                class="shrink-0 rounded-full px-3 py-1 text-xs font-medium transition-colors"
                                :class="
                                    idx === activeStep
                                        ? 'bg-[var(--accent)] text-white'
                                        : 'bg-[var(--surface-2)] text-[var(--ink-2)] hover:text-[var(--ink)]'
                                "
                                @click="activeStep = idx"
                            >
                                {{ idx + 1 }}. {{ step.short }}
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Body -->
                    <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5">
                        <!-- Step 1: Workflow Cards & Status Legend -->
                        <template v-if="current.workflow">
                            <div>
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-[var(--ink-3)]">
                                    Alur Kerja Harian
                                </h3>
                                <div class="mt-2.5 grid gap-3 sm:grid-cols-3">
                                    <div
                                        v-for="item in current.workflow"
                                        :key="item.num"
                                        class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)]/60 p-3.5"
                                    >
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-[var(--accent)] text-xs font-semibold text-white"
                                        >
                                            {{ item.num }}
                                        </span>
                                        <p class="mt-2 text-[13px] font-semibold text-[var(--ink)]">
                                            {{ item.title }}
                                        </p>
                                        <p class="mt-1 text-xs leading-relaxed text-[var(--ink-2)]">
                                            {{ item.desc }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-[var(--ink-3)]">
                                    Arti Warna Status Stok di Seluruh Tabel
                                </h3>
                                <div class="mt-2.5 space-y-2">
                                    <div
                                        v-for="badge in current.badges"
                                        :key="badge.label"
                                        class="flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3.5 py-2.5"
                                    >
                                        <span
                                            class="mt-0.5 inline-flex shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                            :class="badge.tone"
                                        >
                                            {{ badge.label }}
                                        </span>
                                        <p class="text-xs leading-relaxed text-[var(--ink-2)]">
                                            {{ badge.desc }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- Steps 2-4: Feature Descriptions & Table Column Glossary -->
                        <template v-else>
                            <div v-if="current.features?.length">
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-[var(--ink-3)]">
                                    Kegunaan Fitur
                                </h3>
                                <div class="mt-2.5 grid gap-2.5 sm:grid-cols-2">
                                    <div
                                        v-for="feat in current.features"
                                        :key="feat.name"
                                        class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)]/55 p-3.5"
                                    >
                                        <p class="text-[13px] font-semibold text-[var(--ink)]">
                                            {{ feat.name }}
                                        </p>
                                        <p class="mt-1 text-xs leading-relaxed text-[var(--ink-2)]">
                                            {{ feat.desc }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div v-if="current.tableColumns?.length">
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-[var(--ink-3)]">
                                    Arti Kolom pada Tabel
                                </h3>
                                <div class="mt-2.5 overflow-hidden rounded-xl border border-[var(--border)]">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-[var(--surface-2)] text-[11px] font-semibold uppercase tracking-wider text-[var(--ink-2)]">
                                            <tr>
                                                <th class="px-3.5 py-2.5">Nama Kolom</th>
                                                <th class="px-3.5 py-2.5">Maksud & Fungsi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-[var(--border)] bg-[var(--surface)]">
                                            <tr v-for="col in current.tableColumns" :key="col.col">
                                                <td class="whitespace-nowrap px-3.5 py-2.5 font-semibold text-[var(--ink)]">
                                                    {{ col.col }}
                                                </td>
                                                <td class="px-3.5 py-2.5 leading-relaxed text-[var(--ink-2)]">
                                                    {{ col.meaning }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Footer Actions -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border)] bg-[var(--surface-2)]/50 px-5 py-3.5 sm:px-6"
                    >
                        <button
                            v-if="firstTime && !isLastStep"
                            type="button"
                            class="text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)] hover:underline"
                            @click="finish"
                        >
                            Lewati, jangan tampilkan lagi
                        </button>
                        <span v-else class="text-xs text-[var(--ink-3)]">
                            Buka kapan saja lewat ikon <strong>?</strong> di pojok kanan atas.
                        </span>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="!isFirstStep"
                                type="button"
                                class="min-h-[38px] rounded-[var(--radius-control)] border border-[var(--border-strong)] bg-[var(--surface)] px-3.5 py-1.5 text-xs font-semibold text-[var(--ink)] transition hover:bg-[var(--surface-2)]"
                                @click="prevStep"
                            >
                                Sebelumnya
                            </button>

                            <button
                                v-if="!isLastStep"
                                type="button"
                                class="btn-primary min-h-[38px] px-4 py-1.5 text-xs"
                                @click="nextStep"
                            >
                                Lanjut
                            </button>

                            <button
                                v-else
                                type="button"
                                class="btn-primary min-h-[38px] px-4 py-1.5 text-xs"
                                @click="finish"
                            >
                                {{ firstTime ? 'Selesai & Mulai Pakai' : 'Tutup Panduan' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
