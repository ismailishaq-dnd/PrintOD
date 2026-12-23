<?php
/**
 * Direct On-Demand Sticker Print Receiver (Zero Polling)
 * Place this file inside your local Laragon PrintDomain / PrintOD folder:
 *   e.g. C:\laragon\www\PrintDomain\StickerPrint.php
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$rawInput = $_POST['order'] ?? $_POST['stickers'] ?? file_get_contents('php://input');
if (is_string($rawInput)) {
    $rawInput = html_entity_decode($rawInput, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

$jobs = is_string($rawInput) ? json_decode($rawInput, true) : $rawInput;

if (!is_array($jobs) || empty($jobs)) {
    header('Content-Type: application/json');
    echo json_encode(['status' => false, 'message' => 'No sticker jobs provided.']);
    exit;
}

// If wrapped inside ['sticker_jobs' => [...]], unwrap it
if (isset($jobs['sticker_jobs']) && is_array($jobs['sticker_jobs'])) {
    $jobs = $jobs['sticker_jobs'];
}

$printed = 0;
$errors = [];

// Group consecutive payloads per printer IP:port so multiple stickers on one printer use a single TCP connection
$groupedByTarget = [];
foreach ($jobs as $idx => $job) {
    if (!is_array($job)) {
        continue;
    }
    $ip = trim((string) ($job['printer_ip'] ?? ''));
    $port = (int) ($job['printer_port'] ?? 9100);
    if ($port <= 0) {
        $port = 9100;
    }
    $payload = (string) ($job['raw_payload'] ?? '');
    if (str_starts_with($payload, 'BASE64:')) {
        $decoded = base64_decode(substr($payload, 7), true);
        if ($decoded !== false) {
            $payload = $decoded;
        }
    }

    if ($ip === '' || $payload === '') {
        $errors[] = 'Missing printer_ip or raw_payload at index ' . $idx;
        continue;
    }

    $targetKey = $ip . ':' . $port;
    if (!isset($groupedByTarget[$targetKey])) {
        $groupedByTarget[$targetKey] = [
            'ip' => $ip,
            'port' => $port,
            'payloads' => [],
        ];
    }
    $groupedByTarget[$targetKey]['payloads'][] = $payload;
}

foreach ($groupedByTarget as $targetKey => $group) {
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client(
        "tcp://{$group['ip']}:{$group['port']}",
        $errno,
        $errstr,
        3
    );

    if (!$socket) {
        $errors[] = "Connection failed to {$targetKey}: {$errstr} ({$errno})";
        continue;
    }

    stream_set_timeout($socket, 3, 0);

    foreach ($group['payloads'] as $payload) {
        $sent = 0;
        $len = strlen($payload);
        $ok = true;
        while ($sent < $len) {
            $written = @fwrite($socket, substr($payload, $sent));
            if ($written === false || $written <= 0) {
                $ok = false;
                $errors[] = "Write interrupted to {$targetKey}";
                break;
            }
            $sent += $written;
        }
        if ($ok) {
            $printed++;
        }
    }

    @fclose($socket);
}

header('Content-Type: application/json');
echo json_encode([
    'status' => empty($errors) || $printed > 0,
    'printed' => $printed,
    'errors' => $errors,
]);
