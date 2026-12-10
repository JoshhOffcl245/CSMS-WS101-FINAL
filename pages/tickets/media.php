<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
session_write_close();

$stmt = db()->prepare('SELECT file_name, mime_type FROM ticket_proofs WHERE id = ?');
$stmt->execute([get_id()]);
$proof = $stmt->fetch();
$path = $proof ? PROOF_DIR . '/' . basename($proof['file_name']) : '';

if (!$proof || !is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$size = filesize($path);
$start = 0;
$end = $size - 1;

if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $range)) {
    if ($range[1] === '') {
        $start = max(0, $size - (int) $range[2]);
    } else {
        $start = (int) $range[1];
        $end = $range[2] === '' ? $end : min((int) $range[2], $end);
    }
    if ($range[1] === '' && $range[2] === '' || $start > $end) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}

header('Content-Type: ' . $proof['mime_type']);
header('Content-Length: ' . ($end - $start + 1));
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=86400');
header('Content-Disposition: inline; filename="' . basename($proof['file_name']) . '"');

$handle = fopen($path, 'rb');
fseek($handle, $start);
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($handle)) {
    $chunk = fread($handle, min(65536, $remaining));
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($handle);
