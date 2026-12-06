<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/PersonalDataRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function sendJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $action = (string) ($_GET['action'] ?? 'health');
        $pdo = createPdoConnection();
        $repo = new PersonalDataRepository($pdo);

        if ($action === 'logs') {
            sendJson([
                'ok' => true,
                'logs' => $repo->getLogs(20),
            ]);
        }

        sendJson([
            'ok' => true,
            'status' => 'ready',
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    if ($method !== 'POST') {
        sendJson(['ok' => false, 'error' => 'Metode HTTP tidak diizinkan.'], 405);
    }

    $rawBody = file_get_contents('php://input');
    $body = [];
    if ($rawBody !== false && trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            sendJson(['ok' => false, 'error' => 'Payload JSON tidak valid.'], 400);
        }
        $body = $decoded;
    } else {
        $body = $_POST;
    }

    $headerToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf_token'] ?? ''));
    if ($headerToken === '' || !hash_equals((string) $_SESSION['csrf_token'], $headerToken)) {
        sendJson(['ok' => false, 'error' => 'Token CSRF tidak valid. Muat ulang halaman dan coba lagi.'], 403);
    }

    $action = (string) ($body['action'] ?? '');
    $key = (string) ($body['key'] ?? '');

    if ($action === 'inspect_xor') {
        $mode = (string) ($body['mode'] ?? 'encrypt');
        $text = (string) ($body['text'] ?? '');
        $result = $mode === 'decrypt'
            ? StreamXorCipher::inspectDecryption($text, $key)
            : StreamXorCipher::inspectEncryption($text, $key);

        sendJson(['ok' => true, 'simulation' => $result]);
    }

    $pdo = createPdoConnection();
    $repo = new PersonalDataRepository($pdo);

    switch ($action) {
        case 'list':
            $search = (string) ($body['search'] ?? '');
            $category = (string) ($body['category'] ?? '');
            $logRead = !empty($body['log_read']);
            $records = $repo->findAll($key, $search, $category);

            if ($logRead) {
                $allMatched = true;
                foreach ($records as $r) {
                    if (!$r['key_matched']) {
                        $allMatched = false;
                        break;
                    }
                }
                $repo->logReadSimulation(count($records), $allMatched);
            }

            sendJson([
                'ok' => true,
                'records' => $records,
                'logs' => $repo->getLogs(15),
                'active_key_checksum' => StreamXorCipher::keyChecksum($key),
            ]);

        case 'create':
            $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
            $created = $repo->create($data, $key);
            $simulation = StreamXorCipher::inspectEncryption((string) $created['decrypted']['nama_lengkap'], $key);

            sendJson([
                'ok' => true,
                'message' => sprintf('Data %s berhasil dienkripsi dan disimpan ke MySQL.', $created['kode_rekam']),
                'record' => $created,
                'simulation' => $simulation,
                'logs' => $repo->getLogs(15),
            ], 201);

        case 'update':
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                sendJson(['ok' => false, 'error' => 'ID record tidak valid.'], 400);
            }
            $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
            $updated = $repo->update($id, $data, $key);
            $simulation = StreamXorCipher::inspectEncryption((string) $updated['decrypted']['nama_lengkap'], $key);

            sendJson([
                'ok' => true,
                'message' => sprintf('Data %s berhasil diperbarui dan dienkripsi ulang.', $updated['kode_rekam']),
                'record' => $updated,
                'simulation' => $simulation,
                'logs' => $repo->getLogs(15),
            ]);

        case 'delete':
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                sendJson(['ok' => false, 'error' => 'ID record tidak valid.'], 400);
            }
            $deleted = $repo->delete($id);
            if (!$deleted) {
                sendJson(['ok' => false, 'error' => 'Data tidak ditemukan atau sudah terhapus.'], 404);
            }

            sendJson([
                'ok' => true,
                'message' => 'Record berhasil dihapus dari database MySQL.',
                'logs' => $repo->getLogs(15),
            ]);

        case 'rotate_key':
            $oldKey = (string) ($body['old_key'] ?? '');
            $newKey = (string) ($body['new_key'] ?? '');
            $result = $repo->rotateKey($oldKey, $newKey);

            sendJson([
                'ok' => true,
                'message' => sprintf(
                    'Rotasi kunci selesai: %d record diperbarui, %d dilewati.',
                    $result['rotated'],
                    $result['skipped']
                ),
                'rotation' => $result,
                'logs' => $repo->getLogs(15),
            ]);

        case 'seed':
            $resetFirst = !empty($body['reset']);
            $inserted = $repo->seedSampleData($key, $resetFirst);

            sendJson([
                'ok' => true,
                'message' => $inserted > 0
                    ? sprintf('%d data contoh terenkripsi berhasil dimuat ke MySQL.', $inserted)
                    : 'Semua data contoh sudah tersedia di database.',
                'inserted' => $inserted,
                'logs' => $repo->getLogs(15),
            ]);

        default:
            sendJson(['ok' => false, 'error' => 'Aksi API tidak dikenal.'], 400);
    }
} catch (InvalidArgumentException $e) {
    sendJson(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (PDOException $e) {
    $sqlState = (string) $e->getCode();
    if ($sqlState === '23000') {
        sendJson(['ok' => false, 'error' => 'Kode rekam sudah digunakan oleh data lain.'], 409);
    }
    sendJson([
        'ok' => false,
        'error' => 'Koneksi/query database MySQL gagal: ' . $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    sendJson(['ok' => false, 'error' => $e->getMessage()], 500);
}
