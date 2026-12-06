<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/PersonalDataRepository.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assertSameValue($expected, $actual, string $label): void
{
    $ok = $expected === $actual;
    if (!$ok) {
        fwrite(STDERR, "       Expected: " . var_export($expected, true) . "\n");
        fwrite(STDERR, "       Actual  : " . var_export($actual, true) . "\n");
    }
    assertTrue($ok, $label);
}

echo "=== 1. UNIT TEST: StreamXorCipher ===\n";

$slideSim = StreamXorCipher::inspectEncryption('HELLO', 'XMCKL');
assertSameValue('10080F0703', $slideSim['ciphertext_hex'], 'Contoh klasik HELLO XOR XMCKL hex == 10080F0703');
assertSameValue('EAgPBwM=', $slideSim['ciphertext_base64'], 'Contoh klasik HELLO XOR XMCKL Base64 == EAgPBwM=');
assertSameValue(
    ['DLE', 'BS', 'SI', 'BEL', 'ETX'],
    array_column($slideSim['steps'], 'output_label'),
    'Contoh klasik control labels == [DLE, BS, SI, BEL, ETX]'
);
assertSameValue('HELLO', StreamXorCipher::decryptRaw('EAgPBwM=', 'XMCKL'), 'Dekripsi kembali menghasilkan HELLO');

$longPlain = 'Saya adalah mahasiswa UNSIA — Data Pribadi Spesifik (Rp12.500.000)';
$shortKey = 'Kunci';
$encLong = StreamXorCipher::encrypt($longPlain, $shortKey);
assertTrue($encLong !== $longPlain, 'Ciphertext berbeda dari plaintext');
assertSameValue($longPlain, StreamXorCipher::decryptRaw($encLong, $shortKey), 'Round-trip UTF-8 & keystream siklik berhasil');

$wrongDec = StreamXorCipher::decryptSafe($encLong, 'KunciSalah');
assertTrue(json_encode($wrongDec) !== false, 'Dekripsi kunci salah tetap aman untuk json_encode');
assertTrue($wrongDec['text'] !== $longPlain, 'Dekripsi dengan kunci salah tidak mengembalikan plaintext asli');

$threwEmptyKey = false;
try {
    StreamXorCipher::encrypt('TEST', '');
} catch (InvalidArgumentException $e) {
    $threwEmptyKey = true;
}
assertTrue($threwEmptyKey, 'Kunci kosong ditolak dengan InvalidArgumentException');

$threwBadBase64 = false;
try {
    StreamXorCipher::decryptRaw('!!!not-base64!!!', 'KEY');
} catch (InvalidArgumentException $e) {
    $threwBadBase64 = true;
}
assertTrue($threwBadBase64, 'Base64 tidak valid ditolak dengan InvalidArgumentException');

echo "\n=== 2. INTEGRATION TEST: CRUD MySQL (PersonalDataRepository) ===\n";

$pdo = createPdoConnection();
$repo = new PersonalDataRepository($pdo);
$demoKey = 'UNSIA-KRIPTO-2026';

// Reset dan isi seed
$seeded = $repo->seedSampleData($demoKey, true);
assertSameValue(4, $seeded, 'Seed mengisi 4 data contoh ke MySQL');

// Verifikasi Data at Rest di MySQL benar-benar terenkripsi
$rawRow = $pdo->query("SELECT * FROM `data_pribadi` WHERE `kode_rekam` = 'PDP-001'")->fetch();
assertTrue(is_array($rawRow), 'Baris PDP-001 tersimpan di MySQL');
assertTrue(
    !str_contains((string) $rawRow['nama_lengkap_enc'], 'Raka') &&
    !str_contains((string) $rawRow['nik_enc'], '3174051208990001'),
    'Kolom di MySQL menyimpan ciphertext (bukan plaintext)'
);

// CREATE
$created = $repo->create([
    'kode_rekam' => 'PDP-TEST-99',
    'kategori_data' => 'Spesifik',
    'nama_lengkap' => 'Andi Nugroho Test',
    'nik' => '3171234567890123',
    'no_telepon' => '081122334455',
    'info_kesehatan' => 'Tidak ada alergi',
    'info_keuangan' => 'Rek. BRI ****7788',
    'catatan' => 'Record uji integrasi CRUD',
], $demoKey);
assertSameValue('PDP-TEST-99', $created['kode_rekam'], 'CREATE menyimpan kode_rekam PDP-TEST-99');
assertSameValue('Andi Nugroho Test', $created['decrypted']['nama_lengkap'], 'CREATE + READ mengembalikan nama asli saat kunci cocok');
assertTrue($created['key_matched'] === true, 'Checksum kunci CREATE cocok');

// READ + Search & Wrong Key simulation
$searchResults = $repo->findAll($demoKey, 'Andi Nugroho');
assertSameValue(1, count($searchResults), 'READ dengan pencarian menemukan 1 record terdekripsi');

$wrongRead = $repo->findById($created['id'], 'KUNCI-KELIRU');
assertTrue($wrongRead !== null && $wrongRead['key_matched'] === false, 'READ dengan kunci salah mendeteksi ketidakcocokan kunci');
assertTrue($wrongRead['decrypted']['nama_lengkap'] !== 'Andi Nugroho Test', 'READ dengan kunci salah tidak membocorkan plaintext');

// UPDATE
$updated = $repo->update($created['id'], [
    'kategori_data' => 'Umum',
    'nama_lengkap' => 'Andi Nugroho Updated',
    'nik' => '3171234567890123',
    'no_telepon' => '081199887766',
    'info_kesehatan' => 'Sehat',
    'info_keuangan' => 'Terverifikasi',
    'catatan' => 'Sudah diupdate via CRUD',
], $demoKey);
assertSameValue('Andi Nugroho Updated', $updated['decrypted']['nama_lengkap'], 'UPDATE mengubah dan mengenkripsi ulang data di MySQL');
assertSameValue('Umum', $updated['kategori_data'], 'UPDATE memperbarui kategori data');

// ROTATE KEY
$rotated = $repo->rotateKey($demoKey, 'KUNCI-BARU-2026');
assertSameValue(5, $rotated['rotated'], 'ROTATE KEY memperbarui 5 record dalam transaksi');
$afterRotate = $repo->findById($created['id'], 'KUNCI-BARU-2026');
assertSameValue('Andi Nugroho Updated', $afterRotate['decrypted']['nama_lengkap'], 'Data terbaca dengan kunci baru setelah rotasi');
$repo->rotateKey('KUNCI-BARU-2026', $demoKey);

// DELETE
$deleted = $repo->delete($created['id']);
assertTrue($deleted === true, 'DELETE menghapus record uji');
assertSameValue(null, $repo->findById($created['id'], $demoKey), 'Record yang dihapus tidak lagi ditemukan di MySQL');

// Bersihkan log agar rapi lalu isi ulang 4 data contoh bersih untuk dump SQL
$pdo->exec('TRUNCATE TABLE `log_simulasi_crud`');
$repo->seedSampleData($demoKey, true);
$repo->logReadSimulation(4, true);

echo "\nRingkasan Uji: {$passed} PASS, {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);
