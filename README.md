<div align="center">

# STOKARA

### Kelola Stok, Kendalikan Bisnis.

**Platform Manajemen Persediaan, Point of Sale (POS) dengan QRIS Dinamis, dan Analisis Bisnis Berbasis AI untuk UMKM Indonesia.**

<p>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.3%2B-4F5B93?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3+"></a>
  <a href="https://laravel.com/"><img src="https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13"></a>
  <a href="https://vuejs.org/"><img src="https://img.shields.io/badge/Vue.js-3.x-1F5C45?style=for-the-badge&logo=vuedotjs&logoColor=white" alt="Vue 3"></a>
  <a href="https://inertiajs.com/"><img src="https://img.shields.io/badge/Inertia.js-2.x-6D28D9?style=for-the-badge&logo=inertia&logoColor=white" alt="Inertia 2"></a>
  <a href="https://tailwindcss.com/"><img src="https://img.shields.io/badge/Tailwind_CSS-3.x-0EA5E9?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="Tailwind CSS"></a>
  <a href="https://ai.google.dev/"><img src="https://img.shields.io/badge/Gemini_AI-Integrated-1D4ED8?style=for-the-badge&logo=googlegemini&logoColor=white" alt="Google Gemini AI"></a>
</p>

<p>
  <a href="tests/"><img src="https://img.shields.io/badge/PHPUnit-256_Passed_%7C_2.022_Assertions-15803D?style=flat-square" alt="PHPUnit Tests"></a>
  <img src="https://img.shields.io/badge/Architecture-Multi--Tenant_SPA-0F172A?style=flat-square" alt="Architecture">
  <img src="https://img.shields.io/badge/Payment-Tunai_%26_QRIS_Dinamis_EMVCo-1F5C45?style=flat-square" alt="QRIS Dinamis">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-64748B?style=flat-square" alt="License MIT"></a>
</p>

<p>
  <a href="#fitur-unggulan">Fitur</a> ·
  <a href="#arsitektur-sistem">Arsitektur</a> ·
  <a href="#tech-stack">Tech Stack</a> ·
  <a href="#instalasi-cepat">Instalasi</a> ·
  <a href="#akun-demo">Akun Demo</a> ·
  <a href="#pengujian">Pengujian</a>
</p>

</div>

---

## Ringkasan

**STOKARA** dirancang khusus untuk operasional harian toko sembako dan UMKM ritel. Aplikasi ini menyatukan pencatatan stok multi-satuan, kasir cepat dengan **QRIS Dinamis otomatis**, pemantauan stok kritis secara *real-time*, pelaporan PDF/Excel, hingga **AI Assistant** dan **Analisis AI** bertenaga Google Gemini dalam satu antarmuka web modern yang responsif.

> Berhenti mengelola toko dengan catatan manual yang rawan selisih. Mulai kendalikan stok, transaksi, dan keputusan belanja ulang dalam satu sistem.

---

## Fitur Unggulan

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>Kasir Cepat (POS) & QRIS Dinamis</h3>
      <ul>
        <li>Tata letak 2 kolom padat siap pakai di desktop maupun layar kasir.</li>
        <li>Pencarian instan & dukungan input <strong>barcode</strong> (<code>Enter</code> untuk tambah cepat) serta tombol <code>-</code> / <code>+</code>.</li>
        <li><strong>Tunai</strong> dengan nominal cepat dan indikator status otomatis (<em>Masukkan uang diterima / Kurang / Kembalian</em>).</li>
        <li><strong>QRIS Dinamis standar EMVCo</strong> (Tag <code>54</code> + CRC16) otomatis terisi sesuai total belanja, lengkap dengan modal perbesar QR dan dukungan tempel QRIS statis merchant.</li>
      </ul>
    </td>
    <td width="50%" valign="top">
      <h3>Inventaris Multi-Satuan & Opname</h3>
      <ul>
        <li><strong>Kode Barang Otomatis</strong> dari nama produk (mis. <code>BRS-001</code>, <code>MNY-001</code>, <code>AYA-001</code>).</li>
        <li>Pengelompokan rapi ke dalam <strong>10 kategori</strong> dengan pencarian, filter, dan unggah foto produk.</li>
        <li><strong>Konversi Kemasan Otomatis</strong> saat Barang Masuk (karung, dus, peti otomatis dikonversi ke kg, botol, bungkus, sachet, butir).</li>
        <li><strong>Monitoring Stok</strong> (<code>Aman</code>, <code>Menipis</code>, <code>Habis</code>), <strong>Stock Opname</strong>, dan buku besar audit <code>stock_movements</code>.</li>
      </ul>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <h3>AI Assistant & Analisis AI 30 Hari</h3>
      <ul>
        <li><strong>AI Stock Assistant</strong> (Google Gemini API) yang membaca ringkasan stok dan penjualan aktual toko secara aman tanpa mengirim data sensitif.</li>
        <li><strong>Analisis AI Deterministik</strong> (periode 7/14/30 hari) untuk menyusun prioritas belanja ulang (<em>restock</em>), estimasi biaya pengadaan, risiko kehabisan stok, dan modal tertahan pada barang lambat laku.</li>
        <li>Penjelasan naratif AI disimpan secara <strong>persisten</strong> sehingga tidak hilang saat berpindah halaman.</li>
      </ul>
    </td>
    <td width="50%" valign="top">
      <h3>Laporan, Keamanan & Kustomisasi</h3>
      <ul>
        <li>Ekspor laporan penjualan, mutasi, persediaan, dan analisis pengadaan ke format <strong>PDF</strong> rapi & <strong>Excel (.xlsx)</strong>.</li>
        <li><strong>Multi-Tenant Scoping</strong> ketat per toko (<code>BelongsToStore</code>) + <strong>RBAC</strong> (<code>Admin</code> vs <code>Karyawan</code>) + <strong>Log Aktivitas</strong>.</li>
        <li><strong>Pengaturan Website Dinamis</strong> dengan <em>live preview</em>: nama toko, logo, catatan struk, QRIS statis, 7 palet warna, 3 gaya sidebar, 6 pilihan font, dan mode kompak.</li>
      </ul>
    </td>
  </tr>
</table>

---

## Arsitektur Sistem

```mermaid
flowchart LR
    UI["Vue 3 + Inertia.js 2\n(Tailwind CSS + Dynamic QRIS SVG)"] -->|Inertia Request| CTRL["Laravel 13 Controllers\n& FormRequest Validation"]
    CTRL --> SVC["Domain Services\n(Stock · Product · Report · StockAnalysis)"]
    SVC --> DB[("MySQL / SQLite\n14 Tabel + Store Scoping")]
    SVC --> AI["AI Context Builder\n& Gemini Provider"]
    AI -->|Ringkasan Data Toko| GEMINI["Google Gemini API"]
    SVC --> EXP["DomPDF & Laravel Excel\n(Ekspor PDF / XLSX)"]
```

---

## Tech Stack

| Lapisan | Teknologi | Peran Utama |
| :--- | :--- | :--- |
| **Backend** | PHP 8.3+, Laravel 13 | Routing, RBAC, multi-tenant scoping, transaksi atomik, lapisan service |
| **Frontend** | Vue 3, Inertia.js 2, Vite 8 | Antarmuka SPA reaktif tanpa API terpisah, QRIS Dinamis EMVCo client-side |
| **Styling** | Tailwind CSS 3, IBM Plex Sans & Mono | Sistem desain berbasis CSS tokens + tema/font/sidebar dinamis |
| **Database** | MySQL 8+ / SQLite | 14 tabel relasional utama dengan jejak audit `stock_movements` |
| **AI Engine** | Google Gemini API | AI Stock Assistant (konteks data toko) & narasi Analisis AI persisten |
| **Pelaporan** | Barryvdh DomPDF, Maatwebsite Excel | Ekspor dokumen laporan PDF & spreadsheet `.xlsx` |
| **Pengujian** | PHPUnit 12 | 256 automated feature & unit tests (2.022 assertions) |

---

## Instalasi Cepat

### 1. Klon Repositori & Pasang Dependensi

```bash
git clone https://github.com/ShandyTekno/stokara.git
cd stokara
composer install
npm install
```

### 2. Konfigurasi Lingkungan & Database

```bash
cp .env.example .env
php artisan key:generate
php artisan storage:link
```

Sesuaikan kredensial database pada `.env` (MySQL lokal atau SQLite):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=stokara
DB_USERNAME=root
DB_PASSWORD=
```

### 3. Migrasi & Isi Data Demo

Jalankan migrasi beserta katalog 28 produk sembako & akun awal:

```bash
php artisan migrate --seed
```

*(Opsional)* Isi **simulasi 30 hari penjualan realistis (313 transaksi + restock)** agar grafik Dashboard, Laporan, dan Analisis AI langsung penuh untuk demo:

```bash
php artisan db:seed --class=RealisticSalesDemoSeeder
```

### 4. Konfigurasi Google Gemini AI *(Opsional)*

Ambil API key dari [Google AI Studio](https://aistudio.google.com/app/apikey), lalu tambahkan ke `.env`:

```env
GEMINI_API_KEY=AIzaSy...
GEMINI_MODEL=gemini-flash-lite-latest
GEMINI_TIMEOUT=60
GEMINI_MAX_TOKENS=1024
```

> Bila `GEMINI_API_KEY` belum diisi, modul AI otomatis menggunakan fallback lokal sehingga aplikasi tetap berjalan stabil tanpa error.

### 5. Build Frontend & Jalankan Aplikasi

```bash
npm run build
php artisan serve
```

Akses aplikasi di `http://localhost:8000`.

---

## Akun Demo

| Peran | Email | Kata Sandi | Akses Utama |
| :--- | :--- | :--- | :--- |
| **Admin / Pemilik** | `admin@stokara.com` | `admin123` | Akses penuh seluruh modul, Laporan, Analisis AI, AI Assistant, Pengguna, Pengaturan |
| **Karyawan / Kasir** | `karyawan@stokara.com` | `karyawan123` | Kasir (POS), Monitoring Stok, Barang Masuk, Barang Keluar |

---

## Pengujian

Jalankan seluruh rangkaian pengujian otomatis PHPUnit:

```bash
php artisan test
```

<details>
<summary><strong>Ringkasan Cakupan Pengujian & Struktur Proyek</strong></summary>

- **Hasil terakhir**: `256 passed`, `1 skipped` (uji *live external API*), **`2.022 assertions`**.
- **Modul teruji**: Autentikasi & RBAC, isolasi data *multi-tenant*, katalog & kode otomatis produk, konversi satuan barang masuk/keluar, stock opname, transaksi kasir POS (Tunai & QRIS), pelaporan PDF/Excel, konteks & analisis AI, pengaturan website, serta *security hardening*.

```text
stokara/
├── app/
│   ├── Enums/               # Role, PaymentMethod (Tunai & QRIS), StockMovementType
│   ├── Http/Controllers/    # Dashboard, Product, Sale, StockIn/Out, StockOpname, AI, Report, Setting
│   ├── Models/              # Store, Product, Sale, StockMovement + trait BelongsToStore
│   └── Services/            # StockService, ProductService, StockAnalysisService, ReportService, AI
├── database/seeders/        # DemoCatalogSeeder, RealisticSalesDemoSeeder
├── docs/                    # database.md, fitur.md, instalasi.md
├── resources/js/
│   ├── Components/          # StatCard, StockBadge, QrisCode, ProductForm, BackButton
│   ├── Layouts/             # AuthenticatedLayout (drawer sidebar), GuestLayout (split login)
│   ├── Pages/               # Dashboard, Products, Sales, Monitoring, StockOpnames, Analysis, AI, Settings
│   └── utils/               # qris.js (EMVCo Dynamic QRIS + QR matrix), format.js
└── tests/                   # Automated Feature & Unit Test Suites
```

</details>

---

## Dokumentasi Lanjutan

- [**PRD.md**](PRD.md) - Spesifikasi kebutuhan produk, persona pengguna, dan ruang lingkup fitur.
- [**docs/database.md**](docs/database.md) - Struktur tabel, relasi basis data, dan aturan integritas stok.
- [**docs/fitur.md**](docs/fitur.md) - Panduan detail alur kerja setiap modul aplikasi.
- [**docs/instalasi.md**](docs/instalasi.md) - Panduan instalasi lokal, produksi, dan pemecahan masalah.

---

<div align="center">

Dikembangkan untuk membantu digitalisasi operasional UMKM Indonesia.  
Lisensi [MIT](LICENSE) · **STOKARA**

</div>
