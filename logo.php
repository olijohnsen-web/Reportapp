<?php
require_once 'includes/db.php';

$cfg  = getConfig();
$logo = $cfg['logo'] ?? '';
$path = $logo ? (__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logo)) : '';

if (!$path || !file_exists($path)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

$ext   = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mimes = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'svg'  => 'image/svg+xml',
    'webp' => 'image/webp',
];

// Clear any buffered output before sending image
while (ob_get_level()) ob_end_clean();

header('Content-Type: ' . ($mimes[$ext] ?? 'image/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Cache-Control: no-store');
readfile($path);
