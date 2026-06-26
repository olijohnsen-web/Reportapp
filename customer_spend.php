<?php
session_start();
require_once 'includes/auth.php';
require_once 'includes/db.php';
requireLogin();

header('Content-Type: application/json');

$customerCode = trim($_GET['code'] ?? '');
if ($customerCode === '') {
    echo json_encode(['error' => 'Missing customer code']);
    exit;
}

$cfg       = getConfig();
$dbCust    = $cfg['db_customer']         ?? '';
$dbHistory = $cfg['db_customer_history'] ?? '';
$conn      = getConnection('db_customer');

if (!$conn) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// ── Build this year's and last year's 6 months (oldest first) ─────────────────
$thisYearMonths = [];
$lastYearMonths = [];

for ($i = 5; $i >= 0; $i--) {
    $dt = new DateTime('first day of this month');
    if ($i > 0) $dt->modify("-{$i} months");

    $thisYearMonths[] = [
        'ym'    => $dt->format('Ym'),
        'label' => $dt->format('M'),
        'start' => $dt->format('Y-m-01 00:00:00'),
        'end'   => $dt->format('Y-m-t 23:59:59'),
    ];

    $dtLY = clone $dt;
    $dtLY->modify('-1 year');
    $lastYearMonths[] = [
        'ym'    => $dtLY->format('Ym'),
        'label' => $dtLY->format('M'),
        'start' => $dtLY->format('Y-m-01 00:00:00'),
        'end'   => $dtLY->format('Y-m-t 23:59:59'),
    ];
}

// Years for legend labels
$currentYear  = (new DateTime())->format('Y');
$lastYear     = (string)((int)$currentYear - 1);

// Initialise totals keyed by YYYYMM
$allYms = array_merge(
    array_column($thisYearMonths, 'ym'),
    array_column($lastYearMonths, 'ym')
);
$totals = array_fill_keys($allYms, 0.0);

$code = $conn->real_escape_string($customerCode);

// ── Current transactions table (covers both years — data not yet archived) ────
if ($dbCust) {
    $ymList = implode("','", $allYms);
    $sql = "SELECT DATE_FORMAT(DateTime, '%Y%m') AS ym, SUM(Amount) AS total
            FROM `{$dbCust}`.tblcustomertransactions
            WHERE CustomerCode = '{$code}'
              AND TransType = 'IN'
              AND DATE_FORMAT(DateTime, '%Y%m') IN ('{$ymList}')
            GROUP BY DATE_FORMAT(DateTime, '%Y%m')";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (array_key_exists($row['ym'], $totals)) {
                $totals[$row['ym']] += (float)$row['total'];
            }
        }
        $res->free();
    }
}

// ── History archive tables ────────────────────────────────────────────────────
if ($dbHistory) {
    $stmt = $conn->prepare(
        "SELECT TABLE_NAME FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ?
         AND TABLE_NAME REGEXP '^[0-9]{6}tblcustomertransactions$'"
    );
    if ($stmt) {
        $stmt->bind_param('s', $dbHistory);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_row()) {
            $ym = substr($row[0], 0, 6);
            if (array_key_exists($ym, $totals)) {
                // Query this history table
                $tbl  = $row[0];
                $sql2 = "SELECT SUM(Amount) AS total
                         FROM `{$dbHistory}`.`{$tbl}`
                         WHERE CustomerCode = '{$code}' AND TransType = 'IN'";
                $res2 = $conn->query($sql2);
                if ($res2) {
                    $row2 = $res2->fetch_assoc();
                    $totals[$ym] += (float)($row2['total'] ?? 0);
                    $res2->free();
                }
            }
        }
        $stmt->close();
    }
}

$conn->close();

// ── Build response arrays ─────────────────────────────────────────────────────
$labels       = [];
$thisYearData = [];
$lastYearData = [];

foreach ($thisYearMonths as $i => $m) {
    $labels[]       = $m['label'];
    $thisYearData[] = round($totals[$m['ym']], 2);
    $lastYearData[] = round($totals[$lastYearMonths[$i]['ym']], 2);
}

echo json_encode([
    'labels'       => $labels,
    'thisYearData' => $thisYearData,
    'lastYearData' => $lastYearData,
    'currentYear'  => $currentYear,
    'lastYear'     => $lastYear,
]);
