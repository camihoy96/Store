<?php
session_start();
require('dbconn.php');

if (!isset($_SESSION['loggedin'])) {
    header("Location: login.php");
    exit;
}

// Fetch business settings
$systemSettings = [];
$settRes = $conn->query("SELECT setting_key, setting_value FROM system_settings");
if ($settRes) {
    while ($sRow = $settRes->fetch_assoc()) {
        $systemSettings[$sRow['setting_key']] = $sRow['setting_value'];
    }
}
$businessName = $systemSettings['business_name'] ?? 'Angel\'s Bakeshop';
date_default_timezone_set('Asia/Manila');
$exportTimestamp = time();
$exportDate = date('Y-m-d', $exportTimestamp);
$exportDateTime = date('F j, Y \a\t g:i A', $exportTimestamp);

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment;filename="products_export_'.$exportDate.'.xls"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
ob_start();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; }
        .title { font-size: 16pt; font-weight: bold; text-align: center; margin-bottom: 10px; }
        .subtitle { font-size: 14pt; text-align: center; margin-bottom: 20px; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 20px; }
        th { background-color: #2c3e50; color: white; font-weight: bold; padding: 8px; text-align: left; border: 1px solid #ddd; }
        td { padding: 6px; border: 1px solid #ddd; }
        .category-header { background-color: #e0e0e0; font-weight: bold; padding: 8px; text-align: left; font-size: 1.1em; border-bottom: 2px solid #999; border-top: 2px solid #999; }
        .report-date { text-align: right; margin-bottom: 20px; font-style: italic; }
        .side { text-align: left; margin-bottom: 20px; font-style: italic; }
        .total-row { background-color: #f2f2f2; font-weight: bold; }
        .grand-total-row { background-color: #d9d9d9; font-weight: bold; font-size: 1.1em; }
    </style>
</head>
<body>
    <div class="title"><?= htmlspecialchars($businessName) ?></div>
    <div class="subtitle">ITEMS INVENTORY REPORT</div>
    <div class="report-date">
        <h4 class="side">Balance Items:</h4>    
        Report Generated: <?= $exportDateTime ?>
    </div>
    
    <table>
        <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Category</th>
            <th>Brand</th>
            <th>Seller Store</th>
            <th>Capital Price</th>
            <th>Capital Type</th>
            <th>Price Per Item</th>
            <th>Date Added</th>
            <th>Date of Purchase</th>
            <th>Expiry Date</th>
            <th>Quantity</th>
            <th>Measurement</th>
            <th>Initial Qnty</th>
            <th>Deducted</th>
        </tr>
       <?php
// Updated Query: Fetch initial quantities from active product_batches
$query = "SELECT p.*, 
         IF(p.measurement_type = 'kg', p.kg, p.pieces) AS quantity,
         p.measurement_type,
         COALESCE((SELECT SUM(pb.initial_quantity) FROM product_batches pb WHERE pb.product_id = p.id AND pb.status = 'active'), 0) AS total_initial_qty,
         COALESCE((SELECT SUM(pb.initial_kg) FROM product_batches pb WHERE pb.product_id = p.id AND pb.status = 'active'), 0) AS total_initial_kg
         FROM products p
         ORDER BY LOWER(TRIM(p.category)), p.name ASC";
$result = $conn->query($query);

$currentCategory = '';
$displayCurrentCategory = '';
$categoryKgTotal = 0;
$categoryPiecesTotal = 0;
$categoryCapitalSum = 0;
$grandKgTotal = 0;
$grandPiecesTotal = 0;
$grandCapitalSum = 0;

while ($row = $result->fetch_assoc()):
    $capitalValue = $row['purchase_price'];
    
    $cleanCategory = strtolower(trim($row['category'] ?? ''));
    if (empty($cleanCategory)) {
        $cleanCategory = 'uncategorized';
    }
    
    $displayCategory = trim($row['category'] ?? '');
    if (empty($displayCategory)) {
        $displayCategory = 'Uncategorized';
    }

    if ($cleanCategory != $currentCategory):
        // If not first category, show category totals
        if ($currentCategory != ''):
?>
        <tr class="total-row">
            <!-- Colspan updated to 13 (Total 15 columns - 2 columns for kg/pcs) -->
            <td colspan="13"><?= strtoupper($displayCurrentCategory) ?> SUBTOTAL</td>
            <td><?= number_format($categoryKgTotal, 2) ?> kg</td>
            <td><?= number_format($categoryPiecesTotal, 0) ?> pcs</td>
        </tr>
<?php
        endif;
        
        // Reset category totals and update current category
        $currentCategory = $cleanCategory;
        $displayCurrentCategory = $displayCategory;
        $categoryKgTotal = 0;
        $categoryPiecesTotal = 0;
        $categoryCapitalSum = 0;
?>
    <tr>
        <!-- Colspan updated to 15 to span all columns -->
        <td colspan="15" class="category-header"><?= strtoupper($displayCurrentCategory) ?></td>
    </tr>
<?php endif; ?>
    
    <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['name']) ?></td>
        <td><?= htmlspecialchars($displayCategory) ?></td>
        <td><?= htmlspecialchars($row['brand']) ?></td>
        <td><?= htmlspecialchars($row['seller_store']) ?></td>
        <td><?= htmlentities('₱', ENT_COMPAT, 'UTF-8') . number_format($row['purchase_price'], 2) ?></td>
        <td><?= ($row['capital_type'] ?? 'batch') === 'unit' ? 'Per Piece' : 'Whole Batch' ?></td>
        <td><?= htmlentities('₱', ENT_COMPAT, 'UTF-8') . number_format($row['price'], 2) ?></td>
        <td><?= !empty($row['date_added']) ? date("j-M-y", strtotime($row['date_added'])) : 'N/A' ?></td>
        <td><?= !empty($row['purchase_date']) ? date("j-M-y", strtotime($row['purchase_date'])) : 'N/A' ?></td>
        <td><?= !empty($row['expiry_date']) ? date("j-M-y", strtotime($row['expiry_date'])) : 'N/A' ?></td>
        <td><?= $row['measurement_type'] == 'kg' ? number_format($row['kg'], 2) : number_format($row['pieces'], 0) ?></td>
        <td><?= $row['measurement_type'] == 'kg' ? 'kg' : 'pcs' ?></td>
        
        <?php
            // Calculate Initial Quantity and Deded Amount
            $initQty = $row['measurement_type'] == 'kg' ? (float)$row['total_initial_kg'] : (int)$row['total_initial_qty'];
            $curQty = $row['measurement_type'] == 'kg' ? (float)$row['kg'] : (int)$row['pieces'];
            $deducted = max(0, $initQty - $curQty);
        ?>
        <td><?= number_format($initQty, $row['measurement_type'] == 'kg' ? 2 : 0) ?></td>
        <td><?= $deducted > 0 ? number_format($deducted, $row['measurement_type'] == 'kg' ? 2 : 0) : '0' ?></td>
    </tr>
<?php
    // Add to category totals
    if ($row['measurement_type'] == 'kg') {
        $categoryKgTotal += $row['kg'];
        $grandKgTotal += $row['kg'];
    } else {
        $categoryPiecesTotal += $row['pieces'];
        $grandPiecesTotal += $row['pieces'];
    }
    
    $categoryCapitalSum += $row['purchase_price'];
    $grandCapitalSum += $row['purchase_price'];
    
endwhile;

// Show final category totals
if ($currentCategory != ''):
?>
<tr class="total-row">
    <td colspan="13"><?= strtoupper($displayCurrentCategory) ?> SUBTOTAL</td>
    <td><?= number_format($categoryKgTotal, 2) ?> kg</td>
    <td><?= number_format($categoryPiecesTotal, 0) ?> pcs</td>
</tr>
<?php endif; ?>
</table>

<!-- Totals Table -->
<table>
    <tr class="total-row">
        <td colspan="2">CATEGORY TOTALS</td>
        <td>Total KG</td>
        <td>Total Pieces</td>
        <td>Total Capital Sum</td>
    </tr>
    <?php
    $result->data_seek(0);
    $categoryTotals = [];
    $currentCategory = '';
    $displayCurrentCategory = '';
    
    while ($row = $result->fetch_assoc()):
        $cleanCategory = strtolower(trim($row['category'] ?? ''));
        if (empty($cleanCategory)) {
            $cleanCategory = 'uncategorized';
        }
        
        $displayCategory = trim($row['category'] ?? '');
        if (empty($displayCategory)) {
            $displayCategory = 'Uncategorized';
        }

        if ($cleanCategory != $currentCategory) {
            $currentCategory = $cleanCategory;
            $displayCurrentCategory = $displayCategory;
            $categoryTotals[$currentCategory] = [
                'display_name' => $displayCurrentCategory,
                'kg' => 0,
                'pieces' => 0,
                'capital_sum' => 0
            ];
        }
        
        if ($row['measurement_type'] == 'kg') {
            $categoryTotals[$currentCategory]['kg'] += $row['kg'];
        } else {
            $categoryTotals[$currentCategory]['pieces'] += $row['pieces'];
        }
        
        $categoryTotals[$currentCategory]['capital_sum'] += $row['purchase_price'];
    endwhile;
    
    foreach ($categoryTotals as $cleanCat => $totals):
    ?>
    <tr>
        <td colspan="2"><?= strtoupper($totals['display_name']) ?></td>
        <td><?= number_format($totals['kg'], 2) ?> kg</td>
        <td><?= number_format($totals['pieces'], 0) ?> pcs</td>
        <td>₱<?= number_format($totals['capital_sum'], 2) ?></td>
    </tr>
    <?php endforeach; ?>
    
    <!-- Grand Total Row -->
    <tr class="grand-total-row">
        <td colspan="2">GRAND TOTAL</td>
        <td><?= number_format($grandKgTotal, 2) ?> kg</td>
        <td><?= number_format($grandPiecesTotal, 0) ?> pcs</td>
        <td>₱<?= number_format($grandCapitalSum, 2) ?></td>
    </tr>
</table>  
    <div style="text-align: center; font-style: italic; margin-top: 20px;">
        End of Report
    </div>
</body>
</html>
<?php
ob_end_flush();
exit;
?>