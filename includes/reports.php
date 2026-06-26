<?php
/**
 * Report definitions.
 * Each entry:
 *   id            - unique key used in URL
 *   title         - display name on dashboard card
 *   desc          - short description shown on card
 *   icon          - emoji icon
 *   db            - config key of the DB to connect to
 *   query         - SQL to run (placeholders replaced at runtime)
 *   date_filter   - optional bool: show date-range picker on report page
 *   query_builder - optional string: function name that builds the query dynamically
 *   chart         - optional pie chart config (count-based)
 *   chart2        - optional second pie chart config (value_col-based)
 */
function getReports(): array {
    return [
        [
            'id'            => 'customer_status',
            'title'         => 'Customer Status',
            'desc'          => 'Customer list with assigned sales clerk and last purchase date.',
            'icon'          => '👥',
            'db'            => 'db_customer',
            'query'         => "SELECT 'Loading...' AS Message",
            'date_filter'   => true,
            'query_builder' => 'buildCustomerStatusQuery',
            'popup'         => true,
            'chart'         => [
                'type'      => 'pie',
                'label_col' => 'Sales Clerk',
                'title'     => 'Customers by Sales Clerk',
            ],
            'chart2'        => [
                'type'      => 'pie',
                'label_col' => 'Customer Name',
                'value_col' => 'Spent',
                'limit'     => 20,
                'title'     => 'Top 20 Customers by Spent',
            ],
        ],
        // ── Add more reports below following the same structure ──
    ];
}

function getReportById(string $id): ?array {
    foreach (getReports() as $r) {
        if ($r['id'] === $id) return $r;
    }
    return null;
}

/**
 * Builds the Customer Status query.
 * Always returns all customers. When dates are supplied, Spent reflects
 * transactions (TransType='IN') within that range across the current
 * transactions table and any monthly archive tables that exist.
 * When no dates are supplied, Spent = 0.00 for all rows.
 *
 * Column assumptions (update if your schema differs):
 *   Amount       → monetary value per transaction
 *   DateTime     → transaction date column
 *   CustomerCode → customer identifier linking to tblcustomer
 */
function buildCustomerStatusQuery(string $startDate, string $endDate, array $cfg, mysqli $conn): string {
    $hasDates  = $startDate !== '' && $endDate !== '';
    $dbCust    = $cfg['db_customer']         ?? '';
    $dbHistory = $cfg['db_customer_history'] ?? '';

    if (!$hasDates) {
        return "SELECT
                    CustomerCode                                       AS `Customer Code`,
                    CustomerName                                       AS `Customer Name`,
                    CustomerPrefClerk                                  AS `Sales Clerk`,
                    Customer_Last_Purchased                            AS `Last Purchase Date`,
                    DATEDIFF(CURDATE(), Customer_Last_Purchased)       AS `Days Since Purchase`,
                    0.00                                               AS `Spent`
                FROM tblcustomer
                ORDER BY Customer_Last_Purchased IS NULL ASC,
                         Customer_Last_Purchased DESC";
    }

    // Calculate YYYYMM bounds for filtering history tables
    $startYm = (new DateTime($startDate))->format('Ym');
    $endYm   = (new DateTime($endDate))->format('Ym');

    // Get all monthly history tables matching the naming pattern, then filter by date range
    $historyTables = [];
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
                if ($ym >= $startYm && $ym <= $endYm) {
                    $historyTables[] = $row[0];
                }
            }
            $stmt->close();
        }
    }

    $sd = $conn->real_escape_string($startDate);
    $ed = $conn->real_escape_string($endDate);

    $parts = [];
    if ($dbCust) {
        $parts[] = "SELECT CustomerCode, Amount
                    FROM `{$dbCust}`.tblcustomertransactions
                    WHERE TransType = 'IN' AND DateTime BETWEEN '{$sd} 00:00:00' AND '{$ed} 23:59:59'";
    }
    foreach ($historyTables as $tbl) {
        $parts[] = "SELECT CustomerCode, Amount
                    FROM `{$dbHistory}`.`{$tbl}`
                    WHERE TransType = 'IN' AND DateTime BETWEEN '{$sd} 00:00:00' AND '{$ed} 23:59:59'";
    }

    $unionSql = $parts
        ? implode("\n        UNION ALL\n        ", $parts)
        : "SELECT NULL AS CustomerCode, 0 AS Amount WHERE 0 = 1";

    return "SELECT
                c.CustomerCode                                        AS `Customer Code`,
                c.CustomerName                                        AS `Customer Name`,
                c.CustomerPrefClerk                                   AS `Sales Clerk`,
                c.Customer_Last_Purchased                             AS `Last Purchase Date`,
                DATEDIFF(CURDATE(), c.Customer_Last_Purchased)        AS `Days Since Purchase`,
                ROUND(COALESCE(SUM(t.Amount), 0), 2)                 AS `Spent`
            FROM tblcustomer c
            LEFT JOIN (
                {$unionSql}
            ) t ON c.CustomerCode = t.CustomerCode
            GROUP BY c.CustomerCode, c.CustomerName, c.CustomerPrefClerk, c.Customer_Last_Purchased
            ORDER BY c.Customer_Last_Purchased IS NULL ASC,
                     c.Customer_Last_Purchased DESC";
}
