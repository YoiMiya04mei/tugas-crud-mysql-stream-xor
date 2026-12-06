<?php

declare(strict_types=1);

/**
 * Implementasi Kriptografi Simetris Stream Cipher dengan Operasi XOR.
 *
 * Prinsip kerja Kriptografi Simetris (Stream Cipher XOR):
 * - Enkripsi : C[i] = P[i] XOR K[i mod |K|]
 * - Dekripsi : P[i] = C[i] XOR K[i mod |K|]
 *
 * Karena keluaran mentah operasi XOR dapat berupa karakter kontrol non-cetak
 * (ASCII 0-31/127) atau byte biner acak, hasil ciphertext dikodekan ke Base64
 * agar aman disimpan pada kolom TEXT/VARCHAR di database MySQL.
 */
final class StreamXorCipher
{
    private const CHECKSUM_SALT = 'UNSIA-PDP-XOR-V1:';

    private const CONTROL_CHAR_NAMES = [
        0 => 'NUL', 1 => 'SOH', 2 => 'STX', 3 => 'ETX',
        4 => 'EOT', 5 => 'ENQ', 6 => 'ACK', 7 => 'BEL',
        8 => 'BS',  9 => 'HT',  10 => 'LF', 11 => 'VT',
        12 => 'FF', 13 => 'CR', 14 => 'SO', 15 => 'SI',
        16 => 'DLE', 17 => 'DC1', 18 => 'DC2', 19 => 'DC3',
        20 => 'DC4', 21 => 'NAK', 22 => 'SYN', 23 => 'ETB',
        24 => 'CAN', 25 => 'EM', 26 => 'SUB', 27 => 'ESC',
        28 => 'FS', 29 => 'GS', 30 => 'RS', 31 => 'US',
        32 => 'SPACE', 127 => 'DEL',
    ];

    /**
     * Mengenkripsi plaintext menjadi string Base64 menggunakan Stream XOR.
     */
    public static function encrypt(string $plaintext, string $key): string
    {
        $rawCipher = self::xorBytes($plaintext, $key);
        return base64_encode($rawCipher);
    }

    /**
     * Mendekripsi string Base64 ciphertext menjadi byte mentah plaintext.
     */
    public static function decryptRaw(string $base64Ciphertext, string $key): string
    {
        if ($base64Ciphertext === '') {
            return '';
        }

        $rawCipher = base64_decode($base64Ciphertext, true);
        if ($rawCipher === false) {
            throw new InvalidArgumentException('Format ciphertext Base64 tidak valid.');
        }

        return self::xorBytes($rawCipher, $key);
    }

    /**
     * Mendekripsi ciphertext secara aman untuk ditampilkan ke UI/JSON,
     * termasuk saat kunci dekripsi salah dan menghasilkan byte non-UTF-8.
     */
    public static function decryptSafe(string $base64Ciphertext, string $key): array
    {
        $raw = self::decryptRaw($base64Ciphertext, $key);
        $isValidUtf8 = mb_check_encoding($raw, 'UTF-8') && !self::containsBinaryControl($raw);

        $displayText = $isValidUtf8 ? $raw : self::toSafeDisplayText($raw);

        return [
            'text' => $displayText,
            'hex' => bin2hex($raw),
            'is_valid_utf8' => $isValidUtf8,
            'byte_length' => strlen($raw),
        ];
    }

    /**
     * Menghasilkan potongan hash SHA-256 bersalt dari kunci untuk memverifikasi
     * kecocokan kunci tanpa pernah menyimpan kunci asli di database.
     */
    public static function keyChecksum(string $key): string
    {
        self::assertValidKey($key);
        return substr(hash('sha256', self::CHECKSUM_SALT . $key), 0, 16);
    }

    /**
     * Menghasilkan jejak langkah enkripsi byte-per-byte (desimal, biner 8-bit, hex,
     * dan label ASCII) untuk keperluan simulasi interaktif.
     */
    public static function inspectEncryption(string $plaintext, string $key): array
    {
        self::assertValidKey($key);

        $rawCipher = self::xorBytes($plaintext, $key);
        $steps = self::buildByteSteps($plaintext, $key, $rawCipher);

        return [
            'mode' => 'encrypt',
            'plaintext' => $plaintext,
            'key' => $key,
            'ciphertext_base64' => base64_encode($rawCipher),
            'ciphertext_hex' => strtoupper(bin2hex($rawCipher)),
            'byte_length' => strlen($plaintext),
            'steps' => $steps,
        ];
    }

    /**
     * Menghasilkan jejak langkah dekripsi byte-per-byte dari Base64 ciphertext.
     */
    public static function inspectDecryption(string $base64Ciphertext, string $key): array
    {
        self::assertValidKey($key);

        $rawCipher = $base64Ciphertext === '' ? '' : base64_decode($base64Ciphertext, true);
        if ($rawCipher === false) {
            throw new InvalidArgumentException('Format ciphertext Base64 tidak valid.');
        }

        $rawPlain = self::xorBytes($rawCipher, $key);
        $steps = self::buildByteSteps($rawCipher, $key, $rawPlain);
        $isValidUtf8 = mb_check_encoding($rawPlain, 'UTF-8') && !self::containsBinaryControl($rawPlain);

        return [
            'mode' => 'decrypt',
            'ciphertext_base64' => $base64Ciphertext,
            'ciphertext_hex' => strtoupper(bin2hex($rawCipher)),
            'key' => $key,
            'plaintext' => $isValidUtf8 ? $rawPlain : self::toSafeDisplayText($rawPlain),
            'is_valid_utf8' => $isValidUtf8,
            'byte_length' => strlen($rawCipher),
            'steps' => $steps,
        ];
    }

    /**
     * Operasi inti Stream XOR: setiap byte input di-XOR dengan byte keystream
     * yang diulang secara siklik (key[i mod len(key)]).
     */
    private static function xorBytes(string $data, string $key): string
    {
        self::assertValidKey($key);

        $dataLen = strlen($data);
        $keyLen = strlen($key);
        if ($dataLen === 0) {
            return '';
        }

        $output = '';
        for ($i = 0; $i < $dataLen; $i++) {
            $output .= $data[$i] ^ $key[$i % $keyLen];
        }

        return $output;
    }

    private static function assertValidKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidArgumentException('Kunci Stream XOR tidak boleh kosong.');
        }
    }

    private static function buildByteSteps(string $inputBytes, string $key, string $outputBytes): array
    {
        $len = strlen($inputBytes);
        $keyLen = strlen($key);
        $steps = [];

        for ($i = 0; $i < $len; $i++) {
            $inOrd = ord($inputBytes[$i]);
            $keyOrd = ord($key[$i % $keyLen]);
            $outOrd = ord($outputBytes[$i]);

            $steps[] = [
                'index' => $i,
                'input_label' => self::formatByteLabel($inOrd),
                'input_dec' => $inOrd,
                'input_hex' => strtoupper(str_pad(dechex($inOrd), 2, '0', STR_PAD_LEFT)),
                'input_bin' => str_pad(decbin($inOrd), 8, '0', STR_PAD_LEFT),
                'key_label' => self::formatByteLabel($keyOrd),
                'key_dec' => $keyOrd,
                'key_bin' => str_pad(decbin($keyOrd), 8, '0', STR_PAD_LEFT),
                'output_dec' => $outOrd,
                'output_bin' => str_pad(decbin($outOrd), 8, '0', STR_PAD_LEFT),
                'output_hex' => strtoupper(str_pad(dechex($outOrd), 2, '0', STR_PAD_LEFT)),
                'output_label' => self::formatByteLabel($outOrd),
            ];
        }

        return $steps;
    }

    private static function formatByteLabel(int $byte): string
    {
        if (isset(self::CONTROL_CHAR_NAMES[$byte])) {
            return self::CONTROL_CHAR_NAMES[$byte];
        }
        if ($byte >= 33 && $byte <= 126) {
            return chr($byte);
        }
        return '0x' . strtoupper(str_pad(dechex($byte), 2, '0', STR_PAD_LEFT));
    }

    private static function containsBinaryControl(string $raw): bool
    {
        return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $raw) === 1;
    }

    private static function toSafeDisplayText(string $raw): string
    {
        $len = strlen($raw);
        $safe = '';
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($raw[$i]);
            if ($ord >= 32 && $ord <= 126) {
                $safe .= $raw[$i];
            } else {
                $safe .= '·';
            }
        }
        return $safe;
    }
}
