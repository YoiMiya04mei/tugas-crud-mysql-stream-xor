# Simulasi CRUD Database MySQL dengan Kriptografi Simetris Stream XOR

Aplikasi web berbasis **PHP 8 + MySQL (MariaDB)** untuk mensimulasikan proses **CRUD (Create, Read, Update, Delete)** dalam melindungi Data Pribadi (*Data at Rest*) menggunakan algoritma **kriptografi simetris Stream Cipher XOR**, sesuai materi kuliah **Kriptografi & Steganografi**.

---

## 1. Konsep Kriptografi yang Diimplementasikan

### A. Stream Cipher dengan Operasi XOR
Setiap byte data plaintext $P_i$ (UTF-8 / ASCII) dienkripsi satu per satu dengan byte *keystream* yang diulang secara siklik dari kunci rahasia $K$:

$$C_i = P_i \oplus K_{i \bmod |K|}$$

Karena operasi XOR bersifat simetris dan involutif ($A \oplus B \oplus B = A$), proses dekripsi menggunakan kunci yang sama persis:

$$P_i = C_i \oplus K_{i \bmod |K|}$$

Contoh verifikasi klasik (`HELLO` dengan kunci `XMCKL`):
- Plaintext ASCII: `72, 69, 76, 76, 79`
- Keystream ASCII: `88, 77, 67, 75, 76`
- Hasil XOR desimal: `16 (DLE), 8 (BS), 15 (SI), 7 (BEL), 3 (ETX)`
- Hasil Hex: `10080F0703` | Base64 tersimpan: `EAgPBwM=`

> **Mengapa hasil XOR disimpan dalam format Base64 di MySQL?**
> Byte mentah hasil XOR sering menghasilkan karakter kontrol non-cetak (ASCII `0–31` atau `127`) maupun byte biner non-UTF-8 yang dapat terpotong atau rusak bila langsung disimpan ke kolom teks SQL. Encoding **Base64** memastikan *ciphertext* tersimpan utuh di kolom `TEXT` MySQL.

### B. Perlindungan Data Pribadi & Key Management
Mengacu pada klasifikasi **UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (PDP)**, aplikasi mengelola data:
- **Bersifat Umum**: Nama lengkap dan identitas dasar.
- **Bersifat Spesifik**: Informasi kesehatan, informasi keuangan pribadi, NIK, telepon, dan catatan pribadi.

Seluruh field sensitif tersebut **dienkripsi di sisi aplikasi sebelum dikirim ke MySQL** (*Data at Rest*), dan **kunci asli tidak pernah disimpan di database**. Tabel `data_pribadi` hanya menyimpan potongan hash SHA-256 bersalt (`key_checksum`) untuk menandai apakah kunci yang dimasukkan pengguna saat *Read* cocok dengan kunci saat data dienkripsi. Jika kunci salah, sistem tetap menampilkan hasil dekripsi XOR mentah yang tampak acak/rusak sebagai simulasi nyata.

---

## 2. Struktur Direktori & Penjelasan Kode

```text
.
├── index.php                       # Redirect otomatis ke direktori public/
├── config/
│   └── database.php                # Konfigurasi koneksi PDO MySQL (mendukung env var & default XAMPP)
├── database/
│   ├── schema.sql                  # Skema DDL database db_kriptografi_xor
│   └── dump_db_kriptografi.sql     # File dump MySQL (struktur + data terenkripsi contoh)
├── src/
│   ├── StreamXorCipher.php         # Engine enkripsi, dekripsi, checksum kunci, & inspeksi bit-by-bit
│   └── PersonalDataRepository.php  # Repository CRUD MySQL, pencarian, rotasi kunci, seed, & log audit
├── public/
│   ├── index.php                   # Halaman utama antarmuka simulasi web
│   ├── api.php                     # Endpoint REST/JSON (POST + CSRF token) untuk CRUD & simulator XOR
│   └── assets/
│       ├── app.css                 # Stylesheet responsif, tabel sticky, & modal dialog modern
│       └── app.js                  # Logika UI interaktif, validasi form, & render aman (XSS-safe)
└── tests/
    └── run_tests.php               # Automated test suite (unit test Stream XOR + integrasi CRUD MySQL)
```

### Penjelasan Komponen Utama

1. **`src/StreamXorCipher.php`**
   - `encrypt($plaintext, $key)`: Mengonversi byte plaintext melalui `xorBytes()` lalu mengodekan hasil mentahnya ke Base64.
   - `decryptRaw($base64Ciphertext, $key)`: Memvalidasi format Base64 dan menerapkan operasi XOR balik untuk mengembalikan byte asli.
   - `decryptSafe($base64Ciphertext, $key)`: Menangani skenario **kunci salah** secara aman — apabila hasil byte bukan UTF-8 valid, teks tetap disanitasi agar JSON/UI tidak gagal dan menampilkan representasi aman.
   - `keyChecksum($key)`: Menghasilkan 16 karakter awal hash SHA-256 bersalt (`UNSIA-PDP-XOR-V1:`) untuk verifikasi kecocokan kunci tanpa menyimpan kunci asli di MySQL.
   - `inspectEncryption()` & `inspectDecryption()`: Menghasilkan rincian transformasi byte demi byte (desimal, biner 8-bit, heksadesimal, dan label karakter kontrol ASCII) untuk simulator edukatif.

2. **`src/PersonalDataRepository.php`**
   - `create($input, $key)`: Memvalidasi data masuk, mengenkripsi seluruh field pada `ENCRYPTED_FIELDS` (`nama_lengkap`, `nik`, `no_telepon`, `info_kesehatan`, `info_keuangan`, `catatan`), menyimpannya ke tabel `data_pribadi` via *Prepared Statement PDO*, dan mencatat aktivitas ke `log_simulasi_crud`.
   - `findAll($key, $search, $category)` & `findById($id, $key)`: Mengambil *ciphertext* dari MySQL lalu mendekripsinya di memori aplikasi. Pencarian teks dilakukan pada hasil dekripsi karena *ciphertext* di database tidak dapat dicari langsung dengan `LIKE`.
   - `update($id, $input, $key)`: Memperbarui seluruh field dengan mengenkripsi ulang nilai baru menggunakan Stream XOR.
   - `delete($id)`: Menghapus baris dari tabel `data_pribadi` dan mencatat log penghapusan.
   - `rotateKey($oldKey, $newKey)`: Mensimulasikan **Rotasi Kunci (KMS)** dalam satu transaksi MySQL (`beginTransaction` / `commit` / `rollBack`), mendekripsi baris yang cocok dengan kunci lama lalu mengenkripsinya ulang dengan kunci baru.
   - `seedSampleData($key, $resetFirst)`: Mengisi 4 data contoh simulasi UU PDP terenkripsi.

3. **`public/api.php`**
   - Menangani permintaan AJAX (`list`, `create`, `update`, `delete`, `rotate_key`, `seed`, `inspect_xor`) dengan proteksi token CSRF berbasis PHP session (`X-CSRF-Token`).

4. **`public/index.php`, `public/assets/app.css`, `public/assets/app.js`**
   - Menyediakan **3 tab utama**:
     1. **Simulasi CRUD MySQL**: Mendukung 3 mode tampilan (*Terdekripsi*, *Ciphertext MySQL At Rest*, dan *Bandingkan*), preset uji kunci (*Default*, *XMCKL*, dan *Kunci Salah*), modal Tambah/Ubah/Hapus, serta **Inspeksi XOR** per kolom record.
     2. **Simulator Stream XOR (Bit-by-Bit)**: Sandbox interaktif untuk menguji operasi XOR per byte (termasuk preset contoh klasik `HELLO` + `XMCKL`).
     3. **Log Audit & Arsitektur**: Menampilkan riwayat aktivitas CRUD dari MySQL beserta ringkasan konsep *Three States of Data*.

---

## 3. Panduan Menjalankan Aplikasi

### Prasyarat
- **PHP 8.0+** dengan ekstensi `pdo_mysql` aktif (sudah tersedia pada paket XAMPP).
- **MySQL** atau **MariaDB** (misalnya melalui XAMPP Control Panel).

### Langkah 1 — Unduh atau Clone Proyek
Sebagai contoh, simpan proyek di folder **Downloads** dengan nama `tugas-crud-mysql-stream-xor`:
- **Melalui Download ZIP:** Klik **Code → Download ZIP** di GitHub, ekstrak ke folder `Downloads`, lalu pastikan nama foldernya adalah `Downloads\tugas-crud-mysql-stream-xor` *(jika hasil ekstrak bernama `tugas-crud-mysql-stream-xor-main`, ubah namanya menjadi `tugas-crud-mysql-stream-xor` dan hindari folder ganda di dalamnya)*.
- **Melalui Git CLI:**
  ```bash
  cd ~/Downloads
  git clone https://github.com/YoiMiya04mei/tugas-crud-mysql-stream-xor.git
  ```

### Langkah 2 — Masuk ke Direktori Proyek di Terminal
Buka folder `Downloads\tugas-crud-mysql-stream-xor` di File Explorer, lalu ketik `cmd` atau `powershell` pada *address bar* Explorer, **atau** jalankan perintah berikut dari terminal:

**Command Prompt (`cmd.exe`):**
```cmd
cd /d "%USERPROFILE%\Downloads\tugas-crud-mysql-stream-xor"
```

**Windows PowerShell:**
```powershell
cd "$HOME\Downloads\tugas-crud-mysql-stream-xor"
```

### Langkah 3 — Jalankan MySQL & Impor Dump Database
Pastikan modul **MySQL** di **XAMPP Control Panel** sudah menyala (**Start** hingga berstatus hijau), lalu impor file dump:

**Opsi A — Melalui Command Prompt (`cmd.exe`):**
```cmd
C:\xampp\mysql\bin\mysql.exe -u root < "%USERPROFILE%\Downloads\tugas-crud-mysql-stream-xor\database\dump_db_kriptografi.sql"
```

**Opsi B — Melalui Windows PowerShell:**
```powershell
Get-Content "$HOME\Downloads\tugas-crud-mysql-stream-xor\database\dump_db_kriptografi.sql" -Raw | C:\xampp\mysql\bin\mysql.exe -u root
```
*(Jika terminal sudah berada di dalam folder proyek, cukup gunakan path relatif `database\dump_db_kriptografi.sql`. Di Linux/macOS atau Git Bash: `mysql -u root -p < database/dump_db_kriptografi.sql`.)*

**Opsi C — Melalui phpMyAdmin (Tanpa Terminal):**
1. Buka `http://localhost/phpmyadmin`.
2. Klik tab **Import**.
3. Pilih file `Downloads\tugas-crud-mysql-stream-xor\database\dump_db_kriptografi.sql`, lalu klik **Import / Go**.

### Langkah 4 — Sesuaikan Konfigurasi Database (Jika Diperlukan)
Secara default, `config/database.php` menggunakan konfigurasi standar XAMPP:
- Host: `127.0.0.1`
- Port: `3306`
- Database: `db_kriptografi_xor`
- Username: `root`
- Password: `""` (kosong)

Jika MySQL Anda menggunakan kredensial berbeda, ubah nilai default di `config/database.php` atau atur *environment variable* `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, dan `DB_PASS`.

### Langkah 5 — Jalankan Server Aplikasi

**Opsi A — Menggunakan PHP Built-in Server (Direkomendasikan):**
Jalankan perintah berikut sesuai terminal yang Anda pakai *(tetap berfungsi meski terminal belum berpindah dari `Users\<nama>`)**:

- **Command Prompt (`cmd.exe`):**
  ```cmd
  C:\xampp\php\php.exe -S 127.0.0.1:8000 -t "%USERPROFILE%\Downloads\tugas-crud-mysql-stream-xor\public"
  ```
- **Windows PowerShell:**
  ```powershell
  C:\xampp\php\php.exe -S 127.0.0.1:8000 -t "$HOME\Downloads\tugas-crud-mysql-stream-xor\public"
  ```

*(Jika terminal Anda sudah berada di dalam folder proyek, cukup jalankan `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public`.)*
Biarkan jendela terminal tetap terbuka selama server berjalan, lalu buka browser dan akses: **http://127.0.0.1:8000**

**Opsi B — Menggunakan Apache XAMPP (`htdocs`):**
1. Salin seluruh folder `tugas-crud-mysql-stream-xor` dari `Downloads` ke `C:\xampp\htdocs\tugas-crud-mysql-stream-xor` (misalnya lewat File Explorer atau PowerShell):
   ```powershell
   Copy-Item -Recurse -Force "$HOME\Downloads\tugas-crud-mysql-stream-xor" "C:\xampp\htdocs\tugas-crud-mysql-stream-xor"
   ```
2. Pastikan file `C:\xampp\htdocs\tugas-crud-mysql-stream-xor\public\index.php` benar-benar ada (jika belum disalin ke `htdocs`, Apache akan menampilkan `404 Not Found`).
3. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
4. Buka browser dan akses: **http://localhost/tugas-crud-mysql-stream-xor/public/**

### Langkah 6 — Cara Menguji Simulasi di Aplikasi
1. Pada panel **Manajemen Kunci Simetris Aktif**, kunci bawaan untuk 4 data dump awal adalah **`UNSIA-KRIPTO-2026`**.
2. Ubah **Mode Tampilan Data** ke **Ciphertext MySQL** atau **Bandingkan** untuk melihat bahwa isi kolom di database MySQL benar-benar berupa *ciphertext* Base64.
3. Klik **Uji Kunci Salah** untuk melihat simulasi saat seseorang mencoba membaca data tanpa kunci yang benar (status berubah menjadi **Kunci Salah** dan hasil dekripsi menjadi acak). Klik **Kunci Default** untuk mengembalikan pembacaan normal.
4. Uji proses **Create**, **Update**, **Inspeksi XOR**, **Delete**, dan **Rotasi Kunci (KMS)** langsung dari antarmuka.
5. Buka tab **2. Simulator Stream XOR (Bit-by-Bit)** dan klik **Muat Contoh Klasik (HELLO + XMCKL)** untuk memverifikasi perhitungan biner XOR.

### Pengujian Otomatis (Opsional)
Jalankan dari **Command Prompt (`cmd.exe`)** atau **PowerShell**:
```cmd
C:\xampp\php\php.exe "%USERPROFILE%\Downloads\tugas-crud-mysql-stream-xor\tests\run_tests.php"
```
*(Atau `C:\xampp\php\php.exe tests\run_tests.php` jika sudah berada di dalam folder proyek. Catatan: skrip uji akan mereset data contoh di `db_kriptografi_xor` setelah menguji seluruh alur CRUD.)*

---

## 4. Repositori GitHub

- **URL Repositori:** https://github.com/YoiMiya04mei/tugas-crud-mysql-stream-xor
