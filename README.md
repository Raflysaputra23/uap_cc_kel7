# SK4MART

Sistem Kasir (Point of Sale) dan Manajemen Inventaris berbasis web yang dirancang khusus untuk operasional Business Center SMK PGRI 4 BANDAR LAMPUNG. Aplikasi ini mengintegrasikan transaksi kasir harian, shift kasir, manajemen stok, laporan penjualan terperinci dengan ekspor dokumen, dukungan printer thermal (WebUSB dan dialog cetak), serta Progressive Web App (PWA).

---

## Daftar Isi

1. [Fitur Utama](#fitur-utama)
2. [Teknologi yang Digunakan](#teknologi-yang-digunakan)
3. [Prasyarat Sistem](#prasyarat-sistem)
4. [Panduan Instalasi Langkah demi Langkah](#panduan-instalasi-langkah-demi-langkah)
5. [Akun Pengguna Bawaan](#akun-pengguna-bawaan)
7. [Dukungan Printer Thermal dan PWA](#dukungan-printer-thermal-dan-pwa)

---

## Fitur Utama

- **Point of Sale (POS) Interaktif**:
  - Validasi buka dan tutup shift kasir secara ketat dengan pencatatan modal awal dan kas akhir.
  - Pencarian produk cepat, filter kategori, dan kesiapan pemindaian barcode fisik.
  - Kalkulator tombol cepat uang pas/pecahan rupiah (Quick Cash Buttons).
  - Metode pembayaran fleksibel: Tunai dan QRIS Statis Toko.
  - Mode Fokus POS: Tampilan kasir layar penuh tanpa gangguan navigasi samping, dilengkapi orientasi lanskap otomatis untuk perangkat tablet dan ponsel.
- **Manajemen Inventaris & Stok**:
  - Manajemen master data produk, kategori barang, dan satuan.
  - Pencatatan transaksi stok masuk (Stock In) dan stok keluar (Stock Out).
  - Penyesuaian stok fisik (Stock Adjustment) dengan alasan wajib untuk kebutuhan stock opname.
  - Notifikasi visual peringatan stok menipis (Low Stock Alert).
- **Laporan & Rekapitulasi Penjualan**:
  - Filter riwayat penjualan berdasarkan rentang tanggal, kasir, dan metode pembayaran.
  - Ekspor laporan ke dokumen format PDF dan lembar kerja Excel (.xlsx).
- **Struk Belanja & Thermal Printing**:
  - Cetak struk belanja dengan dukungan ukuran kertas 58mm dan 80mm.
  - Integrasi printer thermal via WebUSB (protokol ESC/POS langsung) dan dialog cetak browser bawaan.
- **Pengaturan Toko & Manajemen Pengguna**:
  - Pengaturan profil toko (nama toko, alamat, nomor telepon, catatan footer struk).
  - Unggah logo toko resmi dan gambar QRIS toko.
  - Manajemen hak akses pengguna (Role: Admin dan Kasir) serta log audit aktivitas pengguna lengkap.
- **Progressive Web App (PWA)**:
  - Dapat diinstal di desktop, tablet, maupun perangkat mobile Android/iOS.
  - Dilengkapi Service Worker dan halaman offline fallback saat koneksi terputus.

---

## Teknologi yang Digunakan

- **Backend**: PHP 8.2+, Laravel 12
- **Database**: PostgreSQL 15+ (wajib digunakan; skema memanfaatkan *check constraint*, indeks parsial unik, dan penguncian transaksi PostgreSQL)
- **Frontend**: Tailwind CSS v4, Alpine.js, Blade Lucide Icons
- **Tipografi**: Poppins & Space Grotesk (self-hosted, bekerja offline)
- **Ekspor Dokumen**: Barryvdh DomPDF & Simplexlsxgen
- **Asset Bundler**: Vite 6

---

## Prasyarat Sistem

Pastikan perangkat komputer atau server Anda telah terpasang perangkat lunak berikut:

1. **PHP >= 8.2** dengan ekstensi berikut aktif di file `php.ini`:
   - `pdo_pgsql` dan `pgsql` (ekstensi PostgreSQL wajib aktif)
   - `mbstring`
   - `openssl`
   - `tokenizer`
   - `xml`
   - `ctype`
   - `json`
   - `fileinfo`
   - `gd`
2. **Composer >= 2.2**
3. **Node.js >= 18.0** dan **npm >= 9.0**
4. **Database Server**: PostgreSQL (misalnya melalui Laragon, PostgreSQL Native, atau Docker di port 5432)
5. **Git**

---

## Panduan Instalasi Langkah demi Langkah

Ikuti langkah-langkah berikut secara berurutan untuk menjalankan proyek dari awal:

### 1. Kloning Repositori

Buka terminal (Git Bash, Command Prompt, atau PowerShell), lalu jalankan:

```bash
git clone <URL_REPOSITORI_GITHUB_ANDA>
cd sk4mart
```

### 2. Instal Dependensi PHP (Composer)

Unduh seluruh pustaka backend yang dibutuhkan aplikasi:

```bash
composer install
```

### 3. Salin File Konfigurasi Environment

Salin file `.env.example` menjadi `.env`:

- **Linux / macOS / Git Bash**:
  ```bash
  cp .env.example .env
  ```
- **Windows PowerShell**:
  ```powershell
  Copy-Item .env.example .env
  ```
- **Windows Command Prompt (CMD)**:
  ```cmd
  copy .env.example .env
  ```

### 4. Buat Application Encryption Key

Generate kunci aplikasi unik untuk sesi dan enkripsi Laravel:

```bash
php artisan key:generate
```

### 5. Konfigurasi Basis Data di File `.env`

Buka file `.env` menggunakan editor teks VS Code, kemudian sesuaikan konfigurasi koneksi basis data Anda.

**Contoh untuk PostgreSQL**:

Pastikan database bernama `kamart` (atau `sk4mart` sesuai preferensi Anda) sudah dibuat di PostgreSQL terlebih dahulu, lalu samakan `DB_DATABASE` pada `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=kamart
DB_USERNAME=postgres
DB_PASSWORD=
```

Pastikan juga parameter URL aplikasi sesuai:
```env
APP_NAME=SK4MART
APP_URL=http://localhost:8000
```

### 6. Jalankan Migrasi dan Seeder Basis Data

Jalankan perintah migrasi skema tabel beserta pengisian data awal ke database:

```bash
php artisan migrate --seed
```

### 7. Buat Tautan Simbolik Direktori Storage

Langkah ini penting agar file yang diunggah (logo toko, bukti transaksi, dan foto produk) dapat diakses oleh publik peramban:

```bash
php artisan storage:link
```

### 8. Instal Dependensi Node.js dan Kompilasi Aset Frontend

Instal dependensi JavaScript/CSS dan lakukan kompilasi aset menggunakan Vite:

```bash
npm install
npm run build
```

### 9. Jalankan Server Lokal Aplikasi

Buka terminal baru dan jalankan server pengembangan bawaan Laravel:

```bash
php artisan serve
```

Akses alamat:
```
http://localhost:8000
```

---

## Akun Pengguna Bawaan

Setelah proses seeder berhasil, Anda dapat masuk menggunakan akun uji coba berikut:

| Peran (Role) | Username | Password | Hak Akses Utama |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin` | `password` | Akses penuh ke seluruh menu: Dashboard analitik, Kasir POS, Manajemen Produk & Kategori, Inventaris Stok, Laporan & Ekspor, Manajemen User, Log Aktivitas, serta Pengaturan Toko. |
| **Kasir** | `kasir` | `password` | Akses operasional harian: Buka/Tutup Shift Kasir, Layanan Transaksi POS, Riwayat Transaksi Kasir Pribadi, dan Katalog Produk (hanya baca). |

---

## Dukungan Printer Thermal dan PWA

### 1. Printer Thermal ESC/POS (Kertas 58mm dan 80mm)
- **Koneksi WebUSB**: Hubungkan kabel USB printer thermal ke komputer. Pada menu Pengaturan Toko atau modal status printer di header, klik tombol hubungkan printer untuk memberikan izin WebUSB di browser Google Chrome atau Microsoft Edge.
- **Cetak Dialog Sistem**: Jika printer terpasang melalui driver bawaan Windows/OS, aplikasi menyediakan opsi dialog cetak standar yang telah diatur layout kertasnya agar pas untuk lebar 58mm atau 80mm tanpa terpotong.

### 2. Instalasi PWA (Progressive Web App)
- Akses aplikasi melalui Google Chrome, Edge, atau browser mobile.
- Klik ikon instal aplikasi pada bilah alamat peramban (atau menu "Tambahkan ke Layar Utama" pada ponsel/tablet).
- Ikon SK4MART resmi akan muncul di menu aplikasi desktop atau layar utama ponsel Anda.

---

Aplikasi ini dikembangkan untuk keperluan operasional dan Business Center SMK PGRI 4 BANDAR LAMPUNG.
