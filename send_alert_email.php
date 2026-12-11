<?php
// ─── 1. USE STATEMENTS (MUST BE AT THE VERY TOP) ─────────────────────────────
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// ─── 2. REQUIREMENTS ─────────────────────────────────────────────────────────
require_once __DIR__ . '/dbconn.php';
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

// ─── 3. SET TIMEZONE ─────────────────────────────────────────────────────────
date_default_timezone_set('Asia/Manila');

// ─── 4. FETCH CONFIGURATION FROM DATABASE ────────────────────────────────────
$recipient_email = '';
$bcc_email       = '';
$sender_name     = 'SJE Rice Trading POS System';
$business_subtitle = '';

$settingsRes = $conn->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('report_bcc_email', 'report_recipient_email', 'business_name', 'business_subtitle')");
if ($settingsRes) {
    while ($s = $settingsRes->fetch_assoc()) {
        if ($s['setting_key'] === 'report_bcc_email' && !empty($s['setting_value'])) $recipient_email = trim($s['setting_value']);
        if ($s['setting_key'] === 'report_recipient_email' && !empty($s['setting_value'])) $bcc_email = trim($s['setting_value']);
        if ($s['setting_key'] === 'business_name' && !empty($s['setting_value'])) $sender_name = trim($s['setting_value']);
        if ($s['setting_key'] === 'business_subtitle' && !empty($s['setting_value'])) $business_subtitle = trim($s['setting_value']);
    }
}

$email_title = $sender_name;
if (!empty($business_subtitle)) $email_title .= ' ' . $business_subtitle;

if (empty($recipient_email)) {
    die("Error: No main recipient email configured in Settings.\n");
}

$sender_email    = 'you@email.com'; // Replace with your actual sender email
$sender_password = 'your_email_password_here'; // Replace with the actual password or use environment variables for security
$today = date('Y-m-d');
$display_date = date('F j, Y');

$isSaturday = (date('N') == 6);
$isLastDayOfMonth = (date('Y-m-d') === date('Y-m-t'));

// ─── 5. HELPER FUNCTION TO GET DETAILED TOTALS ───────────────────────────────
function getSalesDetails($conn, $startDate, $endDate) {
    $sql = "SELECT * FROM transactions WHERE date >= '$startDate' AND date <= '$endDate' AND (status IS NULL OR status != 'voided') ORDER BY id ASC";
    $result = $conn->query($sql);
    
    $data = [
        'sales' => 0, 'capital' => 0, 'profit' => 0, 'pcs' => 0, 'kg' => 0.0,
        'transactions' => [], 'payments' => []
    ];

    while ($row = $result->fetch_assoc()) {
        $txnCapital = 0;
        $txnProfit = 0;
        $itemsHtml = "<table style='width:100%; border-collapse:collapse; font-size:10px; margin-top:5px;'><tr><th style='border:1px solid #ddd; padding:2px;'>Item</th><th style='border:1px solid #ddd; padding:2px;'>Qty</th><th style='border:1px solid #ddd; padding:2px;'>Price</th><th style='border:1px solid #ddd; padding:2px;'>Total</th></tr>";
        
        $items = json_decode($row['items'], true);
        if (is_array($items)) {
            foreach ($items as $it) {
                if (($it['status'] ?? '') === 'voided') continue;
                
                $qty = (float)($it['qty'] ?? 0);
                $price = (float)($it['price'] ?? 0);
                $cogs = isset($it['cogs']) ? (float)$it['cogs'] : 0;
                
                $txnCapital += $cogs;
                $txnProfit += ($qty * $price) - $cogs;

                $itemsHtml .= "<tr>
                    <td style='border:1px solid #ddd; padding:2px;'>" . htmlspecialchars($it['name'] ?? '') . "</td>
                    <td style='border:1px solid #ddd; padding:2px; text-align:center;'>{$qty}</td>
                    <td style='border:1px solid #ddd; padding:2px; text-align:right;'>₱" . number_format($price, 2) . "</td>
                    <td style='border:1px solid #ddd; padding:2px; text-align:right;'>₱" . number_format($qty * $price, 2) . "</td>
                </tr>";

                if (($it['measurement_type'] ?? '') === 'kg') $data['kg'] += $qty;
                else $data['pcs'] += (int)$qty;
            }
        }
        $itemsHtml .= "</table>";

        $data['sales'] += (float)$row['total'];
        $data['capital'] += $txnCapital;
        $data['profit'] += $txnProfit;

        $pm = $row['payment_method'] ?? 'Cash';
        $pmDisplay = strtoupper($pm);
        $provider = '—';
        $refNo = $row['reference_no'] ?? '—';
        
        if (strtolower($pm) === 'split') {
            $splitProvider = $row['split_wallet_provider'] ?? 'E-Wallet';
            $pmDisplay = "SPLIT";
            $provider = $splitProvider;
        } elseif ($pm !== 'Cash') {
            $provider = $pm;
        }

        $data['transactions'][] = [
            'id' => $row['id'], 'cashier' => $row['cashier_name'], 'date' => $row['date'], 'time' => $row['time'],
            'capital' => $txnCapital, 'profit' => $txnProfit, 'payment' => $pmDisplay, 'total' => $row['total'],
            'paid' => $row['paid'], 'change' => $row['change_due'], 'items_html' => $itemsHtml
        ];

        $data['payments'][] = ['id' => $row['id'], 'type' => $pmDisplay, 'provider' => $provider, 'ref' => $refNo, 'amount' => $row['total']];
    }
    
    return $data;
}

// ─── 6. FETCH TODAY'S DATA ───────────────────────────────────────────────────
$todayData = getSalesDetails($conn, $today, $today);

// ─── 7. FETCH INVENTORY ALERTS ───────────────────────────────────────────────
$alerts = [];
$lowStockPieces = 20; $lowStockKg = 20.0;
$settingsRes = $conn->query("SELECT setting_key, setting_value FROM system_settings");
if ($settingsRes) {
    while ($s = $settingsRes->fetch_assoc()) {
        if ($s['setting_key'] === 'low_stock_threshold_pieces') $lowStockPieces = (int)$s['setting_value'];
        if ($s['setting_key'] === 'low_stock_threshold_kg')     $lowStockKg = (float)$s['setting_value'];
    }
}
$fiveDaysFromNow = date('Y-m-d', strtotime('+5 days'));
$lowStockQuery = $conn->query("SELECT p.name, p.code, p.measurement_type, COALESCE((SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_q, COALESCE((SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_kg FROM products p WHERE p.id IN (SELECT DISTINCT product_id FROM product_batches WHERE status = 'active')");
while ($row = $lowStockQuery->fetch_assoc()) {
    if ($row['measurement_type'] === 'pieces' && $row['total_q'] > 0 && $row['total_q'] <= $lowStockPieces) $alerts[] = "LOW STOCK: {$row['name']} ({$row['code']}) - {$row['total_q']} pcs left";
    elseif ($row['measurement_type'] === 'kg' && $row['total_kg'] > 0 && $row['total_kg'] <= $lowStockKg) $alerts[] = "LOW STOCK: {$row['name']} ({$row['code']}) - {$row['total_kg']} kg left";
}
$expiringQuery = $conn->query("SELECT b.name, b.code, b.expiry_date FROM product_batches b WHERE b.status = 'active' AND b.expiry_date IS NOT NULL AND b.expiry_date <= '$fiveDaysFromNow' AND b.expiry_date >= '$today' AND (b.quantity > 0 OR b.kg > 0)");
while ($row = $expiringQuery->fetch_assoc()) {
    $alerts[] = "EXPIRING SOON: {$row['name']} ({$row['code']}) - Expires on {$row['expiry_date']}";
}

// ─── 8. BUILD EMAIL BODY ─────────────────────────────────────────────────────
$body = "
<div style='font-family: Arial, sans-serif; color: #333; max-width: 950px; margin: 0 auto; background: #fff; padding: 20px;'>
    <h2 style='color: #2c3e50; text-align: center; margin-bottom: 5px;'>{$email_title}</h2>
    <h3 style='color: #ff8800; text-align: center; margin-top: 0;'>DAILY TRANSACTION REPORT</h3>
    <p style='text-align: center; color: #666; font-size: 14px;'>Date: <strong>{$display_date}</strong></p>
    <p style='text-align: right; font-style: italic; color: #888; font-size: 12px;'>Generated: " . date('F j, Y g:i A') . "</p>

    <!-- 1. SALES SUMMARY -->
    <h3 style='background: #2c3e50; color: #fff; padding: 10px; border-radius: 4px; font-size: 16px;'>📊 Sales Summary</h3>
    <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 11px;'>
        <thead>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 6px; border: 1px solid #ddd;'>Trans #</th><th style='padding: 6px; border: 1px solid #ddd;'>Cashier</th>
                <th style='padding: 6px; border: 1px solid #ddd;'>Date</th><th style='padding: 6px; border: 1px solid #ddd;'>Time</th>
                <th style='padding: 6px; border: 1px solid #ddd;'>Capital</th><th style='padding: 6px; border: 1px solid #ddd;'>Profit</th>
                <th style='padding: 6px; border: 1px solid #ddd;'>Payment</th><th style='padding: 6px; border: 1px solid #ddd;'>Total</th>
                <th style='padding: 6px; border: 1px solid #ddd;'>Paid</th><th style='padding: 6px; border: 1px solid #ddd;'>Change</th>
                <th style='padding: 6px; border: 1px solid #ddd;'>Items</th>
            </tr>
        </thead>
        <tbody>";
if (empty($todayData['transactions'])) {
    $body .= "<tr><td colspan='11' style='padding: 10px; border: 1px solid #ddd; text-align: center; color: #888;'>No transactions recorded today.</td></tr>";
} else {
    foreach ($todayData['transactions'] as $txn) {
        $body .= "<tr>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: center;'>{$txn['id']}</td>
            <td style='padding: 6px; border: 1px solid #ddd;'>{$txn['cashier']}</td>
            <td style='padding: 6px; border: 1px solid #ddd;'>" . date('M j, Y', strtotime($txn['date'])) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd;'>" . date('g:i A', strtotime($txn['time'])) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: right; color: #e67e22;'>₱" . number_format($txn['capital'], 2) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: right; color: #3498db;'>₱" . number_format($txn['profit'], 2) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: center;'>{$txn['payment']}</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: right; font-weight: bold; color: #2ecc71;'>₱" . number_format($txn['total'], 2) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: right;'>₱" . number_format($txn['paid'], 2) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd; text-align: right;'>₱" . number_format($txn['change'], 2) . "</td>
            <td style='padding: 6px; border: 1px solid #ddd;'>{$txn['items_html']}</td>
        </tr>";
    }
}
$body .= "
        <tr style='background: #e8f5e9; font-weight: bold;'>
            <td colspan='4' style='padding: 8px; border: 1px solid #ddd; text-align: right;'>TOTALS:</td>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: right; color: #e67e22;'>₱" . number_format($todayData['capital'], 2) . "</td>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: right; color: #3498db;'>₱" . number_format($todayData['profit'], 2) . "</td>
            <td style='padding: 8px; border: 1px solid #ddd;'></td>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: right; color: #2ecc71;'>₱" . number_format($todayData['sales'], 2) . "</td>
            <td colspan='3' style='padding: 8px; border: 1px solid #ddd;'></td>
        </tr>
        </tbody>
    </table>

    <!-- 2. PAYMENT BREAKDOWN -->
    <h3 style='background: #2c3e50; color: #fff; padding: 10px; border-radius: 4px; font-size: 16px;'>💳 Payment Breakdown</h3>
    <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 11px;'>
        <thead>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 8px; border: 1px solid #ddd;'>Trans #</th><th style='padding: 8px; border: 1px solid #ddd;'>Payment Type</th>
                <th style='padding: 8px; border: 1px solid #ddd;'>Provider</th><th style='padding: 8px; border: 1px solid #ddd;'>Ref. No.</th>
                <th style='padding: 8px; border: 1px solid #ddd; text-align: right;'>Amount</th>
            </tr>
        </thead>
        <tbody>";
if (empty($todayData['payments'])) {
    $body .= "<tr><td colspan='5' style='padding: 10px; border: 1px solid #ddd; text-align: center; color: #888;'>No payments recorded today.</td></tr>";
} else {
    foreach ($todayData['payments'] as $pay) {
        $body .= "<tr>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: center;'>{$pay['id']}</td>
            <td style='padding: 8px; border: 1px solid #ddd; font-weight: bold;'>{$pay['type']}</td>
            <td style='padding: 8px; border: 1px solid #ddd;'>{$pay['provider']}</td>
            <td style='padding: 8px; border: 1px solid #ddd; font-family: monospace;'>{$pay['ref']}</td>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: right; font-weight: bold; color: #2ecc71;'>₱" . number_format($pay['amount'], 2) . "</td>
        </tr>";
    }
}
$body .= "
        <tr style='background: #e8f5e9; font-weight: bold;'>
            <td colspan='4' style='padding: 8px; border: 1px solid #ddd; text-align: right;'>TOTAL:</td>
            <td style='padding: 8px; border: 1px solid #ddd; text-align: right; color: #2ecc71;'>₱" . number_format($todayData['sales'], 2) . "</td>
        </tr>
        </tbody>
    </table>
";

// ─── 9. INVENTORY ALERTS (BROUGHT BACK) ──────────────────────────────────────
if (count($alerts) > 0) {
    $body .= "<h3 style='background: #c0392b; color: #fff; padding: 10px; border-radius: 4px; font-size: 16px; margin-top:30px;'>⚠️ Inventory Alerts (Low Stock / Nearing Expiry)</h3>";
    $body .= "<ul style='background: #fdf2f2; padding: 15px 30px; border: 1px solid #f5c6cb; border-radius: 4px; color: #721c24; font-size: 13px;'>";
    foreach ($alerts as $alert) {
        $body .= "<li style='margin-bottom: 5px;'>{$alert}</li>";
    }
    $body .= "</ul>";
}

// ─── 10. APPEND WEEKLY / MONTHLY SUMMARIES IF APPLICABLE ─────────────────────
if ($isSaturday) {
    $weeklyStart = date('Y-m-d', strtotime('-6 days'));
    $weeklyData = getSalesDetails($conn, $weeklyStart, $today);
    $body .= "
    <div style='page-break-before: always; margin-top: 40px; border-top: 3px dashed #ff8800; padding-top: 20px;'>
        <h2 style='color: #ff8800; text-align: center;'>📅 WEEKLY SALES SUMMARY</h2>
        <p style='text-align: center; color: #666;'>Period: <strong>" . date('M j, Y', strtotime($weeklyStart)) . " - {$display_date}</strong></p>
        <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 13px;'>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Total Sales</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; color: #2ecc71;'>₱" . number_format($weeklyData['sales'], 2) . "</td>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Total Profit</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; color: #3498db;'>₱" . number_format($weeklyData['profit'], 2) . "</td>
            </tr>
        </table>
    </div>";
}

if ($isLastDayOfMonth) {
    $monthStart = date('Y-m-01');
    $monthlyData = getSalesDetails($conn, $monthStart, $today);
    $monthName = date('F Y');
    $body .= "
    <div style='page-break-before: always; margin-top: 40px; border-top: 3px dashed #3498db; padding-top: 20px;'>
        <h2 style='color: #3498db; text-align: center;'>🗓️ MONTHLY SALES SUMMARY</h2>
        <p style='text-align: center; color: #666;'>Period: <strong>{$monthName}</strong></p>
        <table style='width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 13px;'>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Total Sales</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; color: #2ecc71;'>₱" . number_format($monthlyData['sales'], 2) . "</td>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Total Profit</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; color: #3498db;'>₱" . number_format($monthlyData['profit'], 2) . "</td>
            </tr>
        </table>
    </div>";
}

$body .= "
    <p style='text-align: center; margin-top: 30px;'>
        <a href='https://www.sjetrading.shop/login.php' style='background: #ff8800; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>View Full Dashboard</a>
    </p>
    <p style='text-align: center; font-size: 11px; color: #888; margin-top: 30px;'>This is an automated message from {$email_title}.</p>
</div>
";

// ─── 11. SEND EMAIL VIA PHPMailer SMTP ───────────────────────────────────────
$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.hostinger.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $sender_email;
    $mail->Password   = $sender_password; 
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    $mail->setFrom($sender_email, $email_title);
    $mail->addAddress($recipient_email);
    if (!empty($bcc_email)) $mail->addBCC($bcc_email);

    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';
    
    $subject = "📊 {$email_title} Daily Transaction Report - {$display_date}";
    if ($isSaturday) $subject = "📅 {$email_title} Weekly & Daily Report - {$display_date}";
    if ($isLastDayOfMonth) $subject = "🗓️ {$email_title} Monthly & Daily Report - {$display_date}";
    $mail->Subject = $subject;
    
    $mail->Body    = $body;
    $mail->AltBody = strip_tags(str_replace(['<br>', '</tr>', '</h3>', '</td>'], "\n", $body));

    $mail->send();
    echo "Report sent successfully to {$recipient_email}";
    if (!empty($bcc_email)) echo " (BCC: {$bcc_email})";
    echo ".\n";
    
} catch (Exception $e) {
    echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}\n";
}
?>