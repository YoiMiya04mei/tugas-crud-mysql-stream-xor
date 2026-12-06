<?php

declare(strict_types=1);

require_once __DIR__ . '/StreamXorCipher.php';

/**
 * Repository CRUD untuk mengelola tabel `data_pribadi` dan `log_simulasi_crud`
 * di MySQL dengan enkripsi simetris Stream XOR pada seluruh kolom sensitif.
 */
final class PersonalDataRepository
{
    /**
     * Daftar field sensitif yang dienkripsi sebelum disimpan ke MySQL.
     * Setiap field dipetakan ke kolom `{field}_enc`.
     */
    public const ENCRYPTED_FIELDS = [
        'nama_lengkap',
        'nik',
        'no_telepon',
        'info_kesehatan',
        'info_keuangan',
        'catatan',
    ];

    private const ALLOWED_CATEGORIES = ['Umum', 'Spesifik'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Mengambil semua record terenkripsi dari MySQL lalu mendekripsinya
     * di sisi aplikasi menggunakan kunci aktif.
     */
    public function findAll(string $key, string $search = '', string $category = ''): array
    {
        $sql = 'SELECT * FROM `data_pribadi`';
        $params = [];

        if ($category !== '' && in_array($category, self::ALLOWED_CATEGORIES, true)) {
            $sql .= ' WHERE `kategori_data` = :kategori';
            $params[':kategori'] = $category;
        }

        $sql .= ' ORDER BY `id` DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $records = [];
        $needle = mb_strtolower(trim($search), 'UTF-8');

        foreach ($rows as $row) {
            $record = $this->hydrateRecord($row, $key);
            if ($needle !== '' && !$this->matchesSearch($record, $needle)) {
                continue;
            }
            $records[] = $record;
        }

        return $records;
    }

    /**
     * Mengambil satu record berdasarkan ID dan mendekripsinya dengan kunci aktif.
     */
    public function findById(int $id, string $key): ?array
    {
        $row = $this->findRawById($id);
        return $row ? $this->hydrateRecord($row, $key) : null;
    }

    /**
     * Operasi CREATE: memvalidasi input, mengenkripsi semua field sensitif
     * dengan Stream XOR, lalu menyimpannya ke MySQL.
     */
    public function create(array $input, string $key): array
    {
        $clean = $this->validateInput($input);
        $encrypted = $this->encryptFields($clean, $key);
        $kodeRekam = $this->resolveRecordCode($input['kode_rekam'] ?? '');
        $checksum = StreamXorCipher::keyChecksum($key);

        $sql = 'INSERT INTO `data_pribadi` (
            `kode_rekam`, `kategori_data`,
            `nama_lengkap_enc`, `nik_enc`, `no_telepon_enc`,
            `info_kesehatan_enc`, `info_keuangan_enc`, `catatan_enc`,
            `algoritma`, `key_checksum`
        ) VALUES (
            :kode_rekam, :kategori_data,
            :nama_lengkap_enc, :nik_enc, :no_telepon_enc,
            :info_kesehatan_enc, :info_keuangan_enc, :catatan_enc,
            :algoritma, :key_checksum
        )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':kode_rekam' => $kodeRekam,
            ':kategori_data' => $clean['kategori_data'],
            ':nama_lengkap_enc' => $encrypted['nama_lengkap_enc'],
            ':nik_enc' => $encrypted['nik_enc'],
            ':no_telepon_enc' => $encrypted['no_telepon_enc'],
            ':info_kesehatan_enc' => $encrypted['info_kesehatan_enc'],
            ':info_keuangan_enc' => $encrypted['info_keuangan_enc'],
            ':catatan_enc' => $encrypted['catatan_enc'],
            ':algoritma' => 'STREAM-XOR-BASE64',
            ':key_checksum' => $checksum,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->writeLog(
            'CREATE',
            $kodeRekam,
            sprintf('Menambahkan data pribadi terenkripsi (%s)', $clean['kategori_data']),
            $encrypted['nama_lengkap_enc']
        );

        return $this->findById($newId, $key) ?? [];
    }

    /**
     * Operasi UPDATE: memperbarui record yang ada dengan mengenkripsi ulang
     * seluruh nilai baru menggunakan Stream XOR sebelum ditulis ke MySQL.
     */
    public function update(int $id, array $input, string $key): array
    {
        $existing = $this->findRawById($id);
        if (!$existing) {
            throw new RuntimeException('Data dengan ID tersebut tidak ditemukan.');
        }

        $clean = $this->validateInput($input);
        $encrypted = $this->encryptFields($clean, $key);
        $checksum = StreamXorCipher::keyChecksum($key);

        $sql = 'UPDATE `data_pribadi` SET
            `kategori_data` = :kategori_data,
            `nama_lengkap_enc` = :nama_lengkap_enc,
            `nik_enc` = :nik_enc,
            `no_telepon_enc` = :no_telepon_enc,
            `info_kesehatan_enc` = :info_kesehatan_enc,
            `info_keuangan_enc` = :info_keuangan_enc,
            `catatan_enc` = :catatan_enc,
            `key_checksum` = :key_checksum
        WHERE `id` = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':kategori_data' => $clean['kategori_data'],
            ':nama_lengkap_enc' => $encrypted['nama_lengkap_enc'],
            ':nik_enc' => $encrypted['nik_enc'],
            ':no_telepon_enc' => $encrypted['no_telepon_enc'],
            ':info_kesehatan_enc' => $encrypted['info_kesehatan_enc'],
            ':info_keuangan_enc' => $encrypted['info_keuangan_enc'],
            ':catatan_enc' => $encrypted['catatan_enc'],
            ':key_checksum' => $checksum,
            ':id' => $id,
        ]);

        $this->writeLog(
            'UPDATE',
            $existing['kode_rekam'],
            sprintf('Memperbarui & mengenkripsi ulang data (%s)', $clean['kategori_data']),
            $encrypted['nama_lengkap_enc']
        );

        return $this->findById($id, $key) ?? [];
    }

    /**
     * Operasi DELETE: menghapus record dari tabel `data_pribadi`.
     */
    public function delete(int $id): bool
    {
        $existing = $this->findRawById($id);
        if (!$existing) {
            return false;
        }

        $stmt = $this->pdo->prepare('DELETE FROM `data_pribadi` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);

        $this->writeLog(
            'DELETE',
            $existing['kode_rekam'],
            'Menghapus record data pribadi dari MySQL',
            $existing['nama_lengkap_enc']
        );

        return $stmt->rowCount() > 0;
    }

    /**
     * Rotasi Kunci (Key Management): mendekripsi baris yang cocok dengan kunci lama
     * lalu mengenkripsinya ulang dengan kunci baru dalam satu transaksi MySQL.
     */
    public function rotateKey(string $oldKey, string $newKey): array
    {
        $oldChecksum = StreamXorCipher::keyChecksum($oldKey);
        $newChecksum = StreamXorCipher::keyChecksum($newKey);

        if ($oldKey === $newKey) {
            throw new InvalidArgumentException('Kunci baru harus berbeda dari kunci lama.');
        }

        $this->pdo->beginTransaction();
        try {
            $rows = $this->pdo->query('SELECT * FROM `data_pribadi` ORDER BY `id` ASC')->fetchAll();
            $rotated = 0;
            $skipped = 0;

            $updateStmt = $this->pdo->prepare(
                'UPDATE `data_pribadi` SET
                    `nama_lengkap_enc` = :nama_lengkap_enc,
                    `nik_enc` = :nik_enc,
                    `no_telepon_enc` = :no_telepon_enc,
                    `info_kesehatan_enc` = :info_kesehatan_enc,
                    `info_keuangan_enc` = :info_keuangan_enc,
                    `catatan_enc` = :catatan_enc,
                    `key_checksum` = :key_checksum
                WHERE `id` = :id'
            );

            foreach ($rows as $row) {
                if (!hash_equals($row['key_checksum'], $oldChecksum)) {
                    $skipped++;
                    continue;
                }

                $plainValues = [];
                foreach (self::ENCRYPTED_FIELDS as $field) {
                    $plainValues[$field] = StreamXorCipher::decryptRaw($row[$field . '_enc'], $oldKey);
                }

                $reEncrypted = $this->encryptFields($plainValues, $newKey);
                $updateStmt->execute([
                    ':nama_lengkap_enc' => $reEncrypted['nama_lengkap_enc'],
                    ':nik_enc' => $reEncrypted['nik_enc'],
                    ':no_telepon_enc' => $reEncrypted['no_telepon_enc'],
                    ':info_kesehatan_enc' => $reEncrypted['info_kesehatan_enc'],
                    ':info_keuangan_enc' => $reEncrypted['info_keuangan_enc'],
                    ':catatan_enc' => $reEncrypted['catatan_enc'],
                    ':key_checksum' => $newChecksum,
                    ':id' => $row['id'],
                ]);
                $rotated++;
            }

            if ($rotated > 0) {
                $this->writeLog(
                    'ROTATE_KEY',
                    null,
                    sprintf('Rotasi kunci berhasil pada %d record (%d dilewati)', $rotated, $skipped),
                    null
                );
            }

            $this->pdo->commit();

            return [
                'rotated' => $rotated,
                'skipped' => $skipped,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengisi data contoh simulasi perlindungan data pribadi (UU No. 27/2022 PDP).
     */
    public function seedSampleData(string $key, bool $resetFirst = false): int
    {
        $samples = [
            [
                'kode_rekam' => 'PDP-001',
                'kategori_data' => 'Spesifik',
                'nama_lengkap' => 'Raka Pratama Wijaya',
                'nik' => '3174051208990001',
                'no_telepon' => '081234567890',
                'info_kesehatan' => 'Riwayat Asma Ringan (Gol. Darah O+)',
                'info_keuangan' => 'Rek. BCA ****4821 - Gaji Bulanan Rp8.500.000',
                'catatan' => 'Data simulasi pasien & nasabah (UU PDP Pasal 4 ayat 2)',
            ],
            [
                'kode_rekam' => 'PDP-002',
                'kategori_data' => 'Spesifik',
                'nama_lengkap' => 'Siti Nurhaliza Putri',
                'nik' => '3273014503010004',
                'no_telepon' => '085698765432',
                'info_kesehatan' => 'Alergi Penisilin - Vaksinasi Lengkap',
                'info_keuangan' => 'NPWP 09.254.294.3-407.000 - Limit Kredit Rp15.000.000',
                'catatan' => 'Klaim asuransi rawat jalan terverifikasi',
            ],
            [
                'kode_rekam' => 'PDP-003',
                'kategori_data' => 'Umum',
                'nama_lengkap' => 'Budi Santoso',
                'nik' => '3578092107950002',
                'no_telepon' => '081900112233',
                'info_kesehatan' => 'Tidak ada catatan medis khusus',
                'info_keuangan' => 'Belum terhubung rekening payroll',
                'catatan' => 'WNI - Belum Kawin - Karyawan Swasta',
            ],
            [
                'kode_rekam' => 'PDP-004',
                'kategori_data' => 'Spesifik',
                'nama_lengkap' => 'Dewi Lestari Anggraini',
                'nik' => '3374126409980007',
                'no_telepon' => '082144556677',
                'info_kesehatan' => 'Pemeriksaan Mata Minus (-1.50 D)',
                'info_keuangan' => 'Rek. Mandiri ****9012 - Tabungan Pendidikan',
                'catatan' => 'Persetujuan pemrosesan data telah ditandatangani',
            ],
        ];

        if ($resetFirst) {
            // DDL (ALTER TABLE) menyebabkan implicit commit di MySQL, sehingga dijalankan di luar transaksi.
            $this->pdo->exec('DELETE FROM `data_pribadi`');
            $this->pdo->exec('ALTER TABLE `data_pribadi` AUTO_INCREMENT = 1');
        }

        $this->pdo->beginTransaction();
        try {
            $inserted = 0;
            foreach ($samples as $sample) {
                $exists = $this->pdo->prepare('SELECT id FROM `data_pribadi` WHERE `kode_rekam` = :kode');
                $exists->execute([':kode' => $sample['kode_rekam']]);
                if ($exists->fetchColumn()) {
                    continue;
                }

                $this->createSampleRow($sample, $key);
                $inserted++;
            }

            if ($inserted > 0) {
                $this->writeLog(
                    'SEED',
                    null,
                    sprintf('Memuat %d data contoh terenkripsi ke MySQL', $inserted),
                    null
                );
            }

            $this->pdo->commit();
            return $inserted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengambil log riwayat operasi simulasi CRUD terbaru.
     */
    public function getLogs(int $limit = 15): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM `log_simulasi_crud` ORDER BY `id` DESC LIMIT :limit');
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Mencatat log operasi READ ketika pengguna membaca/memeriksa tabel.
     */
    public function logReadSimulation(int $count, bool $keyMatchedAll): void
    {
        $this->writeLog(
            'READ',
            null,
            sprintf(
                'Membaca & mendekripsi %d record dari MySQL (%s)',
                $count,
                $keyMatchedAll ? 'semua kunci cocok' : 'terdapat kunci tidak cocok'
            ),
            null
        );
    }

    private function createSampleRow(array $sample, string $key): void
    {
        $encrypted = $this->encryptFields($sample, $key);
        $stmt = $this->pdo->prepare(
            'INSERT INTO `data_pribadi` (
                `kode_rekam`, `kategori_data`,
                `nama_lengkap_enc`, `nik_enc`, `no_telepon_enc`,
                `info_kesehatan_enc`, `info_keuangan_enc`, `catatan_enc`,
                `algoritma`, `key_checksum`
            ) VALUES (
                :kode_rekam, :kategori_data,
                :nama_lengkap_enc, :nik_enc, :no_telepon_enc,
                :info_kesehatan_enc, :info_keuangan_enc, :catatan_enc,
                :algoritma, :key_checksum
            )'
        );
        $stmt->execute([
            ':kode_rekam' => $sample['kode_rekam'],
            ':kategori_data' => $sample['kategori_data'],
            ':nama_lengkap_enc' => $encrypted['nama_lengkap_enc'],
            ':nik_enc' => $encrypted['nik_enc'],
            ':no_telepon_enc' => $encrypted['no_telepon_enc'],
            ':info_kesehatan_enc' => $encrypted['info_kesehatan_enc'],
            ':info_keuangan_enc' => $encrypted['info_keuangan_enc'],
            ':catatan_enc' => $encrypted['catatan_enc'],
            ':algoritma' => 'STREAM-XOR-BASE64',
            ':key_checksum' => StreamXorCipher::keyChecksum($key),
        ]);
    }

    private function findRawById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM `data_pribadi` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function hydrateRecord(array $row, string $key): array
    {
        $encrypted = [];
        $decrypted = [];
        $hasInvalidUtf8 = false;

        foreach (self::ENCRYPTED_FIELDS as $field) {
            $cipher = (string) $row[$field . '_enc'];
            $encrypted[$field] = $cipher;
            $dec = StreamXorCipher::decryptSafe($cipher, $key);
            $decrypted[$field] = $dec['text'];
            $decrypted[$field . '_hex'] = $dec['hex'];
            if (!$dec['is_valid_utf8']) {
                $hasInvalidUtf8 = true;
            }
        }

        $keyMatched = hash_equals((string) $row['key_checksum'], StreamXorCipher::keyChecksum($key));

        return [
            'id' => (int) $row['id'],
            'kode_rekam' => (string) $row['kode_rekam'],
            'kategori_data' => (string) $row['kategori_data'],
            'algoritma' => (string) $row['algoritma'],
            'key_checksum' => (string) $row['key_checksum'],
            'key_matched' => $keyMatched,
            'is_readable' => $keyMatched && !$hasInvalidUtf8,
            'encrypted' => $encrypted,
            'decrypted' => $decrypted,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    private function encryptFields(array $plainValues, string $key): array
    {
        $encrypted = [];
        foreach (self::ENCRYPTED_FIELDS as $field) {
            $value = (string) ($plainValues[$field] ?? '');
            $encrypted[$field . '_enc'] = StreamXorCipher::encrypt($value, $key);
        }
        return $encrypted;
    }

    private function validateInput(array $input): array
    {
        $kategori = trim((string) ($input['kategori_data'] ?? 'Spesifik'));
        if (!in_array($kategori, self::ALLOWED_CATEGORIES, true)) {
            throw new InvalidArgumentException('Kategori data harus bernilai "Umum" atau "Spesifik".');
        }

        $nama = trim((string) ($input['nama_lengkap'] ?? ''));
        if ($nama === '' || mb_strlen($nama, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Nama lengkap wajib diisi (maksimal 120 karakter).');
        }

        $nik = trim((string) ($input['nik'] ?? ''));
        if (!preg_match('/^\d{8,20}$/', $nik)) {
            throw new InvalidArgumentException('NIK harus terdiri dari 8 hingga 20 digit angka.');
        }

        $telepon = trim((string) ($input['no_telepon'] ?? ''));
        if (!preg_match('/^[0-9+\-\s]{6,20}$/', $telepon)) {
            throw new InvalidArgumentException('Nomor telepon harus 6–20 karakter angka/+/-.');
        }

        $kesehatan = trim((string) ($input['info_kesehatan'] ?? ''));
        $keuangan = trim((string) ($input['info_keuangan'] ?? ''));
        $catatan = trim((string) ($input['catatan'] ?? ''));

        if ($kesehatan === '') {
            $kesehatan = '-';
        }
        if ($keuangan === '') {
            $keuangan = '-';
        }
        if ($catatan === '') {
            $catatan = '-';
        }

        return [
            'kategori_data' => $kategori,
            'nama_lengkap' => $nama,
            'nik' => $nik,
            'no_telepon' => $telepon,
            'info_kesehatan' => $kesehatan,
            'info_keuangan' => $keuangan,
            'catatan' => $catatan,
        ];
    }

    private function resolveRecordCode(string $requestedCode): string
    {
        $trimmed = strtoupper(trim($requestedCode));
        if ($trimmed !== '') {
            if (!preg_match('/^[A-Z0-9\-]{3,24}$/', $trimmed)) {
                throw new InvalidArgumentException('Kode rekam hanya boleh berisi huruf, angka, dan tanda hubung (3–24 karakter).');
            }
            return $trimmed;
        }

        $maxId = (int) $this->pdo->query('SELECT COALESCE(MAX(`id`), 0) FROM `data_pribadi`')->fetchColumn();
        $nextNumber = $maxId + 1;

        do {
            $candidate = sprintf('PDP-%03d', $nextNumber);
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM `data_pribadi` WHERE `kode_rekam` = :kode');
            $stmt->execute([':kode' => $candidate]);
            $exists = (int) $stmt->fetchColumn() > 0;
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }

    private function matchesSearch(array $record, string $needle): bool
    {
        if (str_contains(mb_strtolower($record['kode_rekam'], 'UTF-8'), $needle)) {
            return true;
        }
        foreach (self::ENCRYPTED_FIELDS as $field) {
            if (str_contains(mb_strtolower($record['decrypted'][$field], 'UTF-8'), $needle)) {
                return true;
            }
        }
        return false;
    }

    private function writeLog(string $aksi, ?string $kodeRekam, string $ringkasan, ?string $ciphertextSnippet): void
    {
        $snippet = $ciphertextSnippet !== null ? mb_substr($ciphertextSnippet, 0, 120, 'UTF-8') : null;
        $stmt = $this->pdo->prepare(
            'INSERT INTO `log_simulasi_crud` (`aksi`, `kode_rekam`, `ringkasan`, `cuplikan_ciphertext`)
             VALUES (:aksi, :kode_rekam, :ringkasan, :cuplikan)'
        );
        $stmt->execute([
            ':aksi' => $aksi,
            ':kode_rekam' => $kodeRekam,
            ':ringkasan' => $ringkasan,
            ':cuplikan' => $snippet,
        ]);
    }
}
