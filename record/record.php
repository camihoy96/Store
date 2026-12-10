<?php
ob_start();
// Check authentication FIRST (before any output)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Get database connection
require_once __DIR__ . '/../dbconn.php';
// Check if user is logged in and is admin
if (!isset($_SESSION['loggedin']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: /access_denied.php");
    exit();
}

// Check if payment columns exist
$hasPaymentMethod = false;
$hasReferenceNo   = false;
$hasSplitCash     = false;
$hasSplitWallet   = false;
$hasSplitProvider = false;

$chk1 = $conn->query("SHOW COLUMNS FROM transactions LIKE 'payment_method'");
if ($chk1 && $chk1->num_rows > 0) $hasPaymentMethod = true;
$chk2 = $conn->query("SHOW COLUMNS FROM transactions LIKE 'reference_no'");
if ($chk2 && $chk2->num_rows > 0) $hasReferenceNo = true;
$chk3 = $conn->query("SHOW COLUMNS FROM transactions LIKE 'split_cash_amount'");
if ($chk3 && $chk3->num_rows > 0) $hasSplitCash = true;
$chk4 = $conn->query("SHOW COLUMNS FROM transactions LIKE 'split_wallet_amount'");
if ($chk4 && $chk4->num_rows > 0) $hasSplitWallet = true;
$chk5 = $conn->query("SHOW COLUMNS FROM transactions LIKE 'split_wallet_provider'");
if ($chk5 && $chk5->num_rows > 0) $hasSplitProvider = true;

// E-wallet color/icon map
$ewalletMeta = [
    'gcash'    => ['label'=>'GCash',    'color'=>'#0a6dff','icon'=>'💳'],
    'maya'     => ['label'=>'Maya',     'color'=>'#00b050','icon'=>'🎫'],
    'paymaya'  => ['label'=>'Maya',     'color'=>'#00b050','icon'=>'🎫'],
    'grabpay'  => ['label'=>'GrabPay',  'color'=>'#00b14f','icon'=>'💳'],
    'shopeepay'=> ['label'=>'ShopeePay','color'=>'#ee4d2d','icon'=>'💳'],
    'seabank'  => ['label'=>'SeaBank',  'color'=>'#2b4fff','icon'=>'🪪'],
    'coins'    => ['label'=>'Coins.ph', 'color'=>'#f5a623','icon'=>'💳'],
];

/* ═══════════════════════════════════════════════════════════════════════
   SINGLE SOURCE OF TRUTH FOR COGS / CAPITAL / PROFIT
   Every place in record.php that needs capital/profit MUST call these.
   ═══════════════════════════════════════════════════════════════════════ */

/**
 * Compute revenue, capital (COGS) and profit for a single transaction row.
 * Skips voided items. Reads $item['cogs'] as the LINE-TOTAL cost.
 *
 * @param string $itemsJson  raw transactions.items JSON
 * @return array{revenue:float, capital:float, profit:float, has_cogs:bool, voided_capital:float}
 */
function txnFinancials(string $itemsJson): array {
    $items = json_decode($itemsJson, true);
    $out = ['revenue' => 0.0, 'capital' => 0.0, 'profit' => 0.0, 'has_cogs' => false, 'voided_capital' => 0.0];
    if (!is_array($items)) return $out;

    foreach ($items as $it) {
        $qty   = (float)($it['qty']   ?? 0);
        $price = (float)($it['price'] ?? 0);
        $lineRevenue = $qty * $price;

        $cogsRaw = $it['cogs'] ?? null;
        $hasCost = ($cogsRaw !== null) && ((float)$cogsRaw > 0);
        $lineCost = $hasCost ? (float)$cogsRaw : 0.0;

        $isVoided = (($it['status'] ?? '') === 'voided');

        if ($isVoided) {
            // Track voided cost separately (useful for reports, but not counted in totals)
            $out['voided_capital'] += $lineCost;
            continue;
        }

        $out['revenue'] += $lineRevenue;
        if ($hasCost) {
            $out['capital'] += $lineCost;
            $out['profit']  += $lineRevenue - $lineCost;
            $out['has_cogs'] = true;
        }
    }
    return $out;
}

/**
 * Aggregate per-product breakdown from a list of transaction rows.
 * Groups by product_id (falls back to name), splits by measurement_type.
 *
 * @param array $rows  array of assoc rows (each with 'items' key)
 * @return array keyed by "pid|unit"
 */
function aggregateProductBreakdown(array $rows): array {
    $totals = [];
    foreach ($rows as $row) {
        $items = json_decode($row['items'] ?? '[]', true);
        if (!is_array($items)) continue;

        foreach ($items as $it) {
            if (($it['status'] ?? '') === 'voided') continue;

            // 🚫 ADD THIS: Skip custom items or anything with "delivery" or "fee" in the name
            if (!empty($it['custom']) || stripos($it['name'] ?? '', 'delivery') !== false || stripos($it['name'] ?? '', 'fee') !== false) {
                continue; 
            }

            $nm   = $it['name']       ?? 'Unnamed';
            $pid  = !empty($it['product_id']) ? $it['product_id'] : $nm;
            $unit = $it['measurement_type'] ?? 'pieces';
            $key  = $pid . '|' . $unit;

            $qty   = (float)($it['qty']   ?? 0);
            $price = (float)($it['price'] ?? 0);
            $cogs  = $it['cogs'] ?? null;
            $hasCost = ($cogs !== null) && ((float)$cogs > 0);
            $lineCost = $hasCost ? (float)$cogs : 0.0;

            if (!isset($totals[$key])) {
                $totals[$key] = [
                    'product_id' => $pid,
                    'name'       => $nm,
                    'unit'       => $unit,
                    'quantity'   => 0.0,
                    'revenue'    => 0.0,
                    'capital'    => 0.0,
                    'profit'     => 0.0,
                    'cost_rows'  => 0,
                ];
            }
            $totals[$key]['quantity'] += $qty;
            $totals[$key]['revenue']  += $qty * $price;
            if ($hasCost) {
                $totals[$key]['capital'] += $lineCost;
                $totals[$key]['profit']  += ($qty * $price) - $lineCost;
                $totals[$key]['cost_rows']++;
            }
        }
    }
    uasort($totals, fn($a,$b) => $b['revenue'] <=> $a['revenue']);
    return $totals;
}

function getPaymentMeta($pm, $ewalletMeta) {
    if (!$pm || strtolower(trim($pm)) === 'cash' || trim($pm) === '') {
        return ['label'=>'Cash','color'=>'#2a6e1a','icon'=>'💵','type'=>'cash'];
    }
    if (strtolower(trim($pm)) === 'split') {
        return ['label'=>'Split Payment','color'=>'#6a0dad','icon'=>'🔀','type'=>'split'];
    }
    $key = strtolower(str_replace([' ','-','_'],'',$pm));
    foreach ($ewalletMeta as $k => $meta) {
        if (strpos($key, $k) !== false) return array_merge($meta, ['type'=>'ewallet']);
    }
    return ['label'=>htmlspecialchars($pm),'color'=>'#7a5c00','icon'=>'📱','type'=>'ewallet'];
}

/* ═══════════ PAYMENT BREAKDOWN EXPORT (Excel) ══════════════════════════════════════════════ */
if (isset($_POST['export_breakdown']) && $_POST['export_breakdown'] === 'excel') {
    ob_end_clean();
    header('Content-Type: application/vnd.ms-excel');
    $filename = 'payment_breakdown_' . date('Y-m-d') . '.xls';
    header('Content-Disposition: attachment;filename=' . $filename);
    
    $pbDate = $_POST['pb_date'] ?? '';
    $pbMonth = $_POST['pb_month'] ?? '';
    $pbYear = $_POST['pb_year'] ?? '';

    $filterInfo = '';
    $filters = [];
    if (!empty($pbDate)) $filters[] = 'Date: ' . $pbDate;
    if (!empty($pbMonth)) $filters[] = 'Month: ' . date('F', mktime(0,0,0,$pbMonth,1));
    if (!empty($pbYear)) $filters[] = 'Year: ' . $pbYear;
    if (!empty($filters)) $filterInfo = ' (Filtered: ' . implode(', ', $filters) . ')';
    else $filterInfo = ' (All Transactions)';

    $settings = [];
    $businessName = 'Angel\'s Bakeshop';
    $settingsResult = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    if ($settingsResult) {
        while ($setting = $settingsResult->fetch_assoc()) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }
        $businessName = $settings['business_name'] ?? 'Angel\'s Bakeshop';
    }

    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body{font-family:Arial,sans-serif;}
        .title{font-size:16pt;font-weight:bold;text-align:center;color:#2c3e50;}
        .subtitle{font-size:12pt;text-align:center;margin-bottom:5px;color:#555;}
        .report-type{font-size:10pt;text-align:center;margin-bottom:15px;color:#ff6600;font-weight:bold;}
        th{background:#2c3e50;color:white;padding:8px;border:1px solid #ddd;}
        td{padding:6px;border:1px solid #ddd;}
        .totals{background:#f0f0f0;font-weight:bold;}
    </style></head><body>
    <div class="title">' . htmlspecialchars($businessName) . '</div>
    <div class="subtitle">PAYMENT BREAKDOWN REPORT</div>
    <div class="report-type">' . htmlspecialchars($filterInfo) . '</div>
    <div style="text-align:right;font-style:italic;margin-bottom:15px;">Generated: ' . date("F j, Y g:i A") . '</div>
    <table cellspacing="0"><thead><tr>
        <th>Trans #</th><th>Payment Type</th><th>Provider</th><th>Ref. No.</th><th>Amount</th>
    </tr></thead><tbody>';

    $q = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
    $params=[]; $types='';
    if (!empty($pbDate)) { $q .= " AND date=?"; $params[] = $pbDate; $types .= 's'; }
    if (!empty($pbMonth)) { $q .= " AND MONTH(date)=?"; $params[] = (int)$pbMonth; $types .= 'i'; }
    if (!empty($pbYear)) { $q .= " AND YEAR(date)=?"; $params[] = (int)$pbYear; $types .= 'i'; }
    $q .= " ORDER BY id DESC";
    
    $stmt = $conn->prepare($q);
    if(!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $tTotal = 0;
    while($row = $res->fetch_assoc()){
        $pm = $hasPaymentMethod ? trim($row['payment_method'] ?? 'Cash') : 'Cash';
        $total = (float)$row['total'];
        $ref = $hasReferenceNo ? ($row['reference_no'] ?? '') : '';
        $tTotal += $total;
        
        $displayType = strtoupper($pm);
        $displayProvider = 'N/A';
        
        if (strtolower($pm) === 'split') {
            $displayType = 'SPLIT PAYMENT';
            $splitCash = $hasSplitCash ? (float)($row['split_cash_amount'] ?? 0) : 0;
            $splitWallet = $hasSplitWallet ? (float)($row['split_wallet_amount'] ?? 0) : 0;
            $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? 'E-Wallet') : 'E-Wallet';
            $displayProvider = $splitProvider . ' (Split)';
            $amountDisplay = '₱' . number_format($total, 2) . ' (Cash: ₱' . number_format($splitCash, 2) . ' | ' . $splitProvider . ': ₱' . number_format($splitWallet, 2) . ')';
        } else {
            $providerLower = strtolower($pm);
            $isBank = (strpos($providerLower, 'bank') !== false || strpos($providerLower, 'bpi') !== false || strpos($providerLower, 'bdo') !== false || strpos($providerLower, 'metro') !== false || strpos($providerLower, 'union') !== false || strpos($providerLower, 'security') !== false || strpos($providerLower, 'rcbc') !== false);
            if (!$isBank && $pm !== 'Cash') {
                $displayProvider = $pm;
            }
            $amountDisplay = '₱' . number_format($total, 2);
        }
        
        echo '<tr>
                <td style="text-align:center;">' . $row['id'] . '</td>
                <td>' . htmlspecialchars($displayType) . '</td>
                <td>' . htmlspecialchars($displayProvider) . '</td>
                <td>' . htmlspecialchars($ref ?: '—') . '</td>
                <td style="text-align:right;">' . $amountDisplay . '</td>
              </tr>';
    }
    
    echo '<tr class="totals">
            <td colspan="4" style="text-align:right;"><strong>TOTAL:</strong></td>
            <td style="text-align:right;"><strong>₱' . number_format($tTotal, 2) . '</strong></td>
          </tr></tbody></table>
    <div style="text-align:center;font-style:italic;margin-top:20px;color:#888;">End of Report - Generated on ' . date("F j, Y g:i A") . '</div></body></html>';
    exit;
}

/* ═══════════ PAYMENT BREAKDOWN EXPORT (PDF) ════════════════════════════════════════════════ */
if (isset($_GET['export_breakdown']) && $_GET['export_breakdown'] === 'pdf') {
    ob_end_clean();
    require(__DIR__ . '/../fpdf.php');
    
    $pbDate = $_GET['pb_date'] ?? '';
    $pbMonth = $_GET['pb_month'] ?? '';
    $pbYear = $_GET['pb_year'] ?? '';

    $filterInfo = '';
    $filters = [];
    if (!empty($pbDate)) $filters[] = 'Date: ' . $pbDate;
    if (!empty($pbMonth)) $filters[] = 'Month: ' . date('F', mktime(0,0,0,$pbMonth,1));
    if (!empty($pbYear)) $filters[] = 'Year: ' . $pbYear;
    if (!empty($filters)) $filterInfo = 'Filtered: ' . implode(', ', $filters);
    else $filterInfo = 'All Transactions';

    $settings = [];
    $businessName = 'Angel\'s Bakeshop';
    $settingsResult = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    if ($settingsResult) {
        while ($setting = $settingsResult->fetch_assoc()) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }
        $businessName = $settings['business_name'] ?? 'Angel\'s Bakeshop';
    }

    $q = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
    $params=[]; $types='';
    if (!empty($pbDate)) { $q .= " AND date=?"; $params[] = $pbDate; $types .= 's'; }
    if (!empty($pbMonth)) { $q .= " AND MONTH(date)=?"; $params[] = (int)$pbMonth; $types .= 'i'; }
    if (!empty($pbYear)) { $q .= " AND YEAR(date)=?"; $params[] = (int)$pbYear; $types .= 'i'; }
    $q .= " ORDER BY id DESC";
    
    $stmt = $conn->prepare($q);
    if(!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $pdf = new FPDF('L'); // Landscape for more width
    $pdf->AddPage();
    $pdf->SetFont('Arial','B',16);
    $pdf->Cell(0,10, htmlspecialchars($businessName), 0,1,'C');
    $pdf->SetFont('Arial','B',12);
    $pdf->Cell(0,8,'PAYMENT BREAKDOWN REPORT', 0,1,'C');
    $pdf->SetFont('Arial','I',10);
    $pdf->Cell(0,6, $filterInfo, 0,1,'C');
    $pdf->SetFont('Arial','',9);
    $pdf->Cell(0,6,'Generated: ' . date("F j, Y g:i A"), 0,1,'R');
    $pdf->Ln(5);
    
    $pdf->SetFont('Arial','B',9);
    $pdf->Cell(25,8,'Trans #',1);
    $pdf->Cell(40,8,'Payment Type',1);
    $pdf->Cell(40,8,'Provider',1);
    $pdf->Cell(40,8,'Ref. No.',1);
    $pdf->Cell(40,8,'Amount',1);
    $pdf->Ln();
    
    $pdf->SetFont('Arial','',8);
    $tTotal = 0;
    foreach($pdfRows as $row){
        $pm = $hasPaymentMethod ? trim($row['payment_method'] ?? 'Cash') : 'Cash';
        $total = (float)$row['total'];
        $ref = $hasReferenceNo ? ($row['reference_no'] ?? '') : '';
        $tTotal += $total;
        
        $displayType = strtoupper($pm);
        $displayProvider = 'N/A';
        
        if (strtolower($pm) === 'split') {
            $displayType = 'SPLIT';
            $splitCash = $hasSplitCash ? (float)($row['split_cash_amount'] ?? 0) : 0;
            $splitWallet = $hasSplitWallet ? (float)($row['split_wallet_amount'] ?? 0) : 0;
            $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? 'E-Wallet') : 'E-Wallet';
            $displayProvider = $splitProvider;
            $amountDisplay = 'P' . number_format($total, 2) . ' (C:' . number_format($splitCash, 0) . '|W:' . number_format($splitWallet, 0) . ')';
        } else {
            $providerLower = strtolower($pm);
            $isBank = (strpos($providerLower, 'bank') !== false || strpos($providerLower, 'bpi') !== false || strpos($providerLower, 'bdo') !== false || strpos($providerLower, 'metro') !== false || strpos($providerLower, 'union') !== false || strpos($providerLower, 'security') !== false || strpos($providerLower, 'rcbc') !== false);
            if (!$isBank && $pm !== 'Cash') {
                $displayProvider = $pm;
            }
            $amountDisplay = 'P' . number_format($total, 2);
        }
        
        $pdf->Cell(25,8, $row['id'],1);
        $pdf->Cell(40,8, $displayType,1);
        $pdf->Cell(40,8, $displayProvider,1);
        $pdf->Cell(40,8, $ref ?: '—',1);
        $pdf->Cell(40,8, $amountDisplay,1,0,'R');
        $pdf->Ln();
    }
    
    $pdf->SetFont('Arial','B',9);
    $pdf->Cell(145,8,'TOTAL:',1,0,'R');
    $pdf->Cell(40,8,'P' . number_format($tTotal, 2),1,0,'R');
    $pdf->Ln();
    
    $pdf->Output('D', 'Payment_Breakdown_Report_' . date('Ymd_His') . '.pdf');
    exit;
}

/* ═══════════ TRANSACTION EXPORT (Excel) ══════════════════════════════════════════════ */
if (isset($_POST['export'])) {
    ob_end_clean();
    header('Content-Type: application/vnd.ms-excel');
    $filename = 'transaction_records_' . date('Y-m-d') . ($_POST['export'] !== 'all' ? '_filtered' : '_all') . '.xls';
    header('Content-Disposition: attachment;filename=' . $filename);
    
    $filterDate    = $_POST['date'] ?? '';
    $filterMonth   = $_POST['month'] ?? '';
    $filterYear    = $_POST['year'] ?? '';
    $filterTransId = $_POST['trans_id'] ?? '';

    $settings = [];
    $businessName = 'Angel\'s Bakeshop';
    $settingsResult = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    if ($settingsResult) {
        while ($setting = $settingsResult->fetch_assoc()) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }
        $businessName = $settings['business_name'] ?? 'Angel\'s Bakeshop';
    }

    $filterInfo = '';
    if ($_POST['export'] !== 'all') {
        $filters = [];
        if (!empty($filterDate))    $filters[] = 'Date: ' . $filterDate;
        if (!empty($filterTransId)) $filters[] = 'Transaction #: ' . $filterTransId;
        if (!empty($filterMonth))   $filters[] = 'Month: ' . date('F', mktime(0,0,0,$filterMonth,1));
        if (!empty($filterYear))    $filters[] = 'Year: ' . $filterYear;
        $filterInfo = !empty($filters) ? ' (Filtered: ' . implode(', ', $filters) . ')' : ' (Filtered)';
    } else {
        $filterInfo = ' (All Transactions)';
    }

    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body{font-family:Arial,sans-serif;}
        .title{font-size:16pt;font-weight:bold;text-align:center;color:#2c3e50;}
        .subtitle{font-size:12pt;text-align:center;margin-bottom:5px;color:#555;}
        .report-type{font-size:10pt;text-align:center;margin-bottom:15px;color:#ff6600;font-weight:bold;}
        th{background:#2c3e50;color:white;padding:8px;border:1px solid #ddd;}
        td{padding:6px;border:1px solid #ddd;}
        .items-table th{background:#f5f5f5;color:black;}
        .totals{background:#f0f0f0;font-weight:bold;}
        .footer{text-align:center;font-style:italic;margin-top:20px;color:#888;}
    </style></head><body>
    <div class="title">' . htmlspecialchars($businessName) . '</div>
    <div class="subtitle">TRANSACTION RECORDS REPORT</div>
    <div class="report-type">' . htmlspecialchars($filterInfo) . '</div>
    <div style="text-align:right;font-style:italic;margin-bottom:15px;">Generated: ' . date("F j, Y") . ' at ' . date("g:i A") . '</div>';

    echo '<table cellspacing="0"><thead><tr>
    <th>Trans #</th><th>Cashier</th><th>Date</th><th>Time</th>
    <th>Payment</th><th>Capital</th><th>Profit</th>
    <th>Total</th><th>Paid</th><th>Change</th><th>Items</th>
</tr></thead><tbody>';

    $q = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
    $params=[]; $types='';
    if ($_POST['export'] !== 'all') {
        if (!empty($filterDate))    { $q .= " AND date=?";        $params[] = $filterDate;            $types .= 's'; }
        if (!empty($filterTransId)) { $q .= " AND id = ?";        $params[] = intval($filterTransId); $types .= 'i'; }
        if (!empty($filterMonth))   { $q .= " AND MONTH(date)=?"; $params[] = intval($filterMonth);    $types .= 'i'; }
        if (!empty($filterYear))    { $q .= " AND YEAR(date)=?";  $params[] = intval($filterYear);     $types .= 'i'; }
    }
    $q .= " ORDER BY id DESC";
    $stmt = $conn->prepare($q);
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $tS=0; $tP=0; $tC=0; $tPcs=0; $tKg=0;
    $tCapital=0; $tProfit=0;
    $rowsForBreakdown = []; // <-- FIX: Initialize array

    while ($row = $res->fetch_assoc()) {
        $rowsForBreakdown[] = $row; // <-- FIX:  row for breakdown
        $its = json_decode($row['items'], true);
        $fi  = '';
        if (is_array($its)) {
            $fi = '<table class="items-table" width="100%"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>';
            foreach ($its as $it) {
                if (($it['status'] ?? '') === 'voided') continue;
                $n   = htmlspecialchars($it['name']  ?? '');
                $qty = $it['qty']   ?? 0;
                $pr  = $it['price'] ?? 0;
                $fi .= '<tr><td>'.$n.'</td><td>'.$qty.'</td><td>&#8369;'.number_format($pr,2).'</td><td>&#8369;'.number_format($qty*$pr,2).'</td></tr>';
                if (($it['measurement_type'] ?? '') === 'kg') $tKg += (float)$qty; else $tPcs += (int)$qty;
            }
            $fi .= '</tbody></table>';
        }

        $tS += $row['total'];
        $tP += $row['paid'];
        $tC += $row['change_due'];

        $fin = txnFinancials($row['items'] ?? '[]');
        $tCapital += $fin['capital'];
        $tProfit  += $fin['profit'];
        $capCell  = $fin['has_cogs'] ? '&#8369;' . number_format($fin['capital'], 2) : '—';
        $profCell = $fin['has_cogs'] ? '&#8369;' . number_format($fin['profit'],  2) : '—';

        $pmRow = $hasPaymentMethod ? ($row['payment_method'] ?? 'Cash') : 'Cash';
        if (!$pmRow) $pmRow = 'Cash';
        $splitCash     = $hasSplitCash     ? (float)($row['split_cash_amount'] ?? 0) : 0;
        $splitWallet   = $hasSplitWallet   ? (float)($row['split_wallet_amount'] ?? 0) : 0;
        $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? '') : '';
        $pmMeta        = getPaymentMeta($pmRow, $ewalletMeta);
        $pmDisplay     = htmlspecialchars(strtoupper($pmMeta['label']));
        if (strtolower($pmRow) === 'split' && $splitCash > 0 && $splitWallet > 0) {
            $pmDisplay .= " (Cash: ₱" . number_format($splitCash, 2);
            if ($splitProvider) {
                $pmDisplay .= " | " . $splitProvider . ": ₱" . number_format($splitWallet, 2);
            }
            $pmDisplay .= ")";
        }
        $ref = $hasReferenceNo ? ($row['reference_no'] ?? '') : '';
        if ($ref) {
            $pmDisplay .= " [Ref: " . htmlspecialchars($ref) . "]";
        }

        echo '<tr>
                <td style="text-align:center;">' . $row['id'] . '</td>
                <td>' . htmlspecialchars($row['cashier_name']) . '</td>
                <td>' . date("F j, Y", strtotime($row['date'])) . '</td>
                <td>' . date("g:i A", strtotime($row['time'])) . '</td>
                <td>' . $pmDisplay . '</td>
                <td style="text-align:right;color:#2b6cb0;">' . $capCell . '</td>
                <td style="text-align:right;color:#2f855a;font-weight:bold;">' . $profCell . '</td>
                <td style="text-align:right;">&#8369;' . number_format($row['total'],2) . '</td>
                <td style="text-align:right;">&#8369;' . number_format($row['paid'],2) . '</td>
                <td style="text-align:right;">&#8369;' . number_format($row['change_due'],2) . '</td>
                <td>' . $fi . '</td>
              </tr>';
    }

    $kgDisplay = $tKg == floor($tKg) ? (int)$tKg : rtrim(rtrim(number_format($tKg,3),'0'),'.');
    echo '<tr class="totals">
        <td colspan="5" style="text-align:right;"><strong>TOTALS:</strong></td>
        <td style="text-align:right;color:#2b6cb0;"><strong>&#8369;' . number_format($tCapital, 2) . '</strong></td>
        <td style="text-align:right;color:#2f855a;"><strong>&#8369;' . number_format($tProfit,  2) . '</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($tS,2) . '</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($tP,2) . '</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($tC,2) . '</strong></td>
        <td><strong>' . $tPcs . ' pc / ' . $kgDisplay . ' kg</strong></td>
      </tr></tbody></table>';

    // ═══════════ PRODUCT BREAKDOWN SECTION (EXCEL) ═══════════
    echo '<h2 style="margin-top:30px; font-size:14pt; color:#2c3e50; text-align:center; page-break-before:always;">PRODUCT BREAKDOWN</h2>';
    echo '<table cellspacing="0" style="margin-top:10px; width:100%;"><thead><tr>
        <th style="background:#f5f5f5;color:black;">Product</th>
        <th style="background:#f5f5f5;color:black;">Unit</th>
        <th style="background:#f5f5f5;color:black;">Qty Sold</th>
        <th style="background:#f5f5f5;color:black;">Revenue</th>
        <th style="background:#f5f5f5;color:black;">Capital</th>
        <th style="background:#f5f5f5;color:black;">Profit</th>
    </tr></thead><tbody>';
    
    $productTotals = aggregateProductBreakdown($rowsForBreakdown);
    $grandRev = 0; $grandCap = 0; $grandProf = 0;
    
    foreach ($productTotals as $pt) {
        $grandRev += $pt['revenue'];
        if (!empty($pt['cost_rows'])) {
            $grandCap += $pt['capital'];
            $grandProf += $pt['profit'];
        }
        $ud = ($pt['unit'] === 'kg') ? 'kg' : 'pc';
        $qd = ($pt['unit'] === 'kg') 
            ? (($pt['quantity'] == floor($pt['quantity'])) ? (int)$pt['quantity'] : rtrim(rtrim(number_format($pt['quantity'], 3), '0'), '.')) 
            : (int)$pt['quantity'];
            
        $capCell = !empty($pt['cost_rows']) ? '&#8369;' . number_format($pt['capital'], 2) : '—';
        $profCell = !empty($pt['cost_rows']) ? '&#8369;' . number_format($pt['profit'], 2) : '—';
        
        echo '<tr>
            <td>' . htmlspecialchars($pt['name']) . '</td>
            <td style="text-align:center;">' . $ud . '</td>
            <td style="text-align:center;">' . $qd . '</td>
            <td style="text-align:right;">&#8369;' . number_format($pt['revenue'], 2) . '</td>
            <td style="text-align:right;">' . $capCell . '</td>
            <td style="text-align:right;">' . $profCell . '</td>
        </tr>';
    }
    
    echo '<tr class="totals">
        <td colspan="3" style="text-align:right;"><strong>TOTALS:</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($grandRev, 2) . '</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($grandCap, 2) . '</strong></td>
        <td style="text-align:right;"><strong>&#8369;' . number_format($grandProf, 2) . '</strong></td>
    </tr></tbody></table>';
    
    echo '<div class="footer">End of Report - Generated on ' . date("F j, Y g:i A") . '</div></body></html>';
    exit;
}

/* ═══════════ TRANSACTION EXPORT (PDF) ════════════════════════════════════════════════ */
if (isset($_GET['export']) && in_array($_GET['export'],['pdf','pdf_all'])) {
    ob_end_clean();
    require(__DIR__ . '/../fpdf.php');
    
    $settings = [];
    $businessName = 'Angel\'s Bakeshop';
    $settingsResult = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    if ($settingsResult) {
        while ($setting = $settingsResult->fetch_assoc()) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }
        $businessName = $settings['business_name'] ?? 'Angel\'s Bakeshop';
    }
    
    $filterInfo = '';
    if ($_GET['export'] === 'pdf' && !empty($_GET)) {
        $filters = [];
        if (!empty($_GET['date']))    $filters[] = 'Date: ' . $_GET['date'];
        if (!empty($_GET['trans_id']))$filters[] = 'Trans #: ' . $_GET['trans_id'];
        if (!empty($_GET['month']))   $filters[] = 'Month: ' . date('F', mktime(0,0,0,$_GET['month'],1));
        if (!empty($_GET['year']))    $filters[] = 'Year: ' . $_GET['year'];
        $filterInfo = !empty($filters) ? 'Filtered: ' . implode(', ', $filters) : 'Filtered';
    } else {
        $filterInfo = 'All Transactions';
    }
    
    $q = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
    $pdfParams = []; $pdfTypes = '';
    if($_GET['export']==='pdf'){
        if(!empty($_GET['date']))     { $q.=" AND date=?";           $pdfParams[]=$_GET['date'];           $pdfTypes.='s'; }
        if(!empty($_GET['trans_id'])) { $q.=" AND id=?";             $pdfParams[]=intval($_GET['trans_id']); $pdfTypes.='i'; }
        if(!empty($_GET['month']))    { $q.=" AND MONTH(date)=?";    $pdfParams[]=intval($_GET['month']);    $pdfTypes.='i'; }
        if(!empty($_GET['year']))     { $q.=" AND YEAR(date)=?";     $pdfParams[]=intval($_GET['year']);     $pdfTypes.='i'; }
    }
    $q.=" ORDER BY id DESC";
    
    $stmtPdf = $conn->prepare($q);
    if(!empty($pdfParams)) $stmtPdf->bind_param($pdfTypes, ...$pdfParams);
    $stmtPdf->execute();
    $res = $stmtPdf->get_result();
    
    // Store rows for both main table and product breakdown
    $pdfRows = [];
    $tS=0; $tP=0; $tC=0; $tPcs=0; $tKg=0.0;
    $tCapital=0; $tProfit=0;
    
    while ($r = $res->fetch_assoc()) {
        $pdfRows[] = $r;
        $tS += $r['total']; $tP += $r['paid']; $tC += $r['change_due'];

        $fin = txnFinancials($r['items'] ?? '[]');
        $tCapital += $fin['capital'];
        $tProfit  += $fin['profit'];

        $its = json_decode($r['items'], true);
        if (is_array($its)) {
            foreach ($its as $it) {
                if (($it['status'] ?? '') === 'voided') continue;
                $qty = $it['qty'] ?? 0;
                if (($it['measurement_type'] ?? '') === 'kg') $tKg += (float)$qty; 
                else $tPcs += (int)$qty;
            }
        }
    }

    $pdf = new FPDF(); 
    $pdf->AddPage();
    $pdf->SetFont('Arial','B',16); 
    $pdf->Cell(0,10, htmlspecialchars($businessName), 0,1,'C');
    $pdf->SetFont('Arial','B',12); 
    $pdf->Cell(0,8,'TRANSACTION RECORDS REPORT', 0,1,'C');
    $pdf->SetFont('Arial','I',10); 
    $pdf->Cell(0,6, $filterInfo, 0,1,'C');
    $pdf->SetFont('Arial','',9);   
    $pdf->Cell(0,6,'Generated: ' . date("F j, Y") . ' at ' . date("g:i A"), 0,1,'R');
    $pdf->Ln(5);
    
    $pdf->SetFont('Arial','B',8);
    $pdf->Cell(12,8,'Trans #',1); 
    $pdf->Cell(28,8,'Cashier',1); 
    $pdf->Cell(20,8,'Date',1);
    $pdf->Cell(16,8,'Time',1);    
    $pdf->Cell(22,8,'Payment',1);
    $pdf->Cell(18,8,'Capital',1); 
    $pdf->Cell(18,8,'Profit',1);
    $pdf->Cell(20,8,'Total',1);   
    $pdf->Cell(20,8,'Paid',1);    
    $pdf->Cell(18,8,'Change',1);
    $pdf->Ln();
    
    $pdf->SetFont('Arial','',8);
    foreach($pdfRows as $row){ // <-- FIX: Iterate stored rows instead of seeking
        $pm  = $hasPaymentMethod ? ($row['payment_method'] ?? 'Cash') : 'Cash';
        $ref = $hasReferenceNo   ? ($row['reference_no']   ?? '')      : '';
        if(!$pm) $pm='Cash';
        
        $splitCash = $hasSplitCash ? (float)($row['split_cash_amount'] ?? 0) : 0;
        $splitWallet = $hasSplitWallet ? (float)($row['split_wallet_amount'] ?? 0) : 0;
        $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? '') : '';
        
        $pmStr = strtoupper($pm);
        if (strtolower($pm) === 'split' && $splitCash > 0 && $splitWallet > 0) {
            $pmStr .= " (C:" . number_format($splitCash, 0) . "/W:" . number_format($splitWallet, 0);
            if ($splitProvider) $pmStr .= " " . substr($splitProvider, 0, 4);
            $pmStr .= ")";
        }
        if ($ref) {
            $pmStr .= " #" . substr($ref, 0, 10);
        }
        $fin     = txnFinancials($row['items'] ?? '[]');
        $capStr  = $fin['has_cogs'] ? number_format($fin['capital'], 2) : '—';
        $profStr = $fin['has_cogs'] ? number_format($fin['profit'],  2) : '—';
        
        $pdf->Cell(12,8,$row['id'],1); 
        $pdf->Cell(28,8,substr($row['cashier_name'],0,16),1);
        $pdf->Cell(20,8,date("M j",strtotime($row['date'])),1); 
        $pdf->Cell(16,8,date("g:i A",strtotime($row['time'])),1);
        $pdf->Cell(22,8,substr($pmStr,0,15),1);
        $pdf->Cell(18,8,$capStr,1,0,'R');
        $pdf->Cell(18,8,$profStr,1,0,'R');
        $pdf->Cell(20,8,'PHP ' . number_format($row['total'],2),1,0,'R');
        $pdf->Cell(20,8,'PHP ' . number_format($row['paid'],2),1,0,'R');
        $pdf->Cell(18,8,'PHP ' . number_format($row['change_due'],2),1,0,'R'); 
        $pdf->Ln();
        
        $its=json_decode($row['items'],true);
        if(is_array($its) && count($its)>0){
            $pdf->SetFont('Arial','',7);
            foreach($its as $it){
                $nm=substr($it['name']??'',0,25); 
                $qty=$it['qty']??0; 
                $pr=$it['price']??0;
                $pdf->Cell(15,4,'',0);
                $pdf->Cell(160,4,"- ".$nm." x ".$qty." @ PHP ".number_format($pr,2)." = PHP ".number_format($qty*$pr,2),0,1);
            }
            $pdf->SetFont('Arial','',8); 
            $pdf->Ln(2);
        }
    }
    
    $kgDisplay = $tKg == floor($tKg) ? (int)$tKg : rtrim(rtrim(number_format($tKg,3),'0'),'.');
    $pdf->SetFont('Arial','B',8);
    $pdf->Cell(98,8,'TOTALS:',1,0,'R');
    $pdf->Cell(18,8,number_format($tCapital,2),1,0,'R');
    $pdf->Cell(18,8,number_format($tProfit,  2),1,0,'R');
    $pdf->Cell(20,8,'PHP ' . number_format($tS,2),1,0,'R');
    $pdf->Cell(20,8,'PHP ' . number_format($tP,2),1,0,'R');
    $pdf->Cell(18,8,'PHP ' . number_format($tC,2),1,0,'R'); 
    $pdf->Ln();
    
    $pdf->Cell(98,8,'',0);
    $pdf->Cell(94,8,'Total Items: ' . $tPcs . ' pcs / ' . $kgDisplay . ' kg',1,1,'C');

    // ═══════════ PRODUCT BREAKDOWN SECTION (PDF) ═══════════
    $pdf->AddPage(); // Start fresh page for clean formatting
    $pdf->Ln(5);
    $pdf->SetFont('Arial','B',10);
    $pdf->Cell(0, 8, 'PRODUCT BREAKDOWN', 0, 1, 'C');
    
    $pdf->SetFont('Arial','B',7);
    $pdf->Cell(45,6,'Product',1); 
    $pdf->Cell(15,6,'Unit',1); 
    $pdf->Cell(20,6,'Qty',1);
    $pdf->Cell(30,6,'Revenue',1); 
    $pdf->Cell(30,6,'Capital',1); 
    $pdf->Cell(30,6,'Profit',1);
    $pdf->Ln();
    
    $pdf->SetFont('Arial','',7);
    $productTotalsPdf = aggregateProductBreakdown($pdfRows);
    $grandRevPdf = 0; $grandCapPdf = 0; $grandProfPdf = 0;
    
    foreach ($productTotalsPdf as $pt) {
        $grandRevPdf += $pt['revenue'];
        if (!empty($pt['cost_rows'])) {
            $grandCapPdf += $pt['capital'];
            $grandProfPdf += $pt['profit'];
        }
        $ud = ($pt['unit'] === 'kg') ? 'kg' : 'pc';
        $qd = ($pt['unit'] === 'kg') 
            ? (($pt['quantity'] == floor($pt['quantity'])) ? (int)$pt['quantity'] : rtrim(rtrim(number_format($pt['quantity'], 3), '0'), '.')) 
            : (int)$pt['quantity'];
            
        $capStrPdf = !empty($pt['cost_rows']) ? number_format($pt['capital'], 2) : '—';
        $profStrPdf = !empty($pt['cost_rows']) ? number_format($pt['profit'], 2) : '—';
        
        $pdf->Cell(45,6, substr($pt['name'], 0, 30), 1);
        $pdf->Cell(15,6, $ud, 1, 0, 'C');
        $pdf->Cell(20,6, (string)$qd, 1, 0, 'C');
        $pdf->Cell(30,6, 'PHP ' . number_format($pt['revenue'], 2), 1, 0, 'R');
        $pdf->Cell(30,6, $capStrPdf === '—' ? '—' : 'PHP ' . $capStrPdf, 1, 0, 'R');
        $pdf->Cell(30,6, $profStrPdf === '—' ? '—' : 'PHP ' . $profStrPdf, 1, 0, 'R');
        $pdf->Ln();
    }
    
    $pdf->SetFont('Arial','B',7);
    $pdf->Cell(80,6,'TOTALS:',1,0,'R');
    $pdf->Cell(30,6,'PHP ' . number_format($grandRevPdf, 2),1,0,'R');
    $pdf->Cell(30,6,'PHP ' . number_format($grandCapPdf, 2),1,0,'R');
    $pdf->Cell(30,6,'PHP ' . number_format($grandProfPdf, 2),1,0,'R');
    $pdf->Ln();

    $pdf->Output('D','Transaction_Report_' . date('Ymd_His') . ($_GET['export']==='pdf'?'_filtered':'_all') . '.pdf'); 
    exit;
}

// If we get here, it's not an export, so include the admin header
$pageTitle = 'Records';
require_once __DIR__ . '/../include/admin_header.php';

$ipp = 10;

// Active transactions
$pg  = max(1, (int)($_GET['page']??1));
$off = ($pg-1)*$ipp;
$fq  = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
if(!empty($_GET['date']))     $fq.=" AND date='".$conn->real_escape_string($_GET['date'])."'";
if(!empty($_GET['trans_id'])) $fq.=" AND id = ".intval($_GET['trans_id']);
if(!empty($_GET['month']))    $fq.=" AND MONTH(date)=".intval($_GET['month']);
if(!empty($_GET['year']))     $fq.=" AND YEAR(date)=".intval($_GET['year']);
$fq.=" ORDER BY id DESC";

$totalRows  = $conn->query(str_replace("SELECT *","SELECT COUNT(*) as c",$fq))->fetch_assoc()['c'];
$totalPages = ceil($totalRows/$ipp);
$result     = $conn->query($fq);

// Totals + CACHE BUILD for active transactions
$totalSales=0; $totalPaid=0; $totalChange=0; $totalPiecesSold=0; $totalKgSold=0;
$totalCapital = 0;                     
$totalProfit  = 0; 
$productTotals=[];
$cashCount=0; $ewalletCount=0; $ewalletBreakdown=[];
$activeTxnCache = [];

// First pass: gather all rows + compute top-line totals + count payment methods
$all = $conn->query($fq);
$allRows = [];
while ($row = $all->fetch_assoc()) {
    if ($row['status'] === 'voided') continue;
    $allRows[] = $row;

    $totalSales  += (float)$row['total'];
    $totalPaid   += (float)$row['paid'];
    $totalChange += (float)$row['change_due'];

    $fin = txnFinancials($row['items'] ?? '[]');
    $totalCapital += $fin['capital'];
    $totalProfit  += $fin['profit'];

    $pm = $hasPaymentMethod ? strtolower(trim($row['payment_method'] ?? 'cash')) : 'cash';
    if (!$pm) $pm = 'cash';
    if ($pm === 'cash') {
        $cashCount++;
    } else {
        $ewalletCount++;
        $ewalletBreakdown[$pm] = ($ewalletBreakdown[$pm] ?? 0) + 1;
    }

    // piece / kg counters — skip voided
    $its = json_decode($row['items'], true);
    if (is_array($its)) foreach ($its as $it) {
        if (($it['status'] ?? '') === 'voided') continue;
        $qty = (float)($it['qty'] ?? 0);
        if (($it['measurement_type'] ?? '') === 'kg') $totalKgSold     += $qty;
        else                                          $totalPiecesSold += (int)$qty;
    }

    // Cache for the active table's ref popup
    $pmRaw  = $hasPaymentMethod ? ($row['payment_method'] ?? 'Cash') : 'Cash';
    $refRaw = $hasReferenceNo   ? ($row['reference_no']   ?? '')      : '';
    if (!$pmRaw) $pmRaw = 'Cash';
    $splitCash     = $hasSplitCash     ? (float)($row['split_cash_amount'] ?? 0) : 0;
    $splitWallet   = $hasSplitWallet   ? (float)($row['split_wallet_amount'] ?? 0) : 0;
    $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? '') : '';
    $meta = getPaymentMeta($pmRaw, $ewalletMeta);
    $displayLabel = $meta['label'];
    if (strtolower($pmRaw) === 'split' && $splitCash > 0 && $splitWallet > 0) {
        $displayLabel .= " (₱" . number_format($splitCash, 2) . " + " . ($splitProvider ?: 'Wallet') . " ₱" . number_format($splitWallet, 2) . ")";
    }
    $activeTxnCache[$row['id']] = [
        'id'             => $row['id'],
        'cashier'        => $row['cashier_name'],
        'date'           => $row['date'],
        'items'          => $row['items'],
        'original_items' => $row['original_items'] ?? '[]',
        'status'         => $row['status'] ?? '',
        'edited_by'      => $row['edited_by'] ?? '',
        'edited_at'      => $row['edited_at'] ?? '',
        'edit_remarks'   => $row['edit_remarks'] ?? '',
        'pm_label'       => $displayLabel,
        'pm_icon'        => $meta['icon'],
        'pm_color'       => $meta['color'],
        'pm_type'        => $meta['type'],
        'pm_ref'         => $refRaw,
    ];
}

// Second pass: aggregate per-product using the shared helper
$productTotals = aggregateProductBreakdown($allRows);

// Voided
$vpg  = max(1,(int)($_GET['voided_page']??1));
$voff = ($vpg-1)*$ipp;
$voidedTotal  = $conn->query("SELECT COUNT(*) as c FROM transactions WHERE status='voided'")->fetch_assoc()['c'];
$voidedPages  = ceil($voidedTotal/$ipp);
$voidedStats  = $conn->query("SELECT COUNT(*) as cnt, COALESCE(SUM(total),0) as tot FROM transactions WHERE status='voided'")->fetch_assoc();
$voidedResult = $conn->query("SELECT * FROM transactions WHERE status='voided' ORDER BY voided_at DESC LIMIT $ipp OFFSET $voff");

$voidedTxnCache = [];
$vAll = $conn->query("SELECT * FROM transactions WHERE status='voided' ORDER BY voided_at DESC");
while($v = $vAll->fetch_assoc()){
    $vpmRaw  = $hasPaymentMethod ? ($v['payment_method'] ?? 'Cash') : 'Cash';
    $vrefRaw = $hasReferenceNo   ? ($v['reference_no']   ?? '')      : '';
    if(!$vpmRaw) $vpmRaw = 'Cash';
    
    $vSplitCash = $hasSplitCash ? (float)($v['split_cash_amount'] ?? 0) : 0;
    $vSplitWallet = $hasSplitWallet ? (float)($v['split_wallet_amount'] ?? 0) : 0;
    $vSplitProvider = $hasSplitProvider ? ($v['split_wallet_provider'] ?? '') : '';
    $vmeta = getPaymentMeta($vpmRaw, $ewalletMeta);
    
    $vTablePmLabel = $vmeta['label'];
    if (strtolower($vpmRaw) === 'split' && $vSplitCash > 0 && $vSplitWallet > 0) {
        $vTablePmLabel .= " (₱" . number_format($vSplitCash, 2) . " + " . ($vSplitProvider ?: 'Wallet') . " ₱" . number_format($vSplitWallet, 2) . ")";
    }
    $voidedTxnCache[$v['id']] = [
        'id'          => $v['id'],
        'cashier'     => $v['cashier_name'],
        'date'        => $v['date'],
        'items'       => $v['items'],
        'status'      => 'voided',
        'total'       => $v['total'],
        'voided_by'   => $v['voided_by']   ?? '',
        'voided_at'   => $v['voided_at']   ?? '',
        'void_reason' => $v['void_reason'] ?? '',
        'pm_label'    => $vTablePmLabel,
        'pm_icon'     => $vmeta['icon'],
        'pm_color'    => $vmeta['color'],
        'pm_type'     => $vmeta['type'],
        'pm_ref'      => $vrefRaw,
    ];
}

// Edited
$epg  = max(1,(int)($_GET['edited_page']??1));
$eoff = ($epg-1)*$ipp;
$editedTotal  = $conn->query("SELECT COUNT(*) as c FROM transactions WHERE edited_by IS NOT NULL")->fetch_assoc()['c'] ?? 0;
$editedPages  = ceil($editedTotal/$ipp);
$editedResult = $conn->query("SELECT * FROM transactions WHERE edited_by IS NOT NULL ORDER BY edited_at DESC LIMIT $ipp OFFSET $eoff");

$editedTxnCache = [];
$eAll = $conn->query("SELECT * FROM transactions WHERE edited_by IS NOT NULL ORDER BY edited_at DESC");
while($ed = $eAll->fetch_assoc()){
    $epmRaw  = $hasPaymentMethod ? ($ed['payment_method'] ?? 'Cash') : 'Cash';
    $erefRaw = $hasReferenceNo   ? ($ed['reference_no']   ?? '')      : '';
    if(!$epmRaw) $epmRaw = 'Cash';
    
    $eSplitCash = $hasSplitCash ? (float)($ed['split_cash_amount'] ?? 0) : 0;
    $eSplitWallet = $hasSplitWallet ? (float)($ed['split_wallet_amount'] ?? 0) : 0;
    $eSplitProvider = $hasSplitProvider ? ($ed['split_wallet_provider'] ?? '') : '';
    $emeta = getPaymentMeta($epmRaw, $ewalletMeta);
    
    $eTablePmLabel = $emeta['label'];
    if (strtolower($epmRaw) === 'split' && $eSplitCash > 0 && $eSplitWallet > 0) {
        $eTablePmLabel .= " (₱" . number_format($eSplitCash, 2) . " + " . ($eSplitProvider ?: 'Wallet') . " ₱" . number_format($eSplitWallet, 2) . ")";
    }
    $editedTxnCache[$ed['id']] = [
        'id'             => $ed['id'],
        'cashier'        => $ed['cashier_name'],
        'date'           => $ed['date'],
        'items'          => $ed['items'],
        'original_items' => $ed['original_items'] ?? '[]',
        'status'         => 'edited',
        'edited_by'      => $ed['edited_by']   ?? '',
        'edited_at'      => $ed['edited_at']   ?? '',
        'edit_remarks'   => $ed['edit_remarks'] ?? '',
        'pm_label'       => $eTablePmLabel,
        'pm_icon'        => $emeta['icon'],
        'pm_color'       => $emeta['color'],
        'pm_type'        => $emeta['type'],
        'pm_ref'         => $erefRaw,
    ];
}

// ─── PAYMENT BREAKDOWN LOGIC ─────────────────────────────────────────────────────────
$pbDate = $_GET['pb_date'] ?? '';
$pbMonth = $_GET['pb_month'] ?? '';
$pbYear = $_GET['pb_year'] ?? '';

$pbQuery = "SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided')";
$pbParams = [];
$pbTypes = '';

if (!empty($pbDate)) {
    $pbQuery .= " AND date = ?";
    $pbParams[] = $pbDate;
    $pbTypes .= 's';
}
if (!empty($pbMonth)) {
    $pbQuery .= " AND MONTH(date) = ?";
    $pbParams[] = (int)$pbMonth;
    $pbTypes .= 'i';
}
if (!empty($pbYear)) {
    $pbQuery .= " AND YEAR(date) = ?";
    $pbParams[] = (int)$pbYear;
    $pbTypes .= 'i';
}
$pbQuery .= " ORDER BY id DESC";

$stmtPB = $conn->prepare($pbQuery);
if (!empty($pbParams)) {
    $stmtPB->bind_param($pbTypes, ...$pbParams);
}
$stmtPB->execute();
$resPB = $stmtPB->get_result();

$pbCashTotal = 0;    $pbCashCount = 0;
$pbEwalletTotal = 0; $pbEwalletCount = 0;
$pbBankTotal = 0;    $pbBankCount = 0;
$pbSplitTotal = 0;   $pbSplitCount = 0;
$pbOverallTotal = 0;
$pbTransactions = [];
$pbItemsMap = [];

function pbIsBank($name) {
    $n = strtolower($name);
    foreach (['bank','bpi','bdo','metro','union','security','rcbc'] as $k) {
        if (strpos($n, $k) !== false) return true;
    }
    return false;
}

while ($rowPB = $resPB->fetch_assoc()) {
    $pm    = $hasPaymentMethod ? trim($rowPB['payment_method'] ?? 'Cash') : 'Cash';
    if ($pm === '') $pm = 'Cash';
    $total = (float)$rowPB['total'];
    $ref   = $hasReferenceNo ? ($rowPB['reference_no'] ?? '') : '';

    $pbOverallTotal += $total;

    $txn = [
        'id' => $rowPB['id'], 'payment_method' => $pm, 'provider' => '',
        'ref_no' => $ref, 'amount' => $total, 'is_split' => false,
        'split_cash' => 0, 'split_wallet' => 0,
        'items' => json_decode($rowPB['items'] ?? '[]', true) ?: []
    ];

    if (strtolower($pm) === 'cash') {
        $pbCashTotal += $total;
        $pbCashCount++;
    } elseif (strtolower($pm) === 'split') {
        $pbSplitTotal += $total;
        $pbSplitCount++;
        $splitCash     = $hasSplitCash     ? (float)($rowPB['split_cash_amount'] ?? 0) : 0;
        $splitWallet   = $hasSplitWallet   ? (float)($rowPB['split_wallet_amount'] ?? 0) : 0;
        $splitProvider = $hasSplitProvider ? ($rowPB['split_wallet_provider'] ?? 'E-Wallet') : 'E-Wallet';

        // each part of a split counts toward its own payment type
        if ($splitCash > 0) { $pbCashTotal += $splitCash; $pbCashCount++; }
        if ($splitWallet > 0) {
            if (pbIsBank($splitProvider)) { $pbBankTotal += $splitWallet;    $pbBankCount++; }
            else                          { $pbEwalletTotal += $splitWallet; $pbEwalletCount++; }
        }

        $txn['is_split'] = true;
        $txn['provider'] = $splitProvider;
        $txn['split_cash'] = $splitCash;
        $txn['split_wallet'] = $splitWallet;
    } else {
        if (pbIsBank($pm)) { $pbBankTotal += $total;    $pbBankCount++; }
        else               { $pbEwalletTotal += $total; $pbEwalletCount++; }
        $txn['provider'] = $pm;
    }
    $pbTransactions[] = $txn;
    $pbItemsMap[$txn['id']] = $txn['items'];   // used by the "+N more…" popup
}
$pbPaymentCount = count($pbTransactions);

?>

<style>
/* Page-specific styles */
.page-hero{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;flex-wrap:wrap;gap:10px;}
.hero-left h2{font-size:18px;font-weight:800;color:var(--text);}
.hero-left p{font-size:11px;color:var(--text3);margin-top:2px;}
.hero-right{display:flex;align-items:center;gap:8px;}
.cache-pill{display:inline-flex;align-items:center;gap:5px;background:rgba(0,200,83,.08);border:1px solid rgba(0,200,83,.18);border-radius:20px;padding:3px 10px;font-size:10px;color:#4dff88;transition:all .3s;cursor:default;}
.cache-pill.stale{background:rgba(255,204,0,.08);border-color:rgba(255,204,0,.2);color:var(--yellow);}
.cache-pill.syncing{background:rgba(68,136,255,.08);border-color:rgba(68,136,255,.2);color:#88bbff;}
.cache-pill .cp-dot{width:5px;height:5px;border-radius:50%;background:currentColor;display:inline-block;}
.cache-pill.syncing .cp-dot{animation:cpulse .7s infinite;}
@keyframes cpulse{0%,100%{opacity:1}50%{opacity:.25}}
.tab-nav{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;}
.tab-btn{display:flex;align-items:center;gap:7px;padding:9px 18px;border-radius:8px;border:1px solid var(--border);background:var(--card);color:var(--text2);cursor:pointer;font-size:12px;font-weight:600;transition:all .2s;}
.tab-btn:hover{background:var(--card2);border-color:var(--border2);color:var(--text);}
.tab-btn.active{background:linear-gradient(135deg,var(--orange),var(--orange-dk));border-color:var(--orange);color:white;box-shadow:0 4px 16px rgba(255,136,0,.25);}
.tab-btn .tb-count{background:rgba(255,255,255,.18);color:white;border-radius:10px;padding:1px 7px;font-size:10px;font-weight:700;}
.tab-btn:not(.active) .tb-count{background:var(--bg3);color:var(--text3);}
.tb-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;}
.tb-dot.orange{background:var(--orange);box-shadow:0 0 5px var(--orange);}
.tb-dot.red{background:var(--red);box-shadow:0 0 5px var(--red);}
.tb-dot.yellow{background:var(--yellow);box-shadow:0 0 5px var(--yellow);}
.tb-dot.green{background:var(--green);box-shadow:0 0 5px var(--green);}
.tab-panel{display:none;animation:fadein .2s ease;}
.tab-panel.active{display:block;}
@keyframes fadein{from{opacity:0;transform:translateY(6px);}to{opacity:1;transform:none;}}

/* ═══════════════════════════════════════════════════════
   ✅ UNIFIED PANEL & TABLE STYLES (Fixes Sticky Headers)
   ═══════════════════════════════════════════════════════ */
.panel {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 10px;
  margin-bottom: 14px;
  display: block; /* CRITICAL: flex can interfere with sticky in some browsers */
  overflow: visible; /* CRITICAL: hidden clips sticky headers */
}

.panel-header {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: linear-gradient(90deg,var(--card2),var(--card));
  border-radius: 10px 10px 0 0;
}

.panel-title {
  font-size: 12px;
  font-weight: 700;
  color: var(--text);
  display: flex;
  align-items: center;
  gap: 7px;
}

.pt-dot { width: 7px; height: 7px; border-radius: 50%; }
.pt-dot.orange { background: var(--orange); box-shadow: 0 0 5px var(--orange); }
.pt-dot.red { background: var(--red); box-shadow: 0 0 5px var(--red); }
.pt-dot.yellow { background: var(--yellow); box-shadow: 0 0 5px var(--yellow); }
.pt-dot.green { background: var(--green); box-shadow: 0 0 5px var(--green); }

.panel-body { padding: 14px; }
.panel-body.no-pad { padding: 0; }

/* Scroll Wrappers - These handle the internal scrolling */
.tbl-wrap, 
.active-scroll-wrap, 
.pb-scroll-wrap {
  overflow: auto !important;
  max-height: 65vh; /* Controls table height before internal scrolling kicks in */
  -webkit-overflow-scrolling: touch;
  border-radius: 0 0 10px 10px;
}

/* Custom scrollbar for wrappers */
.tbl-wrap::-webkit-scrollbar,
.active-scroll-wrap::-webkit-scrollbar,
.pb-scroll-wrap::-webkit-scrollbar {
  width: 6px;
  height: 3px;
}
.tbl-wrap::-webkit-scrollbar-thumb,
.active-scroll-wrap::-webkit-scrollbar-thumb,
.pb-scroll-wrap::-webkit-scrollbar-thumb {
  background: var(--border2);
  border-radius: 3px;
}

/* Table Base Styles */
.data-tbl {
  width: 100%;
  border-collapse: separate !important; /* CRITICAL for sticky th to work */
  border-spacing: 0;
  min-width: 800px;
}

/* Sticky Header Cells */
.data-tbl thead th {
  position: sticky !important;
  top: 0 !important;
  z-index: 20 !important;
  background: linear-gradient(90deg, var(--orange), var(--orange-dk)) !important;
  color: rgba(255,255,255,.9) !important;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .8px;
  white-space: nowrap;
  padding: 9px 12px;
  text-align: left;
  border-right: 1px solid rgba(255,255,255,.1);
  border-bottom: 2px solid rgba(255,255,255,0.2);
}

/* Clean up top corners to match the panel */
.data-tbl thead th:first-child {
  border-top-left-radius: 10px;
}
.data-tbl thead th:last-child {
  border-top-right-radius: 10px;
  border-right: none;
}

.data-tbl tbody tr {
  border-bottom: 1px solid var(--border);
  transition: background .1s;
}
.data-tbl tbody tr:hover {
  background: rgba(255,255,255,.025);
}
.data-tbl tbody tr:last-child {
  border-bottom: none;
}
.data-tbl tbody td {
  padding: 8px 12px;
  font-size: 11px;
  color: var(--text2);
  vertical-align: top;
}

/* ═══════════════════════════════════════════════════════
   REST OF THE STYLES (Unchanged)
   ═══════════════════════════════════════════════════════ */
.filter-strip{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:12px 14px;margin-bottom:14px;display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;}
.filter-strip label{font-size:10px;color:var(--text3);font-weight:600;display:block;margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px;}
.f-input{background:var(--card2);border:1.5px solid var(--border);color:var(--text);border-radius:5px;padding:6px 10px;font-size:12px;transition:border-color .15s;}
.f-input:focus{outline:none;border-color:var(--orange);background:var(--card);}
.f-input option{background:var(--card2);}
.export-strip{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px;}
.sum-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-bottom:14px;}
.sum-tile{background:var(--card2);border:1px solid var(--border);border-radius:8px;padding:12px 14px;transition:border-color .15s;}
.sum-tile:hover{border-color:var(--orange);}
.st-label{font-size:9px;color:var(--text3);text-transform:uppercase;letter-spacing:1px;margin-bottom:5px;}
.st-val{font-size:18px;font-weight:900;}
.st-val.orange{color:var(--orange-lt);}.st-val.green{color:#4dff88;}.st-val.blue{color:#88bbff;}.st-val.red{color:#ff8888;}.st-val.yellow{color:var(--yellow);}

.td-id{background:rgba(255,136,0,.1);color:var(--orange-lt);border-radius:4px;padding:2px 6px;font-size:10px;font-weight:700;font-family:monospace;}
.td-money{color:#4dff88;font-weight:700;}
.td-paid{color:var(--yellow);font-weight:700;}
.td-change{color:#88bbff;font-weight:600;}
.td-date{color:var(--text3);font-size:10px;}
.td-name{color:var(--text);font-weight:500;}
.td-empty{text-align:center;color:var(--text3);padding:24px!important;}

.pay-badge{display:inline-flex;align-items:center;gap:4px;border-radius:5px;padding:3px 8px;font-size:11px;font-weight:700;white-space:nowrap;user-select:none;}
.pay-badge.clickable{cursor:pointer;transition:filter .15s;}
.pay-badge.clickable:hover{filter:brightness(1.2);}
.pay-badge .pay-ref-chip{font-size:9px;background:rgba(0,0,0,.25);border-radius:3px;padding:1px 4px;margin-left:2px;}

.audit-tag{display:inline-flex;align-items:center;gap:3px;border-radius:4px;padding:2px 7px;font-size:10px;font-weight:700;}
.a-ok{background:rgba(0,200,83,.12);color:#4dff88;border:1px solid rgba(0,200,83,.2);}
.a-voided{background:rgba(255,68,68,.12);color:#ff8888;border:1px solid rgba(255,68,68,.2);}
.a-edited{background:rgba(255,204,0,.12);color:var(--yellow);border:1px solid rgba(255,204,0,.2);}

.items-mini{max-height:130px;overflow-y:auto;}
.items-mini::-webkit-scrollbar{width:2px;}
.items-mini::-webkit-scrollbar-thumb{background:var(--border2);}
.items-tbl{width:100%;border-collapse:collapse;font-size:10px;}
.items-tbl th{background:#1a1a2a;color:var(--text3);padding:2px 5px;font-weight:600;border-bottom:1px solid var(--border);}
.items-tbl td{padding:3px 5px;border-bottom:1px solid rgba(255,255,255,.04);color:var(--text2);}

.badge{display:inline-flex;align-items:center;gap:2px;padding:2px 7px;border-radius:20px;font-size:9px;font-weight:700;letter-spacing:.3px;}
.b-danger{background:rgba(255,68,68,.15);color:#ff8888;border:1px solid rgba(255,68,68,.2);}
.b-warning{background:rgba(255,204,0,.15);color:var(--yellow);border:1px solid rgba(255,204,0,.2);}
.b-success{background:rgba(0,200,83,.15);color:#66dd88;border:1px solid rgba(0,200,83,.2);}
.b-info{background:rgba(68,136,255,.15);color:#88bbff;border:1px solid rgba(68,136,255,.2);}
.b-orange{background:rgba(255,136,0,.15);color:var(--orange-lt);border:1px solid rgba(255,136,0,.2);}

.breakdown-grid{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;}
.bk-card{background:var(--bg3);border:1px solid var(--border);border-radius:7px;padding:9px 12px;min-width:130px;transition:border-color .15s;}
.bk-card:hover{border-color:var(--orange);}
.bk-name{font-size:11px;font-weight:700;color:var(--text);margin-bottom:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:140px;}
.bk-row{display:flex;justify-content:space-between;font-size:10px;margin-bottom:2px;}
.bk-label{color:var(--text3);}
.bk-val{color:var(--orange-lt);font-weight:600;}
.bk-rev{color:#4dff88;font-weight:700;}

.pager{display:flex;gap:4px;margin-top:12px;justify-content:center;}
.pg-btn{background:var(--card2);border:1px solid var(--border);color:var(--text2);border-radius:5px;padding:4px 10px;font-size:11px;text-decoration:none;transition:all .15s;}
.pg-btn:hover{background:var(--orange);border-color:var(--orange);color:white;}
.pg-btn.active{background:linear-gradient(135deg,var(--orange),var(--orange-dk));border-color:var(--orange);color:white;}

.btn{padding:5px 13px;border:none;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px;text-decoration:none;transition:all .15s;white-space:nowrap;}
.btn:hover{filter:brightness(1.1);transform:translateY(-1px);}
.btn-orange{background:linear-gradient(135deg,var(--orange),var(--orange-dk));color:white;}
.btn-red{background:linear-gradient(135deg,var(--red),#aa1111);color:white;}
.btn-dark{background:var(--bg3);border:1px solid var(--border);color:var(--text2);}
.btn-dark:hover{background:var(--border2);color:var(--text);filter:none;transform:none;}
.btn-green{background:linear-gradient(135deg,var(--green),#007a2e);color:white;}
.btn-blue{background:linear-gradient(135deg,var(--blue),#1a4fa0);color:white;}
.btn-yellow{background:linear-gradient(135deg,var(--yellow),#cc9900);color:#111;}
.btn-sm{padding:3px 9px;font-size:10px;}

/* Modal - No border-radius, no backdrop filter, draggable */
.modal-overlay{display:none;position:fixed;inset:0; z-index:9000;align-items:center;justify-content:center;}
.modal-overlay.show{display:flex;}
.modal-box{background:var(--card2);border:1px solid var(--border2);border-radius:0;width:92%;max-width:700px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 70px rgba(0,0,0,.8);cursor:grab;position:relative;}
.modal-box:active{cursor:grabbing;}
.modal-title-bar{background:linear-gradient(90deg,var(--orange),var(--orange-dk));padding:12px 16px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;cursor:grab;}
.modal-title-bar:active{cursor:grabbing;}
.modal-title-bar span{font-weight:700;font-size:13px;color:white;}
.mclose{background:rgba(0,0,0,.2);color:white;border:none;border-radius:0;width:26px;height:26px;font-size:14px;cursor:pointer;font-weight:700;display:flex;align-items:center;justify-content:center;}
.mclose:hover{background:rgba(0,0,0,.5);}
.modal-body{padding:16px;overflow-y:auto;flex:1;}
.modal-foot{padding:10px 16px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:8px;flex-shrink:0;}

.ref-popup-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:9500;align-items:center;justify-content:center;}
.ref-popup-overlay.show{display:flex;}
.ref-popup{background:var(--card2);border:2px solid var(--border2);border-radius:0;padding:22px 26px;min-width:290px;max-width:380px;box-shadow:0 16px 40px rgba(0,0,0,.7);text-align:center;cursor:grab;position:relative;}
.ref-popup:active{cursor:grabbing;}
.rp-icon{font-size:34px;margin-bottom:6px;}
.rp-label{font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:1px;margin-bottom:4px;}
.rp-name{font-size:20px;font-weight:900;color:var(--text);margin-bottom:14px;}
.rp-ref-label{font-size:10px;color:var(--text3);margin-bottom:5px;}
.rp-ref{font-size:16px;font-weight:700;color:var(--yellow);background:var(--bg3);border-radius:0;padding:8px 16px;letter-spacing:1.5px;display:inline-block;border:1px solid var(--border2);}
.rp-actions{display:flex;gap:8px;justify-content:center;margin-top:14px;}

/* Custom Alert Modal Styles */
.custom-alert-box { max-width: 400px !important; text-align: center; }
.custom-alert-box .modal-body { padding: 24px 20px 16px; }
.custom-alert-icon { font-size: 48px; margin-bottom: 12px; line-height: 1; }
.custom-alert-title { font-size: 16px; font-weight: 700; color: var(--text); margin-bottom: 8px; }
.custom-alert-text { font-size: 13px; color: var(--text2); line-height: 1.5; margin: 0; }
.custom-alert-foot { justify-content: center !important; padding: 0 20px 20px !important; }

.pay-ref-under {
    margin-top: 3px;
    font-family: ui-monospace, "Consolas", monospace;
    font-size: 9.5px;
    font-weight: 600;
    color: var(--yellow);
    background: rgba(255, 204, 0, 0.08);
    border: 1px solid rgba(255, 204, 0, 0.22);
    border-radius: 4px;
    padding: 2px 6px;
    letter-spacing: 0.3px;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 140px;
    display: inline-block;
    transition: background 0.15s, border-color 0.15s;
}
.pay-ref-under:hover {
    background: rgba(255, 204, 0, 0.16);
    border-color: rgba(255, 204, 0, 0.45);
}

/* Tab visibility fix */
.tab-panel { display: none !important; }
.tab-panel.active { display: block !important; }
</style>
<!-- MAIN -->
<div class="main" id="mainContent">

  <div class="page-hero">
    <div class="hero-left">
      <h2>📋 Transaction Records</h2>
      <p>Browse, filter, and manage all transaction data — including payment methods and e-wallet references.</p>
    </div>
    <div class="hero-right">
      <!-- Cache status indicator -->
      <span class="cache-pill" id="cachePill" title="In-memory transaction cache status">
        <span class="cp-dot"></span>
        <span id="cacheLabel">Loading…</span>
      </span>
    </div>
  </div>
  <!-- TABS -->
  <div class="tab-nav">
    <button class="tab-btn active" onclick="switchTab('active',this)">
      <div class="tb-dot orange"></div> Active Transaction
      <span class="tb-count"><?= number_format($totalRows) ?></span>
    </button>
    <button class="tab-btn" onclick="switchTab('voided',this)">
      <div class="tb-dot red"></div> Voided Transaction
      <span class="tb-count"><?= number_format($voidedTotal) ?></span>
    </button>
    <button class="tab-btn" onclick="switchTab('edited',this)">
      <div class="tb-dot yellow"></div> Edited Transaction
      <span class="tb-count"><?= number_format($editedTotal) ?></span>
    </button>
    <button class="tab-btn" onclick="switchTab('breakdown',this)">
      <div class="tb-dot orange"></div> Product Breakdown
      <span class="tb-count"><?= count($productTotals) ?></span>
    </button>
    <button class="tab-btn" onclick="switchTab('payment_breakdown',this)">
      <div class="tb-dot green"></div> Payment Breakdown
    </button>
  </div>

  <!-- ══ TAB: ACTIVE ══════════════════════════════════════════════════════ -->
  <div class="tab-panel active" id="tab-active">
    <form method="get">
      <div class="filter-strip">
        <div><label>Date</label><input type="date" name="date" class="f-input" value="<?= htmlspecialchars($_GET['date']??'') ?>"></div>
        <div>
          <label>Month</label>
          <select name="month" class="f-input">
            <option value="">All Months</option>
            <?php $months=['January','February','March','April','May','June','July','August','September','October','November','December'];
            foreach($months as $i=>$m){ $n=$i+1; $sel=($_GET['month']??'')==$n?'selected':''; echo "<option value='$n' $sel>$m</option>"; } ?>
          </select>
        </div>
        <div>
          <label>Year</label>
          <select name="year" class="f-input">
            <option value="">All Years</option>
            <?php for($y=date('Y');$y>=2020;$y--){ $sel=($_GET['year']??'')==$y?'selected':''; echo "<option value='$y' $sel>$y</option>"; } ?>
          </select>
        </div>
        <div><label>Transaction #</label><input type="text" name="trans_id" class="f-input" placeholder="Search by ID..." value="<?= htmlspecialchars($_GET['trans_id']??'') ?>"></div>
        <button type="submit" class="btn btn-orange">🔍 Filter</button>
        <a href="record.php" class="btn btn-dark">✕ Clear</a>
      </div>
    </form>

    <div class="export-strip">
      <!-- Export Filtered (Excel) -->
      <form method="post" action="" style="display:inline;">
        <input type="hidden" name="date"     value="<?= htmlspecialchars($_GET['date'] ?? '') ?>">
        <input type="hidden" name="month"    value="<?= htmlspecialchars($_GET['month'] ?? '') ?>">
        <input type="hidden" name="year"     value="<?= htmlspecialchars($_GET['year'] ?? '') ?>">
        <input type="hidden" name="trans_id" value="<?= htmlspecialchars($_GET['trans_id'] ?? '') ?>">
        <button type="submit" name="export" value="filtered" class="btn btn-green">
          <span>📊</span> Export Filtered (Excel)
        </button>
      </form>
      
      <!-- Export All (Excel) -->
      <form method="post" action="" style="display:inline;">
        <button type="submit" name="export" value="all" class="btn btn-blue">
          <span>📊</span> Export All (Excel)
        </button>
      </form>

      <?php
      // Export Filtered (PDF)
      $pdfFilteredUrl = '?export=pdf';
      if (!empty($_GET['date']))     $pdfFilteredUrl .= '&date=' . urlencode($_GET['date']);
      if (!empty($_GET['month']))    $pdfFilteredUrl .= '&month=' . urlencode($_GET['month']);
      if (!empty($_GET['year']))     $pdfFilteredUrl .= '&year=' . urlencode($_GET['year']);
      if (!empty($_GET['trans_id'])) $pdfFilteredUrl .= '&trans_id=' . urlencode($_GET['trans_id']);
      ?>
      <a href="<?= $pdfFilteredUrl ?>" class="btn btn-red">
        <span>📄</span> Export Filtered (PDF)
      </a>
      
      <!-- Export All (PDF) -->
      <a href="?export=pdf_all" class="btn btn-yellow">
        <span>📄</span> Export All (PDF)
      </a>
    </div>

    <div class="sum-grid">
      <div class="sum-tile">
  <div class="st-label">Total Capital</div>
  <div class="st-val blue">₱<?= number_format($totalCapital, 2) ?></div>
</div>
<div class="sum-tile" style="border-color: var(--green);">
  <div class="st-label">Total Profit</div>
  <div class="st-val green" style="font-size:22px;">₱<?= number_format($totalProfit, 2) ?></div>
</div>
      <div class="sum-tile"><div class="st-label">Total Sales</div><div class="st-val green">₱<?= number_format($totalSales,2) ?></div></div>
      <div class="sum-tile"><div class="st-label">Total Paid</div><div class="st-val yellow">₱<?= number_format($totalPaid,2) ?></div></div>
      <div class="sum-tile"><div class="st-label">Total Change</div><div class="st-val blue">₱<?= number_format($totalChange,2) ?></div></div>
      <div class="sum-tile"><div class="st-label">Pieces Sold</div><div class="st-val orange"><?= $totalPiecesSold ?> pcs</div></div>
      <?php if($totalKgSold>0): ?><div class="sum-tile"><div class="st-label">KG Sold</div><div class="st-val orange"><?= rtrim(rtrim(number_format($totalKgSold,3),'0'),'.') ?> kg</div></div><?php endif; ?>
      <div class="sum-tile"><div class="st-label">Transactions</div><div class="st-val orange"><?= number_format($totalRows) ?></div></div>
      <div class="sum-tile"><div class="st-label">💵 Cash</div><div class="st-val green"><?= $cashCount ?></div></div>
      <div class="sum-tile"><div class="st-label">📱 E-Wallet</div><div class="st-val blue"><?= $ewalletCount ?></div></div>
      <?php foreach($ewalletBreakdown as $ep=>$ec): ?>
      <div class="sum-tile"><div class="st-label"><?= htmlspecialchars(strtoupper($ep)) ?></div><div class="st-val blue"><?= $ec ?></div></div>
      <?php endforeach; ?>
    </div>
<div class="panel">
  <div class="panel-header">
    <div class="panel-title"><div class="pt-dot orange"></div>All Transactions (excl. voided)</div>
    <span style="font-size:10px;color:var(--text3);">
      <?= number_format($totalRows) ?> record<?= $totalRows==1?'':'s' ?>
    </span>
  </div>
  <div class="panel-body no-pad">
    <div class="active-scroll-wrap">
      <table class="data-tbl active-sticky-head">
        <thead><tr><th>Trans #</th><th>Cashier</th><th>Date</th><th>Time</th><th>Capital</th><th>Profit</th><th>Payment</th><th>Total</th><th>Paid</th><th>Change</th><th>Items</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php $result->data_seek(0); while($row=$result->fetch_assoc()):
            $pm    = $hasPaymentMethod ? ($row['payment_method'] ?? 'Cash') : 'Cash';
            $refNo = $hasReferenceNo   ? ($row['reference_no']   ?? '')      : '';
            if(!$pm) $pm='Cash';          
            $profit = txnFinancials($row['items'] ?? '[]');
            $splitCash = $hasSplitCash ? (float)($row['split_cash_amount'] ?? 0) : 0;
            $splitWallet = $hasSplitWallet ? (float)($row['split_wallet_amount'] ?? 0) : 0;
            $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? '') : '';              
            $pmMeta   = getPaymentMeta($pm, $ewalletMeta);               
            
            $tablePmLabel = $pmMeta['label'];
            if (strtolower($pm) === 'split' && $splitCash > 0 && $splitWallet > 0) {
                $tablePmLabel .= " (₱" . number_format($splitCash, 2) . " + " . ($splitProvider ?: 'Wallet') . " ₱" . number_format($splitWallet, 2) . ")";
            }
            $hasRef   = ($pmMeta['type']==='ewallet' || $pmMeta['type']==='split') && !empty($refNo);
            $wasEdited = !empty($row['edited_by']);
          ?>
          <tr>
            <td><span class="td-id"><?= $row['id'] ?></span></td>
            <td><span class="td-name"><?= htmlspecialchars($row['cashier_name']) ?></span></td>
            <td><span class="td-date"><?= date('M j, Y',strtotime($row['date'])) ?></span></td>
            <td><span class="td-date"><?= date('g:i A',strtotime($row['time'])) ?></span></td>
           <td>
    <?php if ($profit['has_cogs']): ?>
        <span style="color:#88bbff;font-weight:700;">₱<?= number_format($profit['capital'], 2) ?></span>
    <?php else: ?>
        <span style="color:var(--text3);" title="No cost (COGS) data recorded for this transaction">—</span>
    <?php endif; ?>
</td>
<td>
    <?php if ($profit['has_cogs']): ?>
        <span style="color:#4dff88;font-weight:700;">₱<?= number_format($profit['profit'], 2) ?></span>
    <?php else: ?>
        <span style="color:var(--text3);" title="Profit unavailable — no COGS data on this transaction">—</span>
    <?php endif; ?>
</td>
              <td>
  <span class="pay-badge <?= $hasRef?'clickable':'' ?>"
        style="background:<?= $pmMeta['color'] ?>;color:white;"
        data-txn-id="<?= $row['id'] ?>" data-src="active"
        <?= $hasRef?'onclick="showRefFromCache(this)"':'' ?>
        title="<?= $hasRef?'Click to view reference':'Payment: '.htmlspecialchars($tablePmLabel) ?>">
    <?= $pmMeta['icon'] ?> <?= htmlspecialchars($tablePmLabel) ?>
    <?php if($hasRef): ?><span class="pay-ref-chip">Ref #</span><?php endif; ?>
  </span>
  <?php if($hasRef): ?>
    <div class="pay-ref-under"
         data-txn-id="<?= $row['id'] ?>" data-src="active"
         onclick="showRefFromCache(this)"
         title="Click to copy / view reference">
      <?= htmlspecialchars($refNo) ?>
    </div>
  <?php endif; ?>
</td>
                <td><span class="td-money">₱<?= number_format($row['total'],2) ?></span></td>
                <td><span class="td-paid">₱<?= number_format($row['paid'],2) ?></span></td>
                <td><span class="td-change">₱<?= number_format($row['change_due'],2) ?></span></td>
                <td>
                  <?php $its=json_decode($row['items'],true); if(is_array($its)): ?>
                  <div class="items-mini"><table class="items-tbl">
                    <tr><th>Item</th><th>Qty</th><th>Price</th><th>Sub</th></tr>
                    <?php foreach($its as $it):
                      $qty=(float)($it['qty']??0);$pr=(float)($it['price']??0);$st=$it['status']??'';
                    ?>
                    <tr>
                      <td><?= htmlspecialchars($it['name']??'') ?></td>
                      <td style="text-align:center;"><?= $st==='voided'?'<del>'.number_format($qty,2).'</del>':number_format($qty,2) ?> <?= htmlspecialchars($it['unit']??'') ?></td>
                      <td style="text-align:right;"><?= $st==='voided'?'<del>₱'.number_format($pr,2).'</del>':'₱'.number_format($pr,2) ?></td>
                      <td style="text-align:right;"><?= $st==='voided'?'<del>₱0.00</del>':'₱'.number_format($qty*$pr,2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                  </table></div>
                  <?php else: ?><span style="color:var(--text3);font-size:10px;">No items</span><?php endif; ?>
                </td>
                <td>
                  <?php if($wasEdited): ?>
                    <span class="audit-tag a-edited">✏ Edited</span>
                    <div style="color:var(--text3);font-size:10px;margin-top:3px;">
                      By <?= htmlspecialchars($row['edited_by']) ?><br>
                      <?= !empty($row['edited_at'])?date('M j g:i A',strtotime($row['edited_at'])):'' ?>
                    </div>
                  <?php else: ?>
                    <span class="audit-tag a-ok">✅ OK</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap;">
                  <a href="reprint.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-blue btn-sm">🖨 Print</a>
                  <?php if($row['status']!=='voided'): ?>
                  <button class="btn btn-orange btn-sm view-items-btn" data-txn-id="<?= $row['id'] ?>" data-src="active">🔍 View</button>
                  <a href="void_transaction.php?id=<?= $row['id'] ?>" class="btn btn-red btn-sm" onclick="return confirmVoid(event)">🗑 Void</a>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endwhile; ?>
              <?php if($totalRows===0): ?><tr><td colspan="13" class="td-empty">No transactions found.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <!-- pagination removed -->
      </div>
    </div>
 </div>
  <!-- ══ TAB: VOIDED ══════════════════════════════════════════════════════ -->
  <div class="tab-panel" id="tab-voided">
    <div class="sum-grid">
      <div class="sum-tile"><div class="st-label">Voided Count</div><div class="st-val red"><?= $voidedStats['cnt'] ?></div></div>
      <div class="sum-tile"><div class="st-label">Total Voided Amount</div><div class="st-val red">₱<?= number_format($voidedStats['tot'],2) ?></div></div>
      <div class="sum-tile"><div class="st-label">Avg Voided</div><div class="st-val yellow">₱<?= $voidedStats['cnt']>0?number_format($voidedStats['tot']/$voidedStats['cnt'],2):'0.00' ?></div></div>
    </div>
    <div class="filter-strip">
      <div><label>Search</label><input type="text" id="voidedSearch" class="f-input" placeholder="Search voided…" style="width:220px;"></div>
      <div>
        <label>Time Period</label>
        <select id="voidedTimeFlt" class="f-input">
          <option value="all">All Time</option>
          <option value="today">Today</option>
          <option value="week">This Week</option>
          <option value="month">This Month</option>
          <option value="year">This Year</option>
        </select>
      </div>
    </div>
    <div class="panel">
      <div class="panel-header">
        <div class="panel-title"><div class="pt-dot red"></div>Voided Transactions</div>
        <span style="font-size:10px;color:var(--text3);">Page <?= $vpg ?> of <?= max(1,$voidedPages) ?></span>
      </div>
      <div class="panel-body no-pad">
        <div class="tbl-wrap">
          <table class="data-tbl" id="voidedTbl">
            <thead><tr><th>Trans #</th><th>Cashier</th><th>Date</th><th>Payment</th><th>Amount</th><th>Voided By</th><th>Voided At</th><th>Reason</th><th>Actions</th></tr></thead>
            <tbody>
              <?php $voidedResult->data_seek(0); while($v=$voidedResult->fetch_assoc()):
                $vpm   = $hasPaymentMethod ? ($v['payment_method'] ?? 'Cash') : 'Cash';
                $vref  = $hasReferenceNo   ? ($v['reference_no']   ?? '')      : '';
                if(!$vpm) $vpm='Cash';
                
                $vSplitCash = $hasSplitCash ? (float)($v['split_cash_amount'] ?? 0) : 0;
                $vSplitWallet = $hasSplitWallet ? (float)($v['split_wallet_amount'] ?? 0) : 0;
                $vSplitProvider = $hasSplitProvider ? ($v['split_wallet_provider'] ?? '') : '';
                $vpmMeta  = getPaymentMeta($vpm, $ewalletMeta);
                $vTablePmLabel = $vpmMeta['label'];
                if (strtolower($vpm) === 'split' && $vSplitCash > 0 && $vSplitWallet > 0) {
                    $vTablePmLabel .= " (₱" . number_format($vSplitCash, 2) . " + " . ($vSplitProvider ?: 'Wallet') . " ₱" . number_format($vSplitWallet, 2) . ")";
                }
                $vHasRef  = ($vpmMeta['type']==='ewallet' || $vpmMeta['type']==='split') && !empty($vref);
              ?>
              <tr data-voided-at="<?= $v['voided_at']??'' ?>">
                <td><span class="td-id"><?= $v['id'] ?></span></td>
                <td class="td-name"><?= htmlspecialchars($v['cashier_name']) ?></td>
                <td><span class="td-date"><?= date('M j, Y',strtotime($v['date'])) ?></span></td>
                <td>
                  <span class="pay-badge <?= $vHasRef?'clickable':'' ?>"
                        style="background:<?= $vpmMeta['color'] ?>;color:white;"
                        data-txn-id="<?= $v['id'] ?>" data-src="voided"
                        <?= $vHasRef?'onclick="showRefFromCache(this)"':'' ?>
                        title="<?= $vHasRef?'Click to view reference':'Payment' ?>">
                    <?= $vpmMeta['icon'] ?> <?= htmlspecialchars($vTablePmLabel) ?>
                    <?php if($vHasRef): ?><span class="pay-ref-chip">Ref #</span><?php endif; ?>
                  </span>
                </td>
                <td><span class="td-money" style="color:#ff8888;">₱<?= number_format($v['total'],2) ?></span></td>
                <td style="color:var(--text2);"><?= htmlspecialchars($v['voided_by']??'') ?></td>
                <td><span class="td-date"><?= !empty($v['voided_at'])?date('M j, Y g:i A',strtotime($v['voided_at'])):'' ?></span></td>
                <td style="color:var(--text3);font-size:10px;max-width:150px;">
                  <?php $vr=trim($v['void_reason']??''); echo $vr?htmlspecialchars(mb_substr($vr,0,55).(mb_strlen($vr)>55?'…':'')):'<span style="color:var(--text3);">—</span>'; ?>
                </td>
                <td style="white-space:nowrap;">
                  <button class="btn btn-blue btn-sm view-items-btn" data-txn-id="<?= $v['id'] ?>" data-src="voided">🔍 View</button>
                  <button class="btn btn-red btn-sm delete-voided-btn" data-id="<?= $v['id'] ?>">🗑 Delete</button>
                </td>
              </tr>
              <?php endwhile; ?>
              <?php if($voidedTotal===0): ?><tr><td colspan="9" class="td-empty">No voided transactions.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if($voidedPages>1): ?>
        <div class="pager" style="padding:12px;">
          <?php if($vpg>1) echo '<a class="pg-btn" href="?voided_page='.($vpg-1).'">‹</a>';
          for($i=max(1,$vpg-2);$i<=min($voidedPages,$vpg+2);$i++) echo '<a class="pg-btn'.($i==$vpg?' active':'').'" href="?voided_page='.$i.'">'.$i.'</a>';
          if($vpg<$voidedPages) echo '<a class="pg-btn" href="?voided_page='.($vpg+1).'">›</a>'; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ══ TAB: EDITED ══════════════════════════════════════════════════════ -->
  <div class="tab-panel" id="tab-edited">
    <div class="sum-grid">
      <div class="sum-tile"><div class="st-label">Edited Records</div><div class="st-val yellow"><?= $editedTotal ?></div></div>
    </div>
    <div class="panel">
      <div class="panel-header">
        <div class="panel-title"><div class="pt-dot yellow"></div>Edited Transactions</div>
        <span style="font-size:10px;color:var(--text3);">Page <?= $epg ?> of <?= max(1,$editedPages) ?></span>
      </div>
      <div class="panel-body no-pad">
        <div class="tbl-wrap">
          <table class="data-tbl">
            <thead><tr><th>Trans #</th><th>Cashier</th><th>Date</th><th>Payment</th><th>Amount</th><th>Edited By</th><th>Edited At</th><th>Remarks</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if($editedResult && $editedTotal>0): $editedResult->data_seek(0); while($ed=$editedResult->fetch_assoc()):
                $epm   = $hasPaymentMethod ? ($ed['payment_method'] ?? 'Cash') : 'Cash';
                $eref  = $hasReferenceNo   ? ($ed['reference_no']   ?? '')      : '';
                if(!$epm) $epm='Cash';
                $eSplitCash = $hasSplitCash ? (float)($ed['split_cash_amount'] ?? 0) : 0;
                $eSplitWallet = $hasSplitWallet ? (float)($ed['split_wallet_amount'] ?? 0) : 0;
                $eSplitProvider = $hasSplitProvider ? ($ed['split_wallet_provider'] ?? '') : '';
                $epmMeta = getPaymentMeta($epm, $ewalletMeta);
                $eTablePmLabel = $epmMeta['label'];
                if (strtolower($epm) === 'split' && $eSplitCash > 0 && $eSplitWallet > 0) {
                    $eTablePmLabel .= " (₱" . number_format($eSplitCash, 2) . " + " . ($eSplitProvider ?: 'Wallet') . " ₱" . number_format($eSplitWallet, 2) . ")";
                }
                $eHasRef = ($epmMeta['type']==='ewallet' || $epmMeta['type']==='split') && !empty($eref);
              ?>
              <tr>
                <td><span class="td-id"><?= $ed['id'] ?></span></td>
                <td class="td-name"><?= htmlspecialchars($ed['cashier_name']) ?></td>
                <td><span class="td-date"><?= date('M j, Y',strtotime($ed['date'])) ?></span></td>
                <td>
                  <span class="pay-badge <?= $eHasRef?'clickable':'' ?>"
                        style="background:<?= $epmMeta['color'] ?>;color:white;"
                        data-txn-id="<?= $ed['id'] ?>" data-src="edited"
                        <?= $eHasRef?'onclick="showRefFromCache(this)"':'' ?>
                        title="<?= $eHasRef?'Click to view reference':'Payment' ?>">
                    <?= $epmMeta['icon'] ?> <?= htmlspecialchars($eTablePmLabel) ?>
                    <?php if($eHasRef): ?><span class="pay-ref-chip">Ref #</span><?php endif; ?>
                  </span>
                </td>
                <td><span class="td-money">₱<?= number_format($ed['total'],2) ?></span></td>
                <td style="color:var(--text2);"><?= htmlspecialchars($ed['edited_by']??'') ?></td>
                <td><span class="td-date"><?= !empty($ed['edited_at'])?date('M j, Y g:i A',strtotime($ed['edited_at'])):'' ?></span></td>
                <td style="color:var(--text3);font-size:10px;max-width:150px;">
                  <?php $er=trim($ed['edit_remarks']??''); echo $er?htmlspecialchars(mb_substr($er,0,55).(mb_strlen($er)>55?'…':'')):'<span style="color:var(--text3);">—</span>'; ?>
                </td>
                <td>
                  <button class="btn btn-blue btn-sm view-items-btn" data-txn-id="<?= $ed['id'] ?>" data-src="edited">🔍 View</button>
                </td>
              </tr>
              <?php endwhile; else: ?>
              <tr><td colspan="9" class="td-empty">No edited transactions found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if($editedPages>1): ?>
        <div class="pager" style="padding:12px;">
          <?php if($epg>1) echo '<a class="pg-btn" href="?edited_page='.($epg-1).'">‹</a>';
          for($i=max(1,$epg-2);$i<=min($editedPages,$epg+2);$i++) echo '<a class="pg-btn'.($i==$epg?' active':'').'" href="?edited_page='.$i.'">'.$i.'</a>';
          if($epg<$editedPages) echo '<a class="pg-btn" href="?edited_page='.($epg+1).'">›</a>'; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ══ TAB: PRODUCT BREAKDOWN ══════════════════════════════════════════════════ -->
  <div class="tab-panel" id="tab-breakdown">
    <div class="sum-grid">
      <div class="sum-tile"><div class="st-label">Unique Products</div><div class="st-val orange"><?= count($productTotals) ?></div></div>
      <div class="sum-tile"><div class="st-label">Total Revenue</div><div class="st-val green">₱<?= number_format(array_sum(array_column($productTotals,'revenue')),2) ?></div></div>
      <div class="sum-tile"><div class="st-label">Pieces Sold</div><div class="st-val orange"><?= $totalPiecesSold ?> pcs</div></div>
      <?php if($totalKgSold>0): ?><div class="sum-tile"><div class="st-label">KG Sold</div><div class="st-val orange"><?= rtrim(rtrim(number_format($totalKgSold,3),'0'),'.') ?> kg</div></div><?php endif; ?>
    </div>
    <div class="panel">
      <div class="panel-header">
        <div class="panel-title"><div class="pt-dot orange"></div>Product Sales Breakdown</div>
        <span style="font-size:10px;color:var(--text3);">Sorted by highest revenue</span>
      </div>
      <div class="panel-body no-pad">
        <div class="tbl-wrap">
          <table class="data-tbl">
           <thead>
  <tr>
    <th>Product</th><th>Unit</th><th>Qty Sold</th>
    <th>Revenue</th><th>Capital</th><th>Profit</th><th>Share %</th>
  </tr>
</thead>
<tbody>
<?php $grandRev = array_sum(array_column($productTotals, 'revenue'));
      $grandProfit = array_sum(array_column($productTotals, 'profit'));
      foreach($productTotals as $pn => $pt):
    $ud  = ($pt['unit']==='kg') ? 'kg' : 'pc';
    $pname = $pt['name'] ?? $pn;
        $qd = ($pt['unit']==='kg')
            ? (($pt['quantity']==floor($pt['quantity']))?(int)$pt['quantity']:rtrim(rtrim(number_format($pt['quantity'],3),'0'),'.'))
            : (int)$pt['quantity'];
        $share = $grandRev > 0 ? round(($pt['revenue'] / $grandRev) * 100, 1) : 0;
?>
<tr>
  <td class="td-name"><?= htmlspecialchars($pname) ?></td>
  <td><span class="badge b-orange"><?= $ud ?></span></td>
  <td><span style="color:var(--orange-lt);font-weight:700;"><?= $qd ?></span></td>
  <td><span class="td-money">₱<?= number_format($pt['revenue'], 2) ?></span></td>
  <td>
  <?php if (!empty($pt['cost_rows'])): ?>
    <span style="color:#88bbff;font-weight:700;">₱<?= number_format($pt['capital'], 2) ?></span>
  <?php else: ?>
    <span style="color:var(--text3);" title="No COGS data">—</span>
  <?php endif; ?>
</td>
<td>
  <?php if (!empty($pt['cost_rows'])): ?>
    <span style="color:#4dff88;font-weight:700;">₱<?= number_format($pt['profit'], 2) ?></span>
  <?php else: ?>
    <span style="color:var(--text3);" title="Profit unavailable — no COGS data">—</span>
  <?php endif; ?>
</td>
  <td>
    <div style="display:flex;align-items:center;gap:8px;">
      <div style="flex:1;height:5px;background:var(--border);border-radius:3px;overflow:hidden;">
        <div style="height:100%;width:<?= max(2,$share) ?>%;background:linear-gradient(90deg,var(--orange),var(--orange-lt));border-radius:3px;"></div>
      </div>
      <span style="font-size:10px;color:var(--text3);min-width:32px;"><?= $share ?>%</span>
    </div>
  </td>
</tr>
<?php endforeach; ?>
<?php if(empty($productTotals)): ?><tr><td colspan="7" class="td-empty">No product data.</td></tr><?php endif; ?>
</tbody>
<?php
  // Only sum capital/profit over products that actually have cost data
  $grandCapital = 0;
  $grandProfit  = 0;
  foreach ($productTotals as $pt) {
      if (!empty($pt['cost_rows'])) {
          $grandCapital += $pt['capital'];
          $grandProfit  += $pt['profit'];
      }
  }
?>
<tfoot>
<tr style="background:var(--bg3);font-weight:700;">
  <td colspan="3" style="text-align:right;padding:8px 12px;">TOTALS:</td>
  <td style="text-align:right;color:#4dff88;padding:8px 12px;">₱<?= number_format($grandRev, 2) ?></td>
  <td style="text-align:right;color:#88bbff;padding:8px 12px;">₱<?= number_format($grandCapital, 2) ?></td>
  <td style="text-align:right;color:#4dff88;padding:8px 12px;">₱<?= number_format($grandProfit, 2) ?></td>
  <td></td>
</tr>
</tfoot>
</table>
        </div>
        <?php if(!empty($productTotals)): ?>
        <div style="padding:14px;border-top:1px solid var(--border);">
          <div style="font-size:10px;color:var(--text3);margin-bottom:10px;text-transform:uppercase;letter-spacing:1px;">Card View</div>
          <div class="breakdown-grid">
            <?php foreach($productTotals as $pn=>$pt):
                $pname = $pt['name'] ?? $pn;
              $ud=($pt['unit']==='kg')?'kg':'pc';
              $qd=($pt['unit']==='kg')?(($pt['quantity']==floor($pt['quantity']))?(int)$pt['quantity']:rtrim(rtrim(number_format($pt['quantity'],3),'0'),'.')):((int)$pt['quantity']);
            ?>
            <div class="bk-card">
<div class="bk-name" title="<?= htmlspecialchars($pname) ?>"><?= htmlspecialchars($pname) ?></div>
  <div class="bk-row"><span class="bk-label">Qty:</span><span class="bk-val"><?= $qd ?> <?= $ud ?></span></div>
  <div class="bk-row"><span class="bk-label">Sales:</span><span class="bk-rev">₱<?= number_format($pt['revenue'], 2) ?></span></div>
 <div class="bk-row"><span class="bk-label">Capital:</span>
  <?php if (!empty($pt['cost_rows'])): ?>
    <span style="color:#88bbff;">₱<?= number_format($pt['capital'], 2) ?></span>
  <?php else: ?>
    <span style="color:var(--text3);">—</span>
  <?php endif; ?>
</div>
<div class="bk-row"><span class="bk-label">Profit:</span>
  <?php if (!empty($pt['cost_rows'])): ?>
    <span style="color:#4dff88;font-weight:700;">₱<?= number_format($pt['profit'], 2) ?></span>
  <?php else: ?>
    <span style="color:var(--text3);">—</span>
  <?php endif; ?>
</div>
</div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ══ TAB: PAYMENT BREAKDOWN ══════════════════════════════════════════════════ -->
  <div class="tab-panel" id="tab-payment_breakdown">
    <form method="get" class="filter-strip">
      <input type="hidden" name="tab" value="payment_breakdown">
      <div><label>Date</label><input type="date" name="pb_date" class="f-input" value="<?= htmlspecialchars($pbDate) ?>"></div>
      <div>
        <label>Month</label>
        <select name="pb_month" class="f-input">
          <option value="">All Months</option>
          <?php $months=['January','February','March','April','May','June','July','August','September','October','November','December'];
          foreach($months as $i=>$m){ $n=$i+1; $sel=($pbMonth==$n)?'selected':''; echo "<option value='$n' $sel>$m</option>"; } ?>
        </select>
      </div>
      <div>
        <label>Year</label>
        <select name="pb_year" class="f-input">
          <option value="">All Years</option>
          <?php for($y=date('Y');$y>=2020;$y--){ $sel=($pbYear==$y)?'selected':''; echo "<option value='$y' $sel>$y</option>"; } ?>
        </select>
      </div>
      <button type="submit" class="btn btn-orange">🔍 Filter</button>
      <a href="record.php?tab=payment_breakdown" class="btn btn-dark">✕ Clear</a>
    </form>

    <div class="export-strip">
      <form method="post" action="" style="display:inline;">
        <input type="hidden" name="export_breakdown" value="excel">
        <input type="hidden" name="pb_date" value="<?= htmlspecialchars($pbDate) ?>">
        <input type="hidden" name="pb_month" value="<?= htmlspecialchars($pbMonth) ?>">
        <input type="hidden" name="pb_year" value="<?= htmlspecialchars($pbYear) ?>">
        <button type="submit" class="btn btn-green">📊 Export Breakdown (Excel)</button>
      </form>
      <?php
      $pbPdfUrl = '?export_breakdown=pdf';
      if (!empty($pbDate)) $pbPdfUrl .= '&pb_date=' . urlencode($pbDate);
      if (!empty($pbMonth)) $pbPdfUrl .= '&pb_month=' . urlencode($pbMonth);
      if (!empty($pbYear)) $pbPdfUrl .= '&pb_year=' . urlencode($pbYear);
      ?>
      <a href="<?= $pbPdfUrl ?>" class="btn btn-red">📄 Export Breakdown (PDF)</a>
    </div>

    <div class="sum-grid">
      <div class="sum-tile"><div class="st-label">💵 Cash Total</div><div class="st-val green">₱<?= number_format($pbCashTotal, 2) ?></div></div>
      <div class="sum-tile"><div class="st-label">📱 E-Wallet Total</div><div class="st-val blue">₱<?= number_format($pbEwalletTotal, 2) ?></div></div>
      <div class="sum-tile"><div class="st-label">🏦 Bank Total</div><div class="st-val yellow">₱<?= number_format($pbBankTotal, 2) ?></div></div>
      <div class="sum-tile"><div class="st-label">🔀 Split Total</div><div class="st-val orange">₱<?= number_format($pbSplitTotal, 2) ?></div></div>
      <div class="sum-tile" style="border-color: var(--orange);"><div class="st-label">💰 OVERALL TOTAL</div><div class="st-val" style="color: var(--orange);">₱<?= number_format($pbOverallTotal, 2) ?></div></div>
    </div>

    <div class="panel">
  <div class="panel-header">
    <div class="panel-title"><div class="pt-dot green"></div>Payment Details</div>
  </div>
  <div class="panel-body no-pad">
    <!-- Scrollable body with sticky header -->
    <div class="pb-scroll-wrap">
      <table class="data-tbl pb-sticky-head">
        <thead>
          <tr>
            <th>Trans # and Item</th>
            <th>Payment Type</th>
            <th>Provider</th>
            <th>Ref. No.</th>
            <th style="text-align:right;">Amount</th>
          </tr>
        </thead>
            <tbody>
              <?php if (empty($pbTransactions)): ?>
                <tr><td colspan="5" class="td-empty">No transactions found for this filter.</td></tr>
              <?php else: ?>
                <?php foreach ($pbTransactions as $pbTxn): 
                  $meta = getPaymentMeta($pbTxn['payment_method'], $ewalletMeta);
                  $displayType = $meta['label'];
                  $displayProvider = $pbTxn['provider'] ?: 'N/A';
                  $displayRef = $pbTxn['ref_no'] ?: '—';
                  
                  if ($pbTxn['is_split']) {
                      $displayType = 'Split Payment';
                      $displayProvider = $pbTxn['provider'] . ' (Split)';
                  }
                ?>
                <tr>
                  <td style="min-width:180px;">
  <span class="td-id">#<?= $pbTxn['id'] ?></span>
  <?php if (!empty($pbTxn['items'])): ?>
    <div style="margin-top:4px; font-size:9.5px; line-height:1.35; color:var(--text3);">
      <?php
        // Show up to 3 items, then "+N more"
        $shown = 0;
        $maxShown = 3;
        $itemCount = count($pbTxn['items']);
        foreach ($pbTxn['items'] as $it):
          if ($shown >= $maxShown) break;
          $iname = htmlspecialchars($it['name'] ?? 'Item');
          $iqty  = (float)($it['qty'] ?? 0);
          $iunit = htmlspecialchars($it['unit'] ?? ($it['measurement_type'] === 'kg' ? 'kg' : 'pc'));
          $ist   = $it['status'] ?? '';
          $style = $ist === 'voided' ? 'text-decoration:line-through;opacity:.5;' : '';
          $qdisp = $iqty == floor($iqty) ? (int)$iqty : rtrim(rtrim(number_format($iqty, 3), '0'), '.');
      ?>
        <div style="<?= $style ?>">
          <span style="color:var(--orange-lt);font-weight:600;"><?= $qdisp ?><?= $iunit ?></span>
          <span style="color:var(--text2);"> × <?= $iname ?></span>
        </div>
      <?php
          $shown++;
        endforeach;
        if ($itemCount > $maxShown):
      ?>
        <div style="color:var(--yellow);font-weight:600;cursor:pointer;"
             onclick="showPBItems(<?= $pbTxn['id'] ?>);event.stopPropagation();"
             title="Click to view all items">
          +<?= $itemCount - $maxShown ?> more…
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</td>
                  <td>
                    <span class="pay-badge" style="background:<?= $meta['color'] ?>;color:white;">
                      <?= $meta['icon'] ?> <?= htmlspecialchars($displayType) ?>
                    </span>
                  </td>
                  <td><?= htmlspecialchars($displayProvider) ?></td>
                  <td><?= htmlspecialchars($displayRef) ?></td>
                  <td style="text-align:right; font-weight:700; color:var(--green);">
                    ₱<?= number_format($pbTxn['amount'], 2) ?>
                    <?php if ($pbTxn['is_split']): ?>
                      <div style="font-size:9px; color:var(--text3); font-weight:400; text-align:right;">
                        (Cash: ₱<?= number_format($pbTxn['split_cash'], 2) ?> | <?= htmlspecialchars($pbTxn['provider']) ?>: ₱<?= number_format($pbTxn['split_wallet'], 2) ?>)
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            <tfoot>
              <tr style="background: var(--bg3); font-weight: 700;">
                <td colspan="4" style="text-align:right; padding: 12px;">TOTAL:</td>
                <td style="text-align:right; padding: 12px; color: var(--orange);">₱<?= number_format($pbOverallTotal, 2) ?></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
<div class="panel">
  <div class="panel-header">
    <div class="panel-title"><div class="pt-dot green"></div>Payment Type Summary</div>
    <span style="font-size:10px;color:var(--text3);">Based on the filter above</span>
  </div>
  <div class="panel-body no-pad">
    <div class="tbl-wrap">
      <table class="data-tbl" style="min-width:0;">
        <thead>
          <tr>
            <th>Payment Type</th>
            <th style="text-align:center;"># of Payments</th>
            <th style="text-align:right;">Total Amount</th>
            <th>Share %</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $pbSummary = [
            ['💵 Cash',          $pbCashCount,    $pbCashTotal,    '#4dff88'],
            ['📱 E-Wallet',      $pbEwalletCount, $pbEwalletTotal, '#88bbff'],
            ['🏦 Bank Transfer', $pbBankCount,    $pbBankTotal,    'var(--yellow)'],
          ];
          $pbSummaryTotal = $pbCashTotal + $pbEwalletTotal + $pbBankTotal;
          foreach ($pbSummary as [$label, $cnt, $amt, $color]):
            $pct = $pbSummaryTotal > 0 ? round($amt / $pbSummaryTotal * 100, 1) : 0;
          ?>
          <tr>
            <td class="td-name"><?= $label ?></td>
            <td style="text-align:center;font-weight:700;color:var(--orange-lt);"><?= number_format($cnt) ?></td>
            <td style="text-align:right;font-weight:700;color:<?= $color ?>;">₱<?= number_format($amt, 2) ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:8px;">
                <div style="flex:1;height:5px;background:var(--border);border-radius:3px;overflow:hidden;">
                  <div style="height:100%;width:<?= max(2, $pct) ?>%;background:linear-gradient(90deg,var(--orange),var(--orange-lt));"></div>
                </div>
                <span style="font-size:10px;color:var(--text3);min-width:32px;"><?= $pct ?>%</span>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background:var(--bg3);font-weight:700;">
            <td style="padding:10px 12px;">TOTAL</td>
            <td style="text-align:center;padding:10px 12px;"><?= number_format($pbCashCount + $pbEwalletCount + $pbBankCount) ?></td>
            <td style="text-align:right;padding:10px 12px;color:var(--orange);">₱<?= number_format($pbSummaryTotal, 2) ?></td>
            <td></td>
          </tr>
          <tr>
            <td colspan="4" style="padding:8px 12px;font-size:10px;color:var(--text3);">
              <?= number_format($pbPaymentCount) ?> transaction<?= $pbPaymentCount==1?'':'s' ?> in total,
              <?= number_format($pbSplitCount) ?> of them split payments
              (each split is counted once under Cash and once under its E-Wallet/Bank).
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>
</div><!-- /main -->

<!-- ══ REFERENCE POPUP ════════════════════════════════════════════════════ -->
<div class="ref-popup-overlay" id="refPopup" onclick="if(event.target===this)closeRef()">
   <div class="ref-popup" id="refPopupBox">
    <div class="rp-icon" id="refIcon"></div>
    <!-- FIX: Added id="refPopupLabel" here -->
    <div class="rp-label" id="refPopupLabel">E-Wallet Payment Reference</div>
    <div class="rp-name" id="refProviderName"></div>
    <div class="rp-ref-label">Reference Number</div>
    <div class="rp-ref" id="refNumber"></div>
    <div class="rp-actions">
      <button class="btn btn-dark btn-sm" onclick="closeRef()">✕ Close</button>
      <button class="btn btn-orange btn-sm" onclick="copyRef()">📋 Copy</button>
    </div>
  </div>
</div>

<!-- ══ ITEMS VIEW MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="itemsModal">
  <div class="modal-box" id="itemsModalBox">
    <div class="modal-title-bar" id="itemsModalHdr">
      <span id="modalTitle">Transaction Items</span>
      <button class="mclose" onclick="closeItemsModal()">✕</button>
    </div>
    <div class="modal-body">
      <div id="mInfoBadges" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;"></div>
      <div id="mPaymentInfo" class="minfo blue" style="display:none;margin-bottom:12px;">
        <div class="mi-title">💳 Payment Method</div>
        <div class="mi-sub" id="mPaymentDetail"></div>
      </div>
      <div id="mVoidInfo" class="minfo red" style="display:none;">
        <div class="mi-title">⛔ VOIDED TRANSACTION</div>
        <div class="mi-sub" id="mVoidReason"></div>
        <div class="mi-sub" id="mVoidedBy" style="margin-top:4px;"></div>
      </div>
      <div id="mEditInfo" class="minfo yellow" style="display:none;">
        <div class="mi-title">✏ EDITED TRANSACTION</div>
        <div class="mi-sub" id="mEditRemarks"></div>
        <div class="mi-sub" id="mEditedBy" style="margin-top:4px;"></div>
      </div>
      <div class="tbl-wrap">
        <table class="data-tbl">
          <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th><th>Status</th></tr></thead>
          <tbody id="mItemsBody"></tbody>
          <tfoot id="mItemsFoot"></tfoot>
        </table>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-dark" onclick="closeItemsModal()">Close</button>
    </div>
  </div>
</div>

<script>
/* ── Embedded caches (populated at page-paint time by PHP) ── */
const ACTIVE_CACHE = <?= json_encode($activeTxnCache, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const VOIDED_CACHE = <?= json_encode($voidedTxnCache, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const EDITED_CACHE = <?= json_encode($editedTxnCache, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
/* Items for the Payment Breakdown "+N more…" link.
   PHP (put this before the HTML, after the $pbTransactions loop):
   $pbItemsMap = []; foreach ($pbTransactions as $t) $pbItemsMap[$t['id']] = $t['items']; */
const PB_ITEMS = <?= json_encode($pbItemsMap ?? [], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

/* ── Helpers ── */
function getCache(src){
  return src==='voided' ? VOIDED_CACHE : src==='edited' ? EDITED_CACHE : ACTIVE_CACHE;
}
function esc(s){
  return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}
function cachedTotal(){
  return Object.keys(ACTIVE_CACHE).length + Object.keys(VOIDED_CACHE).length + Object.keys(EDITED_CACHE).length;
}

/* ── Built-in dialogs (replaces SweetAlert; reuses .modal-overlay / .custom-alert-* CSS) ── */
const UI = {
  _open(o){
    return new Promise(resolve => {
      const ov = document.createElement('div');
      ov.className = 'modal-overlay show';
      ov.style.background = 'rgba(0,0,0,.6)';
      ov.innerHTML = `<div class="modal-box custom-alert-box" style="cursor:default">
        <div class="modal-body">
          <div class="custom-alert-icon"></div>
          <div class="custom-alert-title"></div>
          <p class="custom-alert-text"></p>
        </div>
        <div class="modal-foot custom-alert-foot"></div></div>`;
      ov.querySelector('.custom-alert-icon').textContent  = o.icon  || 'ℹ️';
      ov.querySelector('.custom-alert-title').textContent = o.title || '';
      ov.querySelector('.custom-alert-text').textContent  = o.text  || '';
      const foot = ov.querySelector('.modal-foot');
      const esc_ = e => { if (e.key === 'Escape') done(false); };
      const done = v => { ov.remove(); document.removeEventListener('keydown', esc_); resolve(v); };
      const mk = (label, cls, fn) => {
        const b = document.createElement('button');
        b.className = 'btn ' + cls; b.textContent = label; b.onclick = fn; return b;
      };
      if (o.cancel) foot.append(mk('Cancel', 'btn-dark', () => done(false)));
      const okBtn = mk(o.ok || 'OK', o.okClass || 'btn-orange', () => done(true));
      foot.append(okBtn);
      document.addEventListener('keydown', esc_);
      ov.addEventListener('click', e => { if (e.target === ov) done(false); });
      document.body.appendChild(ov);
      okBtn.focus();
    });
  },
  alert:   o => UI._open(o),
  confirm: o => UI._open({ ...o, cancel: true }),
  toast(msg){
    const t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;background:var(--card2);color:var(--text);border:1px solid var(--orange);padding:10px 16px;font-size:12px;';
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 2200);
  }
};

/* ── Cache indicator ── */
function setCachePill(state, label){
  const el = document.getElementById('cachePill');
  const lb = document.getElementById('cacheLabel');
  if (!el || !lb) return;
  el.className = 'cache-pill' + (state!=='ok' ? ' '+state : '');
  lb.textContent = label;
}

/* ── Clock ── */
function updateClock(){
  const el = document.getElementById('currentTime');
  if (!el) return;
  el.textContent = new Date().toLocaleString('en-US',{timeZone:'Asia/Manila',weekday:'short',year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true});
}
setInterval(updateClock,1000); updateClock();

/* ── Sidebar ── */
function toggleSidebar(){const sb=document.getElementById('sidebar');sb.style.display=sb.style.display==='flex'?'none':'flex';document.getElementById('menuBtn').textContent=sb.style.display==='flex'?'✖':'☰';}
function toggleSub(btn){const sub=btn.nextElementSibling;const open=sub.classList.toggle('open');btn.classList.toggle('open',open);}

/* ── Connectivity ── */
function checkConn(){
  const set = ok => {
    const el = document.getElementById('connStatus'); if (!el) return;
    el.className = ok ? 's-conn online' : 's-conn offline';
    const sp = el.querySelector('span'); if (sp) sp.textContent = ok ? 'ONLINE' : 'OFFLINE';
  };
  fetch('ping.php',{cache:'no-store'}).then(r => set(r.ok)).catch(() => set(false));
}
setInterval(checkConn,15000); checkConn();

/* ── Cache pill init ── */
window.addEventListener('DOMContentLoaded', () => setCachePill('ok', cachedTotal() + ' records cached'));

/* ── Void confirm ── */
function confirmVoid(e){
  e.preventDefault();
  const url = e.currentTarget.href;
  UI.confirm({
    icon:'⚠️', title:'Confirm Void',
    text:'Void this transaction? It will be moved to Voided Transactions.',
    ok:'Yes, void it', okClass:'btn-red'
  }).then(ok => { if (ok) window.location.href = url; });
  return false;
}

/* ── Voided client-side search ── */
const voidedSearchEl = document.getElementById('voidedSearch');
if (voidedSearchEl) {
  voidedSearchEl.addEventListener('input', function(){
    const q = this.value.toLowerCase();
    document.querySelectorAll('#voidedTbl tbody tr').forEach(r=>{
      r.style.display = Array.from(r.cells).some(c=>c.textContent.toLowerCase().includes(q)) ? '' : 'none';
    });
  });
}
const voidedTimeEl = document.getElementById('voidedTimeFlt');
if (voidedTimeEl) {
  voidedTimeEl.addEventListener('change', function(){
    const v = this.value, now = new Date();
    let start = null;
    if (v==='today'){ start = new Date(now); start.setHours(0,0,0,0); }
    else if (v==='week'){ start = new Date(now); start.setDate(now.getDate()-now.getDay()); start.setHours(0,0,0,0); }
    else if (v==='month'){ start = new Date(now.getFullYear(), now.getMonth(), 1); }
    else if (v==='year'){ start = new Date(now.getFullYear(), 0, 1); }
    document.querySelectorAll('#voidedTbl tbody tr[data-voided-at]').forEach(r=>{
      if (!start){ r.style.display = ''; return; }
      const d = new Date((r.dataset.voidedAt || '').replace(' ', 'T'));
      r.style.display = (!isNaN(d) && d >= start) ? '' : 'none';
    });
  });
}

/* ── Delete voided ── */
function deleteVoided(btn){
  const id = btn.dataset.id, row = btn.closest('tr');
  UI.confirm({
    icon:'⚠️', title:'Delete Permanently?',
    text:'This voided transaction will be removed forever.',
    ok:'Yes, delete', okClass:'btn-red'
  }).then(ok => {
    if (!ok) return;
    btn.disabled = true;
    fetch('delete_voided.php?id=' + encodeURIComponent(id), {method:'POST', headers:{'Content-Type':'application/json'}})
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          row.remove();
          delete VOIDED_CACHE[id];
          setCachePill('ok', cachedTotal() + ' records cached');
          UI.toast('Deleted');
        } else {
          UI.alert({icon:'❌', title:'Error', text:data.message || 'Failed.'});
        }
      })
      .catch(err => UI.alert({icon:'❌', title:'Error', text:String(err)}))
      .finally(() => { btn.disabled = false; });
  });
}

/* ── Reference popup ── */
function showRefFromCache(el){
  const txn = getCache(el.dataset.src)[el.dataset.txnId];
  if (!txn) { showFallbackRef(el); return; }
  // Check if the payment label contains any known bank keywords
  const isBank = /bank|bpi|bdo|metro|union|security|rcbc/i.test(txn.pm_label || '');
  // Dynamically set the label based on the payment type
  document.getElementById('refPopupLabel').textContent = isBank 
    ? 'Bank Transfer Payment Reference' 
    : 'E-Wallet Payment Reference';
  document.getElementById('refIcon').textContent         = txn.pm_icon  || '📱';
  document.getElementById('refProviderName').textContent = txn.pm_label || 'E-Wallet';
  document.getElementById('refNumber').textContent       = txn.pm_ref   || '—';
  document.getElementById('refPopup').classList.add('show');
}

function showFallbackRef(el){
  // Check if the payment label contains any known bank keywords
  const isBank = /bank|bpi|bdo|metro|union|security|rcbc/i.test(el.dataset.refLabel || '');
  // Dynamically set the label based on the payment type
  document.getElementById('refPopupLabel').textContent = isBank 
    ? 'Bank Transfer Payment Reference' 
    : 'E-Wallet Payment Reference';
  document.getElementById('refIcon').textContent         = el.dataset.refIcon   || '📱';
  document.getElementById('refProviderName').textContent = el.dataset.refLabel  || 'E-Wallet';
  document.getElementById('refNumber').textContent       = el.dataset.refNumber || '—';
  document.getElementById('refPopup').classList.add('show');
}
function closeRef(){ document.getElementById('refPopup').classList.remove('show'); }
function copyRef(){
  const ref = document.getElementById('refNumber').textContent;
  navigator.clipboard.writeText(ref)
    .then(() => UI.toast('Reference copied'))
    .catch(() => UI.alert({icon:'ℹ️', title:'Ref No.', text:ref}));
}

/* ── Payment Breakdown: show all items of a transaction ── */
function showPBItems(id){
  const lines = (PB_ITEMS[id] || []).map(it =>
    (it.status === 'voided' ? '[VOIDED] ' : '') + (parseFloat(it.qty) || 0) + ' × ' + (it.name || 'Item'));
  UI.alert({icon:'🧾', title:'Transaction #' + id, text: lines.join('\n') || 'No items'});
}

/* ── Items View Modal ── */
function closeItemsModal(){ document.getElementById('itemsModal').classList.remove('show'); }
document.getElementById('itemsModal').addEventListener('click', function(e){ if (e.target === this) closeItemsModal(); });

function openItems(src, id){
  const txn = getCache(src)[id];
  if (!txn) {
    UI.alert({icon:'❌', title:'Cache miss', text:'Transaction #' + id + ' not found in cache. Refresh the page.'});
    return;
  }
  let items = [], origItems = [];
  try { items     = JSON.parse(txn.items          || '[]'); } catch {}
  try { origItems = JSON.parse(txn.original_items || '[]'); } catch {}

  document.getElementById('modalTitle').textContent = 'Transaction #' + txn.id + ' — ' + txn.cashier;

  const statusBadge = txn.status==='voided' ? '<span class="badge b-danger">VOIDED</span>'
    : (txn.status==='edited' || txn.edited_by) ? '<span class="badge b-warning">EDITED</span>'
    : '<span class="badge b-success">COMPLETED</span>';
  const dateStr = new Date(txn.date + 'T00:00:00').toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});

  document.getElementById('mInfoBadges').innerHTML =
    `<span class="badge b-orange">ID: #${esc(txn.id)}</span>` +
    `<span class="badge b-info">${esc(txn.cashier)}</span>` +
    `<span class="badge b-info">${esc(dateStr)}</span>${statusBadge}` +
    `<span class="badge" style="background:${esc(txn.pm_color || '#555')};color:white;">${esc(txn.pm_icon || '💳')} ${esc(txn.pm_label || 'Cash')}</span>`;

  const pi = document.getElementById('mPaymentInfo');
  if (txn.pm_label && txn.pm_label.toLowerCase() !== 'cash') {
    pi.style.display = 'block';
    document.getElementById('mPaymentDetail').innerHTML =
      `<strong>${esc(txn.pm_icon || '📱')} ${esc(txn.pm_label)}</strong>` +
      (txn.pm_ref ? ` &nbsp;·&nbsp; Ref: <strong style="color:var(--yellow);">${esc(txn.pm_ref)}</strong>` : '');
  } else pi.style.display = 'none';

  const vi = document.getElementById('mVoidInfo');
  if (txn.status === 'voided') {
    vi.style.display = 'block';
    document.getElementById('mVoidReason').textContent = 'Reason: ' + (txn.void_reason || 'No reason provided');
    document.getElementById('mVoidedBy').textContent   = 'Voided by ' + (txn.voided_by || 'Unknown') + ' on ' + (txn.voided_at || '');
  } else vi.style.display = 'none';

  const ei = document.getElementById('mEditInfo');
  if (txn.edited_by) {
    ei.style.display = 'block';
    document.getElementById('mEditRemarks').textContent = 'Remarks: ' + (txn.edit_remarks || 'No remarks');
    document.getElementById('mEditedBy').textContent    = 'Edited by ' + txn.edited_by + ' on ' + (txn.edited_at || '');
  } else ei.style.display = 'none';

  const tbody = document.getElementById('mItemsBody');
  tbody.innerHTML = '';
  let total = 0;
  items.forEach((it, idx) => {
    const orig = origItems[idx] || {};
    const qty  = parseFloat(it.qty)   || 0;
    const pr   = parseFloat(it.price) || 0;
    const tot  = qty * pr;
    const st   = it.status || '';
    const edited = st!=='voided' && orig.name && (orig.name!==it.name || parseFloat(orig.qty)!==qty || parseFloat(orig.price)!==pr);
    if (st !== 'voided') total += tot;
    const tr = document.createElement('tr');
    tr.innerHTML =
      `<td class="td-name">${esc(it.name)}${edited ? '<span class="badge b-warning" style="margin-left:4px;">Edited</span>' : ''}</td>` +
      `<td style="text-align:center;">${st==='voided' ? '<del>'+qty.toFixed(2)+'</del>' : qty.toFixed(2)} ${esc(it.unit)}</td>` +
      `<td style="text-align:right;">${st==='voided' ? '<del>₱'+pr.toFixed(2)+'</del>' : '₱'+pr.toFixed(2)}</td>` +
      `<td style="text-align:right;">${st==='voided' ? '<del>₱0.00</del>' : '<span class="td-money">₱'+tot.toFixed(2)+'</span>'}</td>` +
      `<td>${st==='voided' ? '<span class="badge b-danger">Voided</span>' : ''}</td>`;
    tbody.appendChild(tr);
  });
  document.getElementById('mItemsFoot').innerHTML =
    `<tr style="border-top:1px solid var(--border);"><td colspan="3" style="text-align:right;font-weight:700;color:var(--text2);padding:8px 12px;">Total:</td>` +
    `<td style="text-align:right;padding:8px 12px;"><span class="td-money">₱${total.toFixed(2)}</span></td><td></td></tr>`;
  document.getElementById('itemsModal').classList.add('show');
}

/* ── One delegated click listener (also covers rows added by the sync job) ── */
document.addEventListener('click', e => {
  const del = e.target.closest('.delete-voided-btn');
  if (del) { deleteVoided(del); return; }
  const view = e.target.closest('.view-items-btn');
  if (view) openItems(view.dataset.src, view.dataset.txnId);
});

/* ── 60-second background sync — prepends new rows into the Active table ── */
(function startSync(){
  const INTERVAL = 60000;
  const activeTbody = document.querySelector('#tab-active table.data-tbl tbody');

  function renderActiveRow(txn){
    let itemsHtml = '<span style="color:var(--text3);font-size:10px;">No items</span>';
    let its = [];
    try { its = JSON.parse(txn.items || '[]'); } catch { its = []; }
    if (Array.isArray(its) && its.length) {
      let inner = '<tr><th>Item</th><th>Qty</th><th>Price</th><th>Sub</th></tr>';
      its.forEach(it => {
        const qty = parseFloat(it.qty || 0), pr = parseFloat(it.price || 0), st = it.status || '';
        const qd = st==='voided' ? '<del>'+qty.toFixed(2)+'</del>' : qty.toFixed(2);
        const pd = st==='voided' ? '<del>₱'+pr.toFixed(2)+'</del>' : '₱'+pr.toFixed(2);
        const sd = st==='voided' ? '<del>₱0.00</del>' : '₱'+(qty*pr).toFixed(2);
        inner += `<tr><td>${esc(it.name)}</td><td style="text-align:center;">${qd} ${esc(it.unit)}</td><td style="text-align:right;">${pd}</td><td style="text-align:right;">${sd}</td></tr>`;
      });
      itemsHtml = '<div class="items-mini"><table class="items-tbl">' + inner + '</table></div>';
    }

    const hasRef = (txn.pm_type==='ewallet' || txn.pm_type==='split') && txn.pm_ref;
    const pmHtml =
      `<span class="pay-badge ${hasRef?'clickable':''}" style="background:${esc(txn.pm_color||'#555')};color:white;" ` +
      `data-txn-id="${esc(txn.id)}" data-src="active" ${hasRef ? 'onclick="showRefFromCache(this)"' : ''} ` +
      `title="${hasRef ? 'Click to view reference' : esc('Payment: ' + (txn.pm_label || 'Cash'))}">` +
      `${esc(txn.pm_icon||'💳')} ${esc(txn.pm_label||'Cash')}` +
      (hasRef ? '<span class="pay-ref-chip">Ref #</span>' : '') +
      `</span>` +
      (hasRef ? `<div class="pay-ref-under" data-txn-id="${esc(txn.id)}" data-src="active" onclick="showRefFromCache(this)">${esc(txn.pm_ref)}</div>` : '');

    const statusCell = txn.edited_by
      ? `<span class="audit-tag a-edited">✏ Edited</span><div style="color:var(--text3);font-size:10px;margin-top:3px;">By ${esc(txn.edited_by)}<br>${esc(txn.edited_at||'')}</div>`
      : `<span class="audit-tag a-ok">✅ OK</span>`;

    const d = new Date((txn.date||'') + 'T00:00:00');
    const dateStr = isNaN(d) ? esc(txn.date||'') : d.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
    const money = v => '₱' + (parseFloat(v||0)).toFixed(2);

    return `<tr>
      <td><span class="td-id">${esc(txn.id)}</span></td>
      <td><span class="td-name">${esc(txn.cashier)}</span></td>
      <td><span class="td-date">${dateStr}</span></td>
      <td><span class="td-date">${esc(txn.time||'')}</span></td>
      <td><span style="color:var(--text3);" title="No COGS data">—</span></td>
      <td><span style="color:var(--text3);" title="No COGS data">—</span></td>
      <td>${pmHtml}</td>
      <td><span class="td-money">${money(txn.total)}</span></td>
      <td><span class="td-paid">${money(txn.paid)}</span></td>
      <td><span class="td-change">${money(txn.change_due)}</span></td>
      <td>${itemsHtml}</td>
      <td>${statusCell}</td>
      <td style="white-space:nowrap;">
        <a href="reprint.php?id=${esc(txn.id)}" target="_blank" class="btn btn-blue btn-sm">🖨 Print</a>
        <button class="btn btn-orange btn-sm view-items-btn" data-txn-id="${esc(txn.id)}" data-src="active">🔍 View</button>
        <a href="void_transaction.php?id=${esc(txn.id)}" class="btn btn-red btn-sm" onclick="return confirmVoid(event)">🗑 Void</a>
      </td>
    </tr>`;
  }

  async function sync(){
    if (document.getElementById('itemsModal').classList.contains('show')) return;
    setCachePill('syncing', 'Syncing…');
    try {
      const r = await fetch('get_transactions_json.php?include=all&_=' + Date.now(), {cache:'no-store'});
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const data = await r.json();

      const newRows = (data.active || []).filter(t => !(t.id in ACTIVE_CACHE));

      (data.active || []).forEach(t => { ACTIVE_CACHE[t.id] = t; });
      (data.voided || []).forEach(t => { VOIDED_CACHE[t.id] = t; });
      (data.edited || []).forEach(t => { EDITED_CACHE[t.id] = t; });

      if (newRows.length && activeTbody) {
        newRows.sort((a, b) => b.id - a.id);
        const tmp = document.createElement('tbody');
        tmp.innerHTML = newRows.map(renderActiveRow).join('');
        const frag = document.createDocumentFragment();
        while (tmp.firstElementChild) frag.appendChild(tmp.firstElementChild);
        activeTbody.insertBefore(frag, activeTbody.firstChild);
        // View buttons need no re-binding: the delegated click listener handles them.
      }

      setCachePill('ok', cachedTotal() + ' records cached');
      if (newRows.length) {
        UI.toast(newRows.length + ' new transaction' + (newRows.length > 1 ? 's' : '') + ' added to Active');
      }
    } catch (e) {
      setCachePill('ok', cachedTotal() + ' records cached');
    }
  }

  setInterval(sync, INTERVAL);
})();

/* ── Drag functionality ── */
function makeDraggable(modalBoxId, handleId) {
  const modalBox = document.getElementById(modalBoxId);
  if (!modalBox) return;
  const handle = (handleId && document.getElementById(handleId)) || modalBox;
  let isDragging = false, startX, startY, initialX, initialY;
  handle.addEventListener('mousedown', function(e) {
    if (e.target.closest('button') || e.target.closest('input') || e.target.closest('select')) return;
    isDragging = true;
    const rect = modalBox.getBoundingClientRect();
    startX = e.clientX; startY = e.clientY;
    initialX = rect.left; initialY = rect.top;
    modalBox.style.position = 'fixed';
    modalBox.style.left = initialX + 'px';
    modalBox.style.top  = initialY + 'px';
    modalBox.style.margin = '0';
    handle.style.cursor = 'grabbing';
    e.preventDefault();
  });
  document.addEventListener('mousemove', function(e) {
    if (!isDragging) return;
    modalBox.style.left = (initialX + e.clientX - startX) + 'px';
    modalBox.style.top  = (initialY + e.clientY - startY) + 'px';
  });
  document.addEventListener('mouseup', function() {
    if (!isDragging) return;
    isDragging = false;
    handle.style.cursor = 'grab';
  });
}
document.addEventListener('DOMContentLoaded', function() {
  makeDraggable('itemsModalBox', 'itemsModalHdr');
  makeDraggable('refPopupBox', null);
});
</script>

<script>
/* ═══════════════════════════════════════════════════════════════
   TAB SWITCHING — class-based only, URL restoration
   Buttons need data-tab="active|voided|edited|breakdown|payment_breakdown"
   ═══════════════════════════════════════════════════════════════ */
function switchTab(tabId, btnEl) {
  const target = document.getElementById('tab-' + tabId);
  if (!target) return;
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-nav .tab-btn').forEach(b => b.classList.remove('active'));
  target.classList.add('active');
  (btnEl || document.querySelector(`.tab-btn[data-tab="${tabId}"]`))?.classList.add('active');
  const url = new URL(location.href);
  tabId === 'active' ? url.searchParams.delete('tab') : url.searchParams.set('tab', tabId);
  history.replaceState(null, '', url);
}

document.addEventListener('DOMContentLoaded', function () {
  const validTabs = ['active', 'voided', 'edited', 'breakdown', 'payment_breakdown'];
  const requested = new URLSearchParams(location.search).get('tab') || 'active';
  switchTab(validTabs.includes(requested) ? requested : 'active');
});
</script>

<?php require_once __DIR__ . '/../include/admin_footer.php'; ?>