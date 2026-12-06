<?php

declare(strict_types=1);

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Simulasi CRUD MySQL &amp; Stream XOR — Perlindungan Data Pribadi</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <div id="live-announcer" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>

  <header class="site-header">
    <div class="container header-inner">
      <div class="brand-group">
        <span class="badge-course">Kriptografi &amp; Steganografi · Implementasi Stream XOR</span>
        <h1>Simulasi CRUD MySQL dengan Kriptografi Simetris Stream XOR</h1>
        <p class="subtitle">
          Perlindungan Data Pribadi (UU No. 27 Tahun 2022) — Data dienkripsi <em>byte-by-byte</em>
          dengan operasi <code>C = P ⊕ K</code> sebelum disimpan ke MySQL (<em>Data at Rest</em>).
        </p>
      </div>
      <div class="header-metrics" aria-label="Ringkasan status database">
        <div class="metric-pill">
          <span class="metric-label">Algoritma</span>
          <strong class="metric-value">Stream XOR + Base64</strong>
        </div>
        <div class="metric-pill">
          <span class="metric-label">Total Record</span>
          <strong class="metric-value" id="stat-total-records">0</strong>
        </div>
        <div class="metric-pill">
          <span class="metric-label">Kunci Cocok</span>
          <strong class="metric-value" id="stat-matched-records">0</strong>
        </div>
      </div>
    </div>
  </header>

  <main class="container main-content">
    <!-- Panel Kunci Simetris Aktif -->
    <section class="card key-bar" aria-labelledby="key-panel-title">
      <div class="key-bar-header">
        <div>
          <h2 id="key-panel-title">Manajemen Kunci Simetris Aktif</h2>
          <p class="section-desc">
            Kunci digunakan untuk proses <strong>Enkripsi (Create/Update)</strong> dan
            <strong>Dekripsi (Read)</strong>. Kunci asli tidak pernah disimpan di MySQL.
          </p>
        </div>
        <div class="key-presets" aria-label="Preset uji kunci">
          <button type="button" class="btn btn-ghost btn-sm" id="btn-key-default">
            Kunci Default
          </button>
          <button type="button" class="btn btn-ghost btn-sm" id="btn-key-slide">
            Kunci Slide (XMCKL)
          </button>
          <button type="button" class="btn btn-ghost btn-sm" id="btn-key-wrong">
            Uji Kunci Salah
          </button>
        </div>
      </div>

      <div class="key-controls-grid">
        <div class="field key-field">
          <label for="active-key">Kunci Rahasia (Keystream) <span aria-hidden="true">*</span></label>
          <span id="active-key-hint" class="hint">
            Gunakan kunci yang sama saat Read untuk mendekripsi data. Coba ubah kunci untuk melihat hasil XOR acak.
          </span>
          <div class="input-with-toggle">
            <input
              type="password"
              id="active-key"
              name="active_key"
              value="UNSIA-KRIPTO-2026"
              required
              minlength="1"
              autocomplete="off"
              autocorrect="off"
              autocapitalize="none"
              spellcheck="false"
              aria-describedby="active-key-hint"
              data-error="active-key-error"
            >
            <button
              type="button"
              id="toggle-active-key"
              class="btn btn-outline toggle-mask-btn"
              aria-pressed="false"
              aria-label="Tampilkan kunci rahasia"
            >
              Lihat
            </button>
          </div>
          <div id="active-key-error" class="error-msg">
            <span role="img" aria-label="Error">❌</span> Kunci rahasia wajib diisi minimal 1 karakter.
          </div>
        </div>

        <div class="key-actions">
          <button type="button" class="btn btn-primary" id="btn-read-refresh">
            Simulasi Read &amp; Dekripsi
          </button>
          <button type="button" class="btn btn-secondary" id="btn-open-rotate">
            Rotasi Kunci (KMS)
          </button>
          <button type="button" class="btn btn-outline" id="btn-seed-data">
            Muat Data Contoh
          </button>
        </div>
      </div>

      <div id="status-banner" class="status-banner" role="status" hidden></div>
    </section>

    <!-- Antarmuka Tab Utama -->
    <section class="tabs-section" aria-label="Workspace simulasi">
      <div class="tablist" role="tablist" aria-label="Menu simulasi aplikasi">
        <button
          type="button"
          role="tab"
          id="tab-crud"
          aria-selected="true"
          tabindex="0"
          data-panel="panel-crud"
        >
          1. Simulasi CRUD MySQL
        </button>
        <button
          type="button"
          role="tab"
          id="tab-simulator"
          aria-selected="false"
          tabindex="-1"
          data-panel="panel-simulator"
        >
          2. Simulator Stream XOR (Bit-by-Bit)
        </button>
        <button
          type="button"
          role="tab"
          id="tab-logs"
          aria-selected="false"
          tabindex="-1"
          data-panel="panel-logs"
        >
          3. Log Audit &amp; Arsitektur
        </button>
      </div>

      <!-- Tab Panel 1: Simulasi CRUD MySQL -->
      <div
        role="tabpanel"
        id="panel-crud"
        aria-labelledby="tab-crud"
        class="tabpanel"
      >
        <div class="card">
          <div class="toolbar">
            <search class="search-area">
              <form id="search-form" class="search-form">
                <div class="field-inline">
                  <label for="search-input">Cari Data (Hasil Dekripsi)</label>
                  <span id="search-hint" class="hint">Cari nama, NIK, atau kode rekam</span>
                  <input
                    type="search"
                    id="search-input"
                    name="search"
                    placeholder="Contoh: Raka atau PDP-001"
                    autocorrect="off"
                    autocapitalize="none"
                    spellcheck="false"
                    aria-describedby="search-hint"
                  >
                </div>

                <fieldset class="radio-fieldset">
                  <legend>Kategori UU PDP</legend>
                  <label class="radio-pill">
                    <input type="radio" name="filter_category" value="" checked>
                    <span>Semua</span>
                  </label>
                  <label class="radio-pill">
                    <input type="radio" name="filter_category" value="Umum">
                    <span>Umum</span>
                  </label>
                  <label class="radio-pill">
                    <input type="radio" name="filter_category" value="Spesifik">
                    <span>Spesifik</span>
                  </label>
                </fieldset>

                <button type="submit" class="btn btn-secondary">Terapkan Filter</button>
              </form>
            </search>

            <div class="toolbar-right">
              <fieldset class="radio-fieldset">
                <legend>Mode Tampilan Data</legend>
                <label class="radio-pill">
                  <input type="radio" name="view_mode" value="decrypted" checked>
                  <span>Terdekripsi</span>
                </label>
                <label class="radio-pill">
                  <input type="radio" name="view_mode" value="encrypted">
                  <span>Ciphertext MySQL</span>
                </label>
                <label class="radio-pill">
                  <input type="radio" name="view_mode" value="both">
                  <span>Bandingkan</span>
                </label>
              </fieldset>

              <button type="button" class="btn btn-primary" id="btn-open-create">
                + Tambah Data (CREATE)
              </button>
            </div>
          </div>

          <div
            tabindex="0"
            role="region"
            aria-labelledby="records-table-caption"
            class="table-wrapper"
          >
            <table class="data-table" id="records-table">
              <caption id="records-table-caption">
                Daftar Data Pribadi pada Tabel MySQL <code>data_pribadi</code>
              </caption>
              <thead>
                <tr>
                  <th scope="col">Kode Rekam</th>
                  <th scope="col">Kategori</th>
                  <th scope="col">Nama Lengkap</th>
                  <th scope="col">NIK</th>
                  <th scope="col">No. Telepon</th>
                  <th scope="col">Info Kesehatan</th>
                  <th scope="col">Info Keuangan</th>
                  <th scope="col">Catatan</th>
                  <th scope="col">Status Kunci</th>
                  <th scope="col">Aksi CRUD</th>
                </tr>
              </thead>
              <tbody id="records-tbody">
                <tr>
                  <td colspan="10" class="empty-cell">Memuat data dari MySQL...</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Tab Panel 2: Simulator Bit-by-Bit Stream XOR -->
      <div
        role="tabpanel"
        id="panel-simulator"
        aria-labelledby="tab-simulator"
        class="tabpanel"
        hidden
      >
        <div class="card">
          <div class="sim-header">
            <div>
              <h2>Simulator Operasi Stream XOR (Byte-by-Byte)</h2>
              <p class="section-desc">
                Visualisasikan konversi ASCII/UTF-8 ke biner 8-bit, pengulangan <em>keystream</em>,
                gerbang logika XOR (<code>⊕</code>), hingga hasil Base64 dan karakter kontrol ASCII.
              </p>
            </div>
            <button type="button" class="btn btn-outline" id="btn-load-slide-example">
              Muat Contoh Klasik (HELLO + XMCKL)
            </button>
          </div>

          <form id="xor-sim-form" class="sim-form" novalidate>
            <fieldset class="radio-fieldset">
              <legend>Mode Simulasi</legend>
              <label class="radio-pill">
                <input type="radio" name="sim_mode" value="encrypt" checked>
                <span>Enkripsi (Plaintext → XOR → Base64)</span>
              </label>
              <label class="radio-pill">
                <input type="radio" name="sim_mode" value="decrypt">
                <span>Dekripsi (Base64 → XOR → Plaintext)</span>
              </label>
            </fieldset>

            <div class="sim-inputs-grid">
              <div class="field">
                <label for="sim-text">Teks Masukan (Plaintext / Base64 Ciphertext) <span aria-hidden="true">*</span></label>
                <span id="sim-text-hint" class="hint">Masukkan teks biasa (mode Enkripsi) atau string Base64 (mode Dekripsi).</span>
                <input
                  type="text"
                  id="sim-text"
                  name="sim_text"
                  value="HELLO"
                  required
                  autocorrect="off"
                  autocapitalize="none"
                  spellcheck="false"
                  aria-describedby="sim-text-hint"
                  data-error="sim-text-error"
                >
                <div id="sim-text-error" class="error-msg">
                  <span role="img" aria-label="Error">❌</span> Teks masukan tidak boleh kosong.
                </div>
              </div>

              <div class="field">
                <label for="sim-key">Kunci Stream XOR <span aria-hidden="true">*</span></label>
                <span id="sim-key-hint" class="hint">Jika panjang kunci lebih pendek dari teks, kunci diulang secara siklik.</span>
                <input
                  type="text"
                  id="sim-key"
                  name="sim_key"
                  value="XMCKL"
                  required
                  autocorrect="off"
                  autocapitalize="none"
                  spellcheck="false"
                  aria-describedby="sim-key-hint"
                  data-error="sim-key-error"
                >
                <div id="sim-key-error" class="error-msg">
                  <span role="img" aria-label="Error">❌</span> Kunci simulasi wajib diisi.
                </div>
              </div>
            </div>

            <div class="sim-submit-row">
              <button type="submit" class="btn btn-primary">Jalankan Simulasi XOR</button>
            </div>
          </form>

          <div id="sim-output-summary" class="sim-summary-grid" aria-live="polite"></div>

          <div
            tabindex="0"
            role="region"
            aria-labelledby="sim-steps-caption"
            class="table-wrapper"
          >
            <table class="data-table sim-steps-table" id="sim-steps-table">
              <caption id="sim-steps-caption">Rincian Perhitungan XOR Per Byte</caption>
              <thead>
                <tr>
                  <th scope="col">Indeks (i)</th>
                  <th scope="col">Input</th>
                  <th scope="col">Desimal</th>
                  <th scope="col">Biner Input</th>
                  <th scope="col">Keystream</th>
                  <th scope="col">Biner Kunci</th>
                  <th scope="col">Biner Hasil (⊕)</th>
                  <th scope="col">Desimal Hasil</th>
                  <th scope="col">Hex</th>
                  <th scope="col">Label ASCII</th>
                </tr>
              </thead>
              <tbody id="sim-steps-tbody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Tab Panel 3: Log Audit & Arsitektur -->
      <div
        role="tabpanel"
        id="panel-logs"
        aria-labelledby="tab-logs"
        class="tabpanel"
        hidden
      >
        <div class="arch-grid">
          <article class="card">
            <h2>Alur Perlindungan Data (Three States of Data)</h2>
            <ol class="arch-list">
              <li>
                <strong>Data in Use (Form Aplikasi):</strong> Pengguna memasukkan data pribadi
                umum dan spesifik (UU No. 27/2022 PDP) dalam bentuk plaintext.
              </li>
              <li>
                <strong>Proses Enkripsi (Stream XOR):</strong> Sebelum query <code>INSERT</code> /
                <code>UPDATE</code> dikirim ke MySQL, PHP menjalankan
                <code>C[i] = P[i] ⊕ K[i mod |K|]</code> lalu mengodekan byte mentah ke Base64.
              </li>
              <li>
                <strong>Data at Rest (Database MySQL):</strong> Kolom sensitif pada tabel
                <code>data_pribadi</code> hanya menyimpan ciphertext Base64 dan potongan hash
                SHA-256 bersalt (<code>key_checksum</code>), bukan kunci asli.
              </li>
              <li>
                <strong>Proses Read &amp; Dekripsi:</strong> Saat data dibaca dari MySQL, aplikasi
                menerapkan operasi invers <code>P[i] = C[i] ⊕ K[i mod |K|]</code> di memori.
              </li>
            </ol>
          </article>

          <article class="card">
            <h2>Log Aktivitas Simulasi CRUD (MySQL)</h2>
            <div
              tabindex="0"
              role="region"
              aria-labelledby="logs-table-caption"
              class="table-wrapper"
            >
              <table class="data-table" id="logs-table">
                <caption id="logs-table-caption">Riwayat 15 operasi terbaru pada <code>log_simulasi_crud</code></caption>
                <thead>
                  <tr>
                    <th scope="col">Waktu</th>
                    <th scope="col">Aksi</th>
                    <th scope="col">Kode Rekam</th>
                    <th scope="col">Ringkasan</th>
                    <th scope="col">Cuplikan Ciphertext</th>
                  </tr>
                </thead>
                <tbody id="logs-tbody"></tbody>
              </table>
            </div>
          </article>
        </div>
      </div>
    </section>
  </main>

  <!-- Modal Create / Update -->
  <dialog id="crud-dialog" aria-labelledby="crud-dialog-title">
    <div class="dialog-card">
      <div class="dialog-header">
        <h1 id="crud-dialog-title">Tambah Data Pribadi</h1>
        <button type="button" class="btn btn-ghost btn-sm" id="btn-close-crud" aria-label="Tutup dialog">
          Tutup
        </button>
      </div>

      <form id="crud-form" method="dialog" novalidate>
        <input type="hidden" id="crud-id" name="id" value="">

        <div class="form-grid">
          <div class="field">
            <label for="crud-kode">Kode Rekam (Opsional saat Tambah)</label>
            <span id="crud-kode-hint" class="hint">Contoh: PDP-005. Kosongkan untuk otomatis.</span>
            <input
              type="text"
              id="crud-kode"
              name="kode_rekam"
              maxlength="24"
              pattern="[A-Za-z0-9\-]{3,24}"
              autocorrect="off"
              autocapitalize="characters"
              spellcheck="false"
              aria-describedby="crud-kode-hint"
              data-error="crud-kode-error"
            >
            <div id="crud-kode-error" class="error-msg">
              <span role="img" aria-label="Error">❌</span> Gunakan 3–24 karakter huruf, angka, atau tanda hubung (-).
            </div>
          </div>

          <fieldset class="radio-fieldset">
            <legend>Kategori Data (UU No. 27/2022 PDP) <span aria-hidden="true">*</span></legend>
            <label class="radio-pill">
              <input type="radio" name="kategori_data" value="Spesifik" checked>
              <span>Spesifik (Kesehatan/Keuangan)</span>
            </label>
            <label class="radio-pill">
              <input type="radio" name="kategori_data" value="Umum">
              <span>Umum (Identitas Dasar)</span>
            </label>
          </fieldset>
        </div>

        <div class="field">
          <label for="crud-nama">Nama Lengkap <span aria-hidden="true">*</span></label>
          <span id="crud-nama-hint" class="hint">Akan dienkripsi dengan Stream XOR sebelum disimpan ke MySQL.</span>
          <input
            type="text"
            id="crud-nama"
            name="nama_lengkap"
            required
            maxlength="120"
            autocomplete="name"
            aria-describedby="crud-nama-hint"
            data-error="crud-nama-error"
          >
          <div id="crud-nama-error" class="error-msg">
            <span role="img" aria-label="Error">❌</span> Nama lengkap wajib diisi (maksimal 120 karakter).
          </div>
        </div>

        <div class="form-grid">
          <div class="field">
            <label for="crud-nik">NIK / Nomor Identitas <span aria-hidden="true">*</span></label>
            <span id="crud-nik-hint" class="hint">Masukkan 8–20 digit angka tanpa spasi.</span>
            <input
              type="text"
              id="crud-nik"
              name="nik"
              required
              inputmode="numeric"
              pattern="\d{8,20}"
              maxlength="20"
              autocorrect="off"
              spellcheck="false"
              aria-describedby="crud-nik-hint"
              data-error="crud-nik-error"
            >
            <div id="crud-nik-error" class="error-msg">
              <span role="img" aria-label="Error">❌</span> NIK harus berisi 8 hingga 20 digit angka.
            </div>
          </div>

          <div class="field">
            <label for="crud-telepon">Nomor Telepon <span aria-hidden="true">*</span></label>
            <span id="crud-telepon-hint" class="hint">Contoh: 081234567890 (6–20 karakter).</span>
            <input
              type="tel"
              id="crud-telepon"
              name="no_telepon"
              required
              inputmode="tel"
              pattern="[0-9+\-\s]{6,20}"
              maxlength="20"
              autocomplete="tel"
              aria-describedby="crud-telepon-hint"
              data-error="crud-telepon-error"
            >
            <div id="crud-telepon-error" class="error-msg">
              <span role="img" aria-label="Error">❌</span> Masukkan nomor telepon valid (6–20 angka/+/-).
            </div>
          </div>
        </div>

        <div class="field">
          <label for="crud-kesehatan">Informasi Kesehatan (Data Spesifik)</label>
          <span id="crud-kesehatan-hint" class="hint">Contoh: Riwayat alergi, golongan darah, atau tanda "-" jika kosong.</span>
          <input
            type="text"
            id="crud-kesehatan"
            name="info_kesehatan"
            maxlength="255"
            aria-describedby="crud-kesehatan-hint"
          >
        </div>

        <div class="field">
          <label for="crud-keuangan">Informasi Keuangan Pribadi (Data Spesifik)</label>
          <span id="crud-keuangan-hint" class="hint">Contoh: Nomor rekening tersamarkan, NPWP, atau "-".</span>
          <input
            type="text"
            id="crud-keuangan"
            name="info_keuangan"
            maxlength="255"
            aria-describedby="crud-keuangan-hint"
          >
        </div>

        <div class="field">
          <label for="crud-catatan">Catatan Tambahan</label>
          <span id="crud-catatan-hint" class="hint">Keterangan opsional terkait persetujuan atau konteks pemrosesan data.</span>
          <textarea
            id="crud-catatan"
            name="catatan"
            rows="2"
            maxlength="500"
            aria-describedby="crud-catatan-hint"
          ></textarea>
        </div>

        <div class="dialog-actions">
          <button type="button" class="btn btn-ghost" id="btn-cancel-crud">Batal</button>
          <button type="submit" class="btn btn-primary" id="btn-submit-crud">
            Enkripsi &amp; Simpan ke MySQL
          </button>
        </div>
      </form>
    </div>
  </dialog>

  <!-- Modal Konfirmasi Hapus (DELETE) -->
  <dialog id="delete-dialog" aria-labelledby="delete-dialog-title">
    <div class="dialog-card dialog-card-sm">
      <h1 id="delete-dialog-title">Hapus Data dari MySQL?</h1>
      <p id="delete-dialog-desc" class="section-desc">
        Record <strong id="delete-target-code">-</strong> akan dihapus permanen dari tabel
        <code>data_pribadi</code>. Tindakan ini tidak dapat dibatalkan.
      </p>
      <form method="dialog" id="delete-form" class="dialog-actions">
        <button type="submit" value="cancel" class="btn btn-outline" autofocus>Batal</button>
        <button type="submit" value="confirm" class="btn btn-danger">Ya, Hapus Permanen</button>
      </form>
    </div>
  </dialog>

  <!-- Modal Rotasi Kunci -->
  <dialog id="rotate-dialog" aria-labelledby="rotate-dialog-title">
    <div class="dialog-card dialog-card-sm">
      <div class="dialog-header">
        <h1 id="rotate-dialog-title">Rotasi Kunci Enkripsi (KMS)</h1>
        <button type="button" class="btn btn-ghost btn-sm" id="btn-close-rotate" aria-label="Tutup dialog">
          Tutup
        </button>
      </div>
      <p class="section-desc">
        Mendekripsi seluruh record yang cocok dengan kunci lama lalu mengenkripsinya ulang
        menggunakan kunci baru dalam satu transaksi MySQL.
      </p>
      <form id="rotate-form" novalidate>
        <div class="field">
          <label for="rotate-old-key">Kunci Lama <span aria-hidden="true">*</span></label>
          <span id="rotate-old-hint" class="hint">Harus sesuai dengan kunci saat data dienkripsi.</span>
          <input
            type="text"
            id="rotate-old-key"
            name="old_key"
            required
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
            aria-describedby="rotate-old-hint"
            data-error="rotate-old-error"
          >
          <div id="rotate-old-error" class="error-msg">
            <span role="img" aria-label="Error">❌</span> Kunci lama wajib diisi.
          </div>
        </div>

        <div class="field">
          <label for="rotate-new-key">Kunci Baru <span aria-hidden="true">*</span></label>
          <span id="rotate-new-hint" class="hint">Gunakan kunci yang berbeda dari kunci lama.</span>
          <input
            type="text"
            id="rotate-new-key"
            name="new_key"
            required
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
            aria-describedby="rotate-new-hint"
            data-error="rotate-new-error"
          >
          <div id="rotate-new-error" class="error-msg">
            <span role="img" aria-label="Error">❌</span> Kunci baru wajib diisi.
          </div>
        </div>

        <div class="dialog-actions">
          <button type="button" class="btn btn-ghost" id="btn-cancel-rotate">Batal</button>
          <button type="submit" class="btn btn-primary">Jalankan Rotasi Kunci</button>
        </div>
      </form>
    </div>
  </dialog>

  <!-- Modal Inspektor XOR per Record -->
  <dialog id="inspector-dialog" aria-labelledby="inspector-dialog-title">
    <div class="dialog-card">
      <div class="dialog-header">
        <h1 id="inspector-dialog-title">Inspeksi Stream XOR Record</h1>
        <button type="button" class="btn btn-ghost btn-sm" id="btn-close-inspector" aria-label="Tutup inspektor">
          Tutup
        </button>
      </div>
      <p id="inspector-subtitle" class="section-desc"></p>
      <div class="field">
        <label for="inspector-field">Pilih Kolom Terenkripsi untuk Diinspeksi</label>
        <select id="inspector-field" name="inspector_field">
          <option value="nama_lengkap">Nama Lengkap (nama_lengkap_enc)</option>
          <option value="nik">NIK (nik_enc)</option>
          <option value="no_telepon">No. Telepon (no_telepon_enc)</option>
          <option value="info_kesehatan">Info Kesehatan (info_kesehatan_enc)</option>
          <option value="info_keuangan">Info Keuangan (info_keuangan_enc)</option>
          <option value="catatan">Catatan (catatan_enc)</option>
        </select>
      </div>
      <div id="inspector-meta" class="sim-summary-grid"></div>
      <div
        tabindex="0"
        role="region"
        aria-labelledby="inspector-steps-caption"
        class="table-wrapper"
      >
        <table class="data-table sim-steps-table">
          <caption id="inspector-steps-caption">Transformasi Byte Stream XOR (Plaintext ↔ Ciphertext)</caption>
          <thead>
            <tr>
              <th scope="col">i</th>
              <th scope="col">Plaintext</th>
              <th scope="col">Biner Plaintext</th>
              <th scope="col">Keystream</th>
              <th scope="col">Biner Kunci</th>
              <th scope="col">Biner Cipher (⊕)</th>
              <th scope="col">Desimal</th>
              <th scope="col">Hex</th>
              <th scope="col">ASCII</th>
            </tr>
          </thead>
          <tbody id="inspector-tbody"></tbody>
        </table>
      </div>
      <div class="dialog-actions">
        <button type="button" class="btn btn-primary" id="btn-done-inspector">Selesai</button>
      </div>
    </div>
  </dialog>

  <script>
    window.APP_CONFIG = {
      csrfToken: <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>
    };
  </script>
  <script src="assets/app.js"></script>
</body>
</html>
