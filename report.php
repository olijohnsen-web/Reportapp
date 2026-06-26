<?php
session_start();
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/reports.php';
requireLogin();

$id     = $_GET['id'] ?? '';
$report = getReportById($id);

if (!$report) {
    header('Location: dashboard.php');
    exit;
}

$cfg = getConfig();

// ── Date filter ───────────────────────────────────────────────────────────────
$usesDateFilter = !empty($report['date_filter']);
$startDate      = $_GET['start'] ?? '';
$endDate        = $_GET['end']   ?? '';
$hasDates       = false;

// Default to current month when no dates supplied
if ($usesDateFilter && !$startDate && !$endDate) {
    $startDate = date('Y-m-01');
    $endDate   = date('Y-m-t');
}

if ($usesDateFilter && $startDate && $endDate) {
    $sd = DateTime::createFromFormat('Y-m-d', $startDate);
    $ed = DateTime::createFromFormat('Y-m-d', $endDate);
    if ($sd && $ed && $startDate <= $endDate) {
        $hasDates = true;
    }
}

// ── Replace all database name placeholders in the static query ────────────────
$query = str_replace(
    ['{db_name}', '{db_history}', '{db_customer}', '{db_customer_history}', '{db_supplier}', '{db_supplier_history}'],
    [
        '`' . ($cfg['db_name']             ?? '') . '`',
        '`' . ($cfg['db_history']          ?? '') . '`',
        '`' . ($cfg['db_customer']         ?? '') . '`',
        '`' . ($cfg['db_customer_history'] ?? '') . '`',
        '`' . ($cfg['db_supplier']         ?? '') . '`',
        '`' . ($cfg['db_supplier_history'] ?? '') . '`',
    ],
    $report['query'] ?? ''
);

$conn    = getConnection($report['db']);
$rows    = [];
$columns = [];
$dbError = '';

if (!$conn) {
    $dbError = 'Could not connect to the database. Please check your settings.';
} else {
    if (!empty($report['query_builder'])) {
        $query = call_user_func($report['query_builder'], $startDate, $endDate, $cfg, $conn);
    }
    $result = $conn->query($query);
    if ($result === false) {
        $dbError = 'Query error: ' . $conn->error;
    } else {
        $columns = array_column($result->fetch_fields(), 'name');
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    $conn->close();
}

// ── Popup: resolve column indices for customer name / code ────────────────────
$nameColIdx = array_search('Customer Name', $columns);
$codeColIdx = array_search('Customer Code', $columns);
$hasPopup   = !empty($report['popup']) && $nameColIdx !== false && $codeColIdx !== false;

// ── Shared colour palette ─────────────────────────────────────────────────────
$palette = [
    '#A8B8E8','#F4B8C1','#B8E4CC','#FFD8A8','#D4B8E8',
    '#B8D8F0','#F4E4A8','#C4E4B8','#E8B8CC','#B8E8E4',
    '#E8D4B0','#C4B8E8','#B8D4C4','#F0C4A8','#C8D8E8',
    '#D4E8B8','#E8C4D4','#B8C8E8','#F0D8B8','#C8E8D4',
    '#E8E4A8','#C4D4E8','#E8B8B8','#B8E8D8','#D8B8E8',
];

// ── Build chart 1 (count-based, e.g. customers by Sales Clerk) ───────────────
$chartJson = null;
if (!$dbError && !empty($rows) && !empty($report['chart'])) {
    $chartCfg = $report['chart'];
    $labelCol = $chartCfg['label_col'];
    $counts   = [];
    foreach ($rows as $row) {
        $label          = ($row[$labelCol] !== null && $row[$labelCol] !== '') ? $row[$labelCol] : 'Unassigned';
        $counts[$label] = ($counts[$label] ?? 0) + 1;
    }
    arsort($counts);
    $keys    = array_keys($counts);
    $colours = [];
    foreach ($keys as $i => $k) {
        $colours[] = $palette[$i % count($palette)];
    }
    $chartJson = json_encode([
        'labels'  => $keys,
        'data'    => array_values($counts),
        'colours' => $colours,
        'title'   => $chartCfg['title'] ?? $report['title'],
    ]);
}

// ── Build chart 2 (value-based, e.g. top 20 by Spent) ────────────────────────
$chartJson2 = null;
if (!$dbError && !empty($rows) && !empty($report['chart2'])) {
    $chartCfg2 = $report['chart2'];
    $labelCol2 = $chartCfg2['label_col'];
    $valueCol2 = $chartCfg2['value_col'] ?? null;
    $limit2    = $chartCfg2['limit']     ?? null;

    $values2 = [];
    foreach ($rows as $row) {
        $label = ($row[$labelCol2] !== null && $row[$labelCol2] !== '') ? $row[$labelCol2] : 'Unknown';
        if ($valueCol2 !== null) {
            $values2[$label] = (float)($row[$valueCol2] ?? 0);
        } else {
            $values2[$label] = ($values2[$label] ?? 0) + 1;
        }
    }
    arsort($values2);
    $values2 = array_filter($values2, fn($v) => $v > 0);
    if ($limit2 !== null) {
        $values2 = array_slice($values2, 0, $limit2, true);
    }

    if (!empty($values2)) {
        $keys2    = array_keys($values2);
        $colours2 = [];
        foreach ($keys2 as $i => $k) {
            $colours2[] = $palette[$i % count($palette)];
        }
        $chartJson2 = json_encode([
            'labels'  => $keys2,
            'data'    => array_values($values2),
            'colours' => $colours2,
            'title'   => $chartCfg2['title'] ?? '',
        ]);
    }
}

// ── CSV download ──────────────────────────────────────────────────────────────
$csvUrl = 'report.php?id=' . urlencode($id) . '&download=csv';
if ($hasDates) {
    $csvUrl .= '&start=' . urlencode($startDate) . '&end=' . urlencode($endDate);
}

if (isset($_GET['download']) && $_GET['download'] === 'csv' && !$dbError) {
    $filename = preg_replace('/[^a-z0-9_]/i', '_', $report['id']) . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $columns);
    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($report['title']) ?> — Report System</title>
    <link rel="stylesheet" href="assets/style.css">
    <?php if ($chartJson || $chartJson2 || $hasPopup): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <?php endif; ?>
</head>
<body>
<div class="app-layout">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <?php if (!empty($cfg['logo'])): ?>
            <img src="logo.php" alt="Logo" class="sidebar-logo">
            <?php endif; ?>
            Report System
            <span>Business Intelligence</span>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">&#128202; Reports</a>
            <a href="settings.php">&#9881; Settings</a>
        </nav>
        <div class="sidebar-footer">
            Signed in as <strong><?= htmlspecialchars($_SESSION['username']) ?></strong><br>
            <a href="logout.php">Sign out</a>
        </div>
    </aside>

    <div class="main-content">
        <div class="topbar">
            <h2><?= htmlspecialchars($report['icon'] . ' ' . $report['title']) ?></h2>
            <span class="user-info"><?= htmlspecialchars($_SESSION['username']) ?></span>
        </div>

        <div class="page-body">
            <div class="report-header">
                <a href="dashboard.php" class="btn-back">&#8592; Back to Reports</a>
                <?php if (!$dbError && count($rows) > 0): ?>
                <a href="<?= htmlspecialchars($csvUrl) ?>" class="btn-download">
                    &#8595; Download CSV
                </a>
                <?php endif; ?>
            </div>

            <?php if ($usesDateFilter): ?>
            <div class="date-filter-bar">
                <form method="get" action="report.php" class="date-filter-form">
                    <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">
                    <div class="date-filter-fields">
                        <div class="date-field">
                            <label>From</label>
                            <input type="date" name="start"
                                   value="<?= htmlspecialchars($startDate) ?>">
                        </div>
                        <div class="date-field">
                            <label>To</label>
                            <input type="date" name="end"
                                   value="<?= htmlspecialchars($endDate) ?>">
                        </div>
                        <button type="submit" class="btn-run">&#9654; Apply Filter</button>
                        <?php if ($hasDates): ?>
                        <a href="report.php?id=<?= urlencode($id) ?>" class="btn-clear">&#10005; Clear</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($hasDates): ?>
                    <div class="date-filter-hint">
                        Spent values shown for <?= htmlspecialchars($startDate) ?> to <?= htmlspecialchars($endDate) ?>
                    </div>
                    <?php else: ?>
                    <div class="date-filter-hint">Select a date range to calculate Spent values.</div>
                    <?php endif; ?>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($dbError): ?>
                <div class="alert alert-error"><?= htmlspecialchars($dbError) ?></div>

            <?php elseif (count($rows) === 0): ?>
                <div class="results-box">
                    <div class="no-results">No results found for this report.</div>
                </div>

            <?php else: ?>

                <?php if ($chartJson || $chartJson2): ?>
                <div class="charts-row">
                    <?php if ($chartJson): ?>
                    <?php $cd = json_decode($chartJson, true); ?>
                    <div class="chart-section">
                        <h4><?= htmlspecialchars($cd['title']) ?></h4>
                        <div class="chart-canvas-wrap">
                            <canvas id="reportPieChart"></canvas>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($chartJson2): ?>
                    <?php $cd2 = json_decode($chartJson2, true); ?>
                    <div class="chart-section">
                        <h4><?= htmlspecialchars($cd2['title']) ?></h4>
                        <div class="chart-canvas-wrap">
                            <canvas id="reportPieChart2"></canvas>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="results-box">
                    <div class="results-meta" id="results-meta">
                        <?= number_format(count($rows)) ?> row<?= count($rows) !== 1 ? 's' : '' ?> returned
                        &nbsp;&middot;&nbsp; Generated at <?= date('d M Y, H:i:s') ?>
                    </div>
                    <div class="table-wrap">
                        <table class="report-table" id="report-table">
                            <thead>
                                <tr>
                                    <?php foreach ($columns as $i => $col): ?>
                                    <th class="sortable" onclick="sortBy(<?= $i ?>)">
                                        <?= htmlspecialchars($col) ?>
                                        <span class="sort-icon">⇅</span>
                                    </th>
                                    <?php endforeach; ?>
                                </tr>
                                <tr class="filter-row">
                                    <?php foreach ($columns as $col): ?>
                                    <th>
                                        <input type="text"
                                               placeholder="Filter&hellip;"
                                               oninput="applyFilter()"
                                               title="Filter by <?= htmlspecialchars($col) ?>">
                                    </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                <tr class="data-row">
                                    <?php foreach ($columns as $ci => $col): ?>
                                    <td<?= ($hasPopup && $ci === $nameColIdx)
                                        ? ' class="customer-name-link" data-code="' . htmlspecialchars($row[$columns[$codeColIdx]] ?? '') . '"'
                                        : '' ?>><?= htmlspecialchars($row[$col] ?? '') ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var sortState = { col: -1, dir: 'asc' };

    window.sortBy = function (colIdx) {
        if (sortState.col === colIdx) {
            sortState.dir = sortState.dir === 'asc' ? 'desc' : 'asc';
        } else {
            sortState.col = colIdx;
            sortState.dir = 'asc';
        }
        doSort();
        updateIndicators();
    };

    function doSort() {
        var tbody = document.querySelector('#report-table tbody');
        if (!tbody) return;
        var rows  = Array.from(tbody.querySelectorAll('tr.data-row'));
        var col   = sortState.col;
        var dir   = sortState.dir;

        rows.sort(function (a, b) {
            var av = a.cells[col].textContent.trim();
            var bv = b.cells[col].textContent.trim();

            var ad = Date.parse(av), bd = Date.parse(bv);
            if (!isNaN(ad) && !isNaN(bd)) return dir === 'asc' ? ad - bd : bd - ad;

            var an = parseFloat(av), bn = parseFloat(bv);
            if (!isNaN(an) && !isNaN(bn)) return dir === 'asc' ? an - bn : bn - an;

            return dir === 'asc'
                ? av.localeCompare(bv, undefined, { sensitivity: 'base' })
                : bv.localeCompare(av, undefined, { sensitivity: 'base' });
        });

        rows.forEach(function (r) { tbody.appendChild(r); });
        applyFilter();
    }

    function updateIndicators() {
        var ths = document.querySelectorAll('#report-table thead tr:first-child th.sortable');
        ths.forEach(function (th, i) {
            th.classList.remove('sort-asc', 'sort-desc');
            var icon = th.querySelector('.sort-icon');
            if (i === sortState.col) {
                th.classList.add(sortState.dir === 'asc' ? 'sort-asc' : 'sort-desc');
                icon.textContent = sortState.dir === 'asc' ? '▲' : '▼';
            } else {
                icon.textContent = '⇅';
            }
        });
    }

    window.applyFilter = function () {
        var inputs  = document.querySelectorAll('#report-table thead tr.filter-row input');
        var rows    = document.querySelectorAll('#report-table tbody tr.data-row');
        var total   = rows.length;
        var visible = 0;

        rows.forEach(function (row) {
            var show = true;
            inputs.forEach(function (input, i) {
                var val = input.value.trim().toLowerCase();
                if (val && row.cells[i].textContent.trim().toLowerCase().indexOf(val) < 0) {
                    show = false;
                }
            });
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        var meta = document.getElementById('results-meta');
        if (meta) {
            var anyFilter = Array.from(inputs).some(function(el){ return el.value.trim() !== ''; });
            meta.textContent = anyFilter
                ? visible.toLocaleString() + ' of ' + total.toLocaleString() + ' rows shown'
                : total.toLocaleString() + ' row' + (total !== 1 ? 's' : '') + ' returned';
        }
    };
}());
</script>

<?php if ($hasPopup): ?>
<div id="customer-modal" class="modal-overlay" style="display:none">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modal-title">Customer Spending</h3>
            <button class="modal-close" onclick="closeSpendModal()">&#10005;</button>
        </div>
        <div class="modal-body">
            <p id="modal-loading" style="color:#AAB0C4;font-size:0.9rem">Loading&hellip;</p>
            <div id="modal-chart-wrap" style="display:none;width:100%">
                <canvas id="modal-chart"></canvas>
            </div>
            <p id="modal-error" style="display:none;color:#C0404A;font-size:0.9rem"></p>
        </div>
    </div>
</div>

<script>
(function () {
    var activeChart = null;

    document.querySelectorAll('td.customer-name-link').forEach(function (td) {
        td.addEventListener('click', function () {
            openSpendModal(this.getAttribute('data-code'), this.textContent.trim());
        });
    });

    window.openSpendModal = function (code, name) {
        var modal = document.getElementById('customer-modal');
        document.getElementById('modal-title').textContent = name + ' — Last 6 Months';
        document.getElementById('modal-loading').style.display = '';
        document.getElementById('modal-chart-wrap').style.display = 'none';
        document.getElementById('modal-error').style.display = 'none';
        modal.style.display = 'flex';

        if (activeChart) { activeChart.destroy(); activeChart = null; }

        fetch('customer_spend.php?code=' + encodeURIComponent(code))
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.error) throw new Error(d.error);
                document.getElementById('modal-loading').style.display = 'none';
                document.getElementById('modal-chart-wrap').style.display = '';

                activeChart = new Chart(document.getElementById('modal-chart'), {
                    type: 'bar',
                    data: {
                        labels: d.labels,
                        datasets: [
                            {
                                label: d.currentYear,
                                data: d.thisYearData,
                                backgroundColor: '#A8B8E8',
                                borderColor: '#7F98CC',
                                borderWidth: 1,
                                borderRadius: 5,
                            },
                            {
                                label: d.lastYear,
                                data: d.lastYearData,
                                backgroundColor: '#B8E4CC',
                                borderColor: '#7BBFA0',
                                borderWidth: 1,
                                borderRadius: 5,
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'top',
                                labels: { font: { size: 12 }, padding: 14 }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        return ' ' + ctx.dataset.label + ': ' +
                                            ctx.parsed.y.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function (v) { return v.toLocaleString(); }
                                }
                            }
                        }
                    }
                });
            })
            .catch(function (err) {
                document.getElementById('modal-loading').style.display = 'none';
                var el = document.getElementById('modal-error');
                el.textContent = err.message || 'Failed to load data.';
                el.style.display = '';
            });
    };

    window.closeSpendModal = function () {
        document.getElementById('customer-modal').style.display = 'none';
        if (activeChart) { activeChart.destroy(); activeChart = null; }
    };

    document.getElementById('customer-modal').addEventListener('click', function (e) {
        if (e.target === this) closeSpendModal();
    });
}());
</script>
<?php endif; ?>

<?php if ($chartJson): ?>
<script>
(function () {
    var cd = <?= $chartJson ?>;
    new Chart(document.getElementById('reportPieChart'), {
        type: 'pie',
        data: {
            labels: cd.labels,
            datasets: [{ data: cd.data, backgroundColor: cd.colours, borderColor: '#fff', borderWidth: 2 }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'right', labels: { font: { size: 11 }, padding: 12 } },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            var total = ctx.dataset.data.reduce(function(a,b){ return a+b; }, 0);
                            var pct   = ((ctx.parsed / total) * 100).toFixed(1);
                            return ' ' + ctx.label + ': ' + ctx.parsed + ' (' + pct + '%)';
                        }
                    }
                }
            }
        }
    });
}());
</script>
<?php endif; ?>

<?php if ($chartJson2): ?>
<script>
(function () {
    var cd = <?= $chartJson2 ?>;
    new Chart(document.getElementById('reportPieChart2'), {
        type: 'pie',
        data: {
            labels: cd.labels,
            datasets: [{ data: cd.data, backgroundColor: cd.colours, borderColor: '#fff', borderWidth: 2 }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'right', labels: { font: { size: 11 }, padding: 12 } },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            var total = ctx.dataset.data.reduce(function(a,b){ return a+b; }, 0);
                            var pct   = ((ctx.parsed / total) * 100).toFixed(1);
                            return ' ' + ctx.label + ': ' + ctx.parsed.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}) + ' (' + pct + '%)';
                        }
                    }
                }
            }
        }
    });
}());
</script>
<?php endif; ?>

</body>
</html>
