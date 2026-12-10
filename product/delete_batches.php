<?php
session_start();
// Check authentication FIRST
if (!isset($_SESSION['loggedin']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../dbconn.php'; // Adjust path if needed

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_batches'])) {
    $product_id = intval($_POST['product_id']);
    $batch_ids_json = $_POST['batch_ids'];
    $batch_ids = json_decode($batch_ids_json, true);

    if (!is_array($batch_ids) || empty($batch_ids)) {
        echo json_encode(['success' => false, 'message' => 'Invalid batch IDs']);
        exit;
    }

    $deleted_count = 0;
    $conn->begin_transaction();

    try {
        foreach ($batch_ids as $bid) {
            $bid = intval($bid);
            
            // 1. Delete audit logs for this batch
            $conn->query("DELETE FROM inventory_audit WHERE batch_id = $bid");
            
            // 2. Delete the batch itself (ensuring it belongs to this product)
            $conn->query("DELETE FROM product_batches WHERE id = $bid AND product_id = $product_id");
            
            $deleted_count++;
        }

        // 3. Recalculate product totals from remaining active batches
        $tot = $conn->query("SELECT SUM(quantity) AS q, SUM(kg) AS k FROM product_batches WHERE product_id = $product_id AND status = 'active'")->fetch_assoc();
        $np = (int)($tot['q'] ?? 0);
        $nk = (float)($tot['k'] ?? 0);

        // 4. Re-sync product master from oldest active batch (FIFO)
        $next = $conn->query("
            SELECT price, purchase_price, capital_type, image_path, seller_store, expiry_date, purchase_date, measurement_type 
            FROM product_batches 
            WHERE product_id = $product_id AND status = 'active' AND (quantity > 0 OR kg > 0) 
            ORDER BY id ASC LIMIT 1
        ")->fetch_assoc();
        
        if ($next) {
            $img = !empty($next['image_path']) ? "'".$conn->real_escape_string($next['image_path'])."'" : "NULL";
            $exp = !empty($next['expiry_date']) ? "'".$conn->real_escape_string($next['expiry_date'])."'" : "NULL";
            $pur = !empty($next['purchase_date']) ? "'".$conn->real_escape_string($next['purchase_date'])."'" : "NULL";
            $sel = $conn->real_escape_string($next['seller_store']);
            
            $conn->query("
                UPDATE products SET 
                pieces=$np, kg=$nk, 
                price={$next['price']}, purchase_price={$next['purchase_price']}, 
                capital_type='{$next['capital_type']}', 
                image_path=$img, seller_store='$sel', 
                expiry_date=$exp, purchase_date=$pur, 
                measurement_type='{$next['measurement_type']}' 
                WHERE id=$product_id
            ");
        } else {
            // No active batches left, reset product to zero
            $conn->query("
                UPDATE products SET 
                pieces=0, kg=0, price=0, purchase_price=0, 
                capital_type='batch', image_path=NULL, seller_store='', 
                expiry_date=NULL, purchase_date=NULL 
                WHERE id=$product_id
            ");
        }

        $conn->commit();
        echo json_encode(['success' => true, 'deleted' => $deleted_count]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request']);
?>