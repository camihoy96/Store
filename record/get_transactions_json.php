<?php
/* get_transactions_json.php
 * Sibling of record.php. Returns active/voided/edited transactions
 * as JSON, matching the same column-detection + payment-meta logic
 * used by record.php so the client cache stays consistent.
 */
ob_start();
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../dbconn.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['user_type'] !== 'admin') {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

/* ── Same column-existence detection as record.php ── */
$hasPaymentMethod = false;
$hasReferenceNo   = false;
$hasSplitCash     = false;
$hasSplitWallet   = false;
$hasSplitProvider = false;

foreach ([
    'payment_method'        => 'hasPaymentMethod',
    'reference_no'          => 'hasReferenceNo',
    'split_cash_amount'     => 'hasSplitCash',
    'split_wallet_amount'   => 'hasSplitWallet',
    'split_wallet_provider' => 'hasSplitProvider',
] as $col => $flag) {
    $r = $conn->query("SHOW COLUMNS FROM transactions LIKE '$col'");
    if ($r && $r->num_rows > 0) $$flag = true;
}

/* ── Same payment-meta helper as record.php ── */
$ewalletMeta = [
    'gcash'=>'GCash','maya'=>'Maya','paymaya'=>'Maya','grabpay'=>'GrabPay',
    'shopeepay'=>'ShopeePay','seabank'=>'SeaBank','coins'=>'Coins.ph',
];
function getPaymentMeta($pm, $ewalletMeta) {
    if (!$pm || strtolower(trim($pm)) === 'cash' || trim($pm) === '')
        return ['label'=>'Cash','color'=>'#2a6e1a','icon'=>'💵','type'=>'cash'];
    if (strtolower(trim($pm)) === 'split')
        return ['label'=>'Split Payment','color'=>'#6a0dad','icon'=>'🔀','type'=>'split'];
    $key = strtolower(str_replace([' ','-','_'],'',$pm));
    foreach ($ewalletMeta as $k => $label) {
        if (strpos($key, $k) !== false)
            return ['label'=>$label,'color'=>'#0a6dff','icon'=>'💳','type'=>'ewallet'];
    }
    return ['label'=>htmlspecialchars($pm),'color'=>'#7a5c00','icon'=>'📱','type'=>'ewallet'];
}

function buildTxnRow($row, $hasPaymentMethod, $hasReferenceNo, $hasSplitCash, $hasSplitWallet, $hasSplitProvider, $ewalletMeta) {
    $pm  = $hasPaymentMethod ? ($row['payment_method'] ?? 'Cash') : 'Cash';
    $ref = $hasReferenceNo   ? ($row['reference_no']   ?? '')      : '';
    if (!$pm) $pm = 'Cash';
    $splitCash     = $hasSplitCash     ? (float)($row['split_cash_amount']     ?? 0) : 0;
    $splitWallet   = $hasSplitWallet   ? (float)($row['split_wallet_amount']   ?? 0) : 0;
    $splitProvider = $hasSplitProvider ? ($row['split_wallet_provider'] ?? '')       : '';
    $meta = getPaymentMeta($pm, $ewalletMeta);
    $label = $meta['label'];
    if (strtolower($pm) === 'split' && $splitCash > 0 && $splitWallet > 0) {
        $label .= " (₱" . number_format($splitCash, 2) . " + " . ($splitProvider ?: 'Wallet') . " ₱" . number_format($splitWallet, 2) . ")";
    }
    return [
        'id'             => $row['id'],
        'cashier'        => $row['cashier_name'],
        'date'           => $row['date'],
        'items'          => $row['items'],
        'original_items' => $row['original_items'] ?? '[]',
        'status'         => $row['status'] ?? '',
        'edited_by'      => $row['edited_by']    ?? '',
        'edited_at'      => $row['edited_at']    ?? '',
        'edit_remarks'   => $row['edit_remarks'] ?? '',
        'voided_by'      => $row['voided_by']    ?? '',
        'voided_at'      => $row['voided_at']    ?? '',
        'void_reason'    => $row['void_reason']  ?? '',
        'total'          => $row['total'],
        'paid'           => $row['paid']         ?? 0,
        'change_due'     => $row['change_due']   ?? 0,
        'pm_label'       => $label,
        'pm_icon'        => $meta['icon'],
        'pm_color'       => $meta['color'],
        'pm_type'        => $meta['type'],
        'pm_ref'         => $ref,
    ];
}

$out = ['active'=>[], 'voided'=>[], 'edited'=>[]];

/* Active = not voided */
$res = $conn->query("SELECT * FROM transactions WHERE (status IS NULL OR status != 'voided') ORDER BY id DESC");
while ($r = $res->fetch_assoc()) {
    $out['active'][] = buildTxnRow($r, $hasPaymentMethod, $hasReferenceNo, $hasSplitCash, $hasSplitWallet, $hasSplitProvider, $ewalletMeta);
}

/* Voided */
$res = $conn->query("SELECT * FROM transactions WHERE status='voided' ORDER BY voided_at DESC");
while ($r = $res->fetch_assoc()) {
    $out['voided'][] = buildTxnRow($r, $hasPaymentMethod, $hasReferenceNo, $hasSplitCash, $hasSplitWallet, $hasSplitProvider, $ewalletMeta);
}

/* Edited */
$res = $conn->query("SELECT * FROM transactions WHERE edited_by IS NOT NULL ORDER BY edited_at DESC");
while ($r = $res->fetch_assoc()) {
    $out['edited'][] = buildTxnRow($r, $hasPaymentMethod, $hasReferenceNo, $hasSplitCash, $hasSplitWallet, $hasSplitProvider, $ewalletMeta);
}

ob_end_clean();
echo json_encode($out, JSON_UNESCAPED_UNICODE);