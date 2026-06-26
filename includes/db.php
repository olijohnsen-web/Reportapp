<?php
/**
 * Returns a MySQLi connection using saved config, or null if config missing.
 * Pass $dbKey = 'db_history' to connect to the history database instead.
 */
function getConfig(): array {
    $path = __DIR__ . '/../config.json';
    if (!file_exists($path)) return [];
    return json_decode(file_get_contents($path), true) ?? [];
}

function getConnection(string $dbKey = 'db_name'): ?mysqli {
    $cfg = getConfig();
    if (empty($cfg)) return null;

    $host = $cfg['host']     ?? 'localhost';
    $port = (int)($cfg['port'] ?? 3306);
    $user = $cfg['db_user']  ?? '';
    $pass = $cfg['db_pass']  ?? '';
    $db   = $cfg[$dbKey]     ?? '';

    $conn = new mysqli($host, $user, $pass, $db, $port);
    if ($conn->connect_error) return null;
    $conn->set_charset('utf8mb4');
    return $conn;
}

function configExists(): bool {
    return file_exists(__DIR__ . '/../config.json');
}
