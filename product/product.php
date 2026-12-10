<?php
ob_start();
$pageTitle = 'Products';
require_once __DIR__ . '/../include/admin_header.php';
require_once __DIR__ . '/../send_instant_alert.php';
function readInitial($key, $fallback, $isKg) {
    // Treat missing OR empty string as "not provided"
    if (!isset($_POST[$key]) || $_POST[$key] === '') {
        return $isKg ? (float)$fallback : (int)$fallback;
    }
    return $isKg ? (float)$_POST[$key] : (int)$_POST[$key];
}
function cleanDate($val) {
    if (empty($val) || $val === 'N/A' || $val === '0000-00-00') return null;
    $d = DateTime::createFromFormat('Y-m-d', $val);
    return ($d && $d->format('Y-m-d') === $val) ? $val : null;
}
/* ═══════ AUTO-MOVE EXPIRED BATCHES (RUN ON PAGE LOAD) ════════════════ */
function moveExpiredBatches($conn) {
    $today = date('Y-m-d');
    $expiringBatches = $conn->query("
        SELECT * FROM product_batches
WHERE status IN ('active', 'soldout')
  AND expiry_date IS NOT NULL
  AND expiry_date <= '$today'
    ");
    while ($batch = $expiringBatches->fetch_assoc()) {
        // 1) Copy into expired_products
     $stmt = $conn->prepare("
    INSERT INTO expired_products
    (batch_id, product_id, code, name, category, brand, seller_store,
     purchase_price, capital_type, price, quantity, kg,
     initial_quantity, initial_kg, measurement_type,
     purchase_date, expiry_date, expired_date, days_expired, batch_date)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$expired_date  = $today;
$days_expired  = max(0, (int)((strtotime($today) - strtotime($batch['expiry_date'])) / 86400));

// batch-whole values (fall back to current qty if legacy batch has 0/NULL)
$init_qty = isset($batch['initial_quantity']) && $batch['initial_quantity'] !== null
    ? (int)$batch['initial_quantity']
    : (int)$batch['quantity'];
$init_kg  = isset($batch['initial_kg']) && $batch['initial_kg'] !== null
    ? (float)$batch['initial_kg']
    : (float)$batch['kg'];
// Safety: never less than current
if ($init_qty < (int)$batch['quantity']) $init_qty = (int)$batch['quantity'];
if ($init_kg  < (float)$batch['kg'])       $init_kg  = (float)$batch['kg'];

$stmt->bind_param(
    "iisssssdsdidssssis" . "is",
    // ── original 18 ──
    $batch['id'], $batch['product_id'], $batch['code'], $batch['name'],
    $batch['category'], $batch['brand'], $batch['seller_store'],
    $batch['purchase_price'], $batch['capital_type'], $batch['price'],
    $batch['quantity'], $batch['kg'],
    $init_qty, $init_kg,                       // ← the 2 new ones
    $batch['measurement_type'],
    $batch['purchase_date'], $batch['expiry_date'],
    $expired_date, $days_expired, $batch['batch_date']
);
       $stmt->execute();
if ($stmt->errno) {
    error_log("expired_products insert failed for batch {$batch['id']}: {$stmt->error}");
    $stmt->close();
    continue; // do NOT flip status if copy failed
}

        // 2) Flip the batch to expired
        $conn->query("UPDATE product_batches SET status = 'expired' WHERE id = " . (int)$batch['id']);
sendInstantAlert($conn, 'Expired', $batch['name'], $batch['code'], $batch['category'], $batch['quantity'], $batch['measurement_type']);
        // 3) Log audit
$audit = $conn->prepare("
INSERT INTO inventory_audit
(batch_id, product_id, action, previous_quantity, new_quantity, initial_quantity, initial_kg, notes)
VALUES (?, ?, 'expired_moved', ?, 0, ?, ?, ?)
");
$qty   = $batch['measurement_type'] === 'kg' ? 0 : $batch['quantity'];
$notes = "Expired batch moved to expired_products. Expiry: {$batch['expiry_date']}";
$audit->bind_param("iiidds", $batch['id'], $batch['product_id'], $qty, $batch['initial_quantity'], $batch['initial_kg'], $notes);
$audit->execute();
$audit->close();

        // 4) Re-sync product master to whatever active batch survives
        $pid  = (int)$batch['product_id'];
        $next = $conn->query("
            SELECT price, purchase_price, image_path, seller_store,
                   expiry_date, purchase_date, measurement_type
            FROM product_batches
            WHERE product_id = $pid AND status = 'active' AND (quantity > 0 OR kg > 0)
            ORDER BY id ASC LIMIT 1
        ")->fetch_assoc();

        $tot = $conn->query("
            SELECT SUM(quantity) AS q, SUM(kg) AS k
            FROM product_batches
            WHERE product_id = $pid AND status = 'active'
        ")->fetch_assoc();
        $np = (int)($tot['q'] ?? 0);
        $nk = (float)($tot['k'] ?? 0);

        if ($next) {
            $img = !empty($next['image_path'])    ? "'".$conn->real_escape_string($next['image_path'])."'"    : "NULL";
            $exp = !empty($next['expiry_date'])   ? "'".$conn->real_escape_string($next['expiry_date'])."'"   : "NULL";
            $pur = !empty($next['purchase_date']) ? "'".$conn->real_escape_string($next['purchase_date'])."'" : "NULL";
            $sel = $conn->real_escape_string($next['seller_store']);
            $conn->query("
                UPDATE products SET
                    pieces=$np, kg=$nk,
                    price={$next['price']}, purchase_price={$next['purchase_price']},
                    image_path=$img, seller_store='$sel',
                    expiry_date=$exp, purchase_date=$pur,
                    measurement_type='{$next['measurement_type']}'
                WHERE id=$pid
            ");
        } else {
            $conn->query("
                UPDATE products SET
                    pieces = 0,
                    kg = 0,
                    price = 0,
                    purchase_price = 0,
                    image_path = NULL,
                    seller_store = '',
                    expiry_date = NULL,
                    purchase_date = NULL
                WHERE id = $pid
            ");
        }
    }
}
// Auto-clean soldout batches (after 3 days)
function cleanSoldoutBatches($conn) {
    $cutoff = date('Y-m-d H:i:s', strtotime('-2 months'));
    $conn->query("
        DELETE FROM product_batches 
        WHERE status = 'soldout' 
          AND soldout_at IS NOT NULL
          AND soldout_at <= '$cutoff'
          AND quantity = 0 
          AND kg = 0
    ");
}
// Run maintenance functions
moveExpiredBatches($conn);
cleanSoldoutBatches($conn);

/* ═══════ HANDLE POST ═══════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle edit product (update product details)
    if (isset($_POST['update_product'])) {
        $id = intval($_POST['product_id']);
        $name = trim($_POST['name']);
        $dupStmt = $conn->prepare(
            "SELECT id, name FROM products WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) AND id <> ? LIMIT 1"
        );
        $dupStmt->bind_param("si", $name, $id);
        $dupStmt->execute();
        $dupRow = $dupStmt->get_result()->fetch_assoc();
        $dupStmt->close();

        if ($dupRow) {
            $_SESSION['swal'] = [
                'type'  => 'error',
                'title' => 'Name Already Used',
                'text'  => "Another product (id #{$dupRow['id']}) is already named \"{$dupRow['name']}\". Please choose a different name."
            ];
            header("Location: product.php");
            exit;
        }
        $batch_id = intval($_POST['edit_batch_id'] ?? 0);
        $category = $conn->real_escape_string($_POST['category']);
        $brand = $conn->real_escape_string($_POST['brand']);
        $price = floatval($_POST['price']);
        $mtype = $_POST['edit_measurement'] ?? 'pieces';
$quantity = ($mtype === 'pieces') ? intval($_POST['pieces']) : 0;
$kg_val   = ($mtype === 'kg')     ? floatval($_POST['kg'])   : 0;
// NEW: independent batch-whole quantities
$edit_initial_qty = ($mtype === 'pieces') ? readInitial('initial_pieces', $quantity, false) : 0;
$edit_initial_kg  = ($mtype === 'kg')     ? readInitial('initial_kg',     $kg_val,   true)  : 0;
// Safety: batch-whole can never be less than current stock
if ($edit_initial_qty < $quantity) $edit_initial_qty = $quantity;
if ($edit_initial_kg  < $kg_val)   $edit_initial_kg  = $kg_val;
        $purchase_price = floatval($_POST['purchase_price']);
        $capital_type = ($_POST['edit_capital_type'] ?? 'batch') === 'unit' ? 'unit' : 'batch';
        $seller_store = $conn->real_escape_string($_POST['seller_store']);
        $purchase_date = cleanDate($_POST['purchase_date'] ?? '') ?: null;
$expiry_date   = (($_POST['edit_expiry_status'] ?? 'has_date') === 'na') ? null : cleanDate($_POST['expiry_date'] ?? '');
        $name = $conn->real_escape_string(trim($_POST['name']));
        // Handle image upload
        $product_image = null;
        if (isset($_FILES['edit_image_path']) && $_FILES['edit_image_path']['error'] === UPLOAD_ERR_OK) {
            $dir = __DIR__.'/../uploads/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fn = uniqid('prod_', true) . '.' . strtolower(pathinfo($_FILES['edit_image_path']['name'], PATHINFO_EXTENSION));
            if (move_uploaded_file($_FILES['edit_image_path']['tmp_name'], $dir . $fn)) {
                $product_image = 'uploads/' . $fn;
                $old_img = $conn->query("SELECT image_path FROM products WHERE id = $id")->fetch_assoc();
                if (!empty($old_img['image_path']) && file_exists(__DIR__.'/../'.$old_img['image_path'])) {
                    unlink(__DIR__.'/../'.$old_img['image_path']);
                }
            }
        }
        // ── 1) Update the batch record FIRST (source of truth) ──
       $updateBatchSql = "UPDATE product_batches SET
    name='$name', category='$category', brand='$brand', price=$price,
    purchase_price=$purchase_price, capital_type='$capital_type', seller_store='$seller_store',
    purchase_date=".($purchase_date ? "'$purchase_date'" : "NULL").",
    expiry_date=".($expiry_date ? "'$expiry_date'" : "NULL").",
    quantity=$quantity, kg=$kg_val,
    initial_quantity=$edit_initial_qty, initial_kg=$edit_initial_kg,
    measurement_type='$mtype'";

        if ($product_image) {
            $updateBatchSql .= ", image_path='$product_image'";
        }

        if ($batch_id > 0) {
            $updateBatchSql .= " WHERE id = $batch_id AND product_id = $id";
        } else {
            $updateBatchSql .= " WHERE product_id=$id AND status='active' ORDER BY id ASC LIMIT 1";
        }
        $conn->query($updateBatchSql);

        // ── 2) Recompute product-level totals from ALL active batches ──
        $tot = $conn->query("
            SELECT SUM(quantity) AS q, SUM(kg) AS k
            FROM product_batches
            WHERE product_id = $id AND status = 'active'
        ")->fetch_assoc();
        $np = (int)($tot['q'] ?? 0);
        $nk = (float)($tot['k'] ?? 0);

        // ── 3) Re-sync product master from oldest active batch (FIFO) ──
        $next = $conn->query("
            SELECT price, purchase_price, capital_type, image_path, seller_store,
                   expiry_date, purchase_date, measurement_type
            FROM product_batches
            WHERE product_id = $id AND status = 'active' AND (quantity > 0 OR kg > 0)
            ORDER BY id ASC LIMIT 1
        ")->fetch_assoc();

        $img = !empty($next['image_path'])    ? "'".$conn->real_escape_string($next['image_path'])."'"    : "NULL";
        $exp = !empty($next['expiry_date'])   ? "'".$conn->real_escape_string($next['expiry_date'])."'"   : "NULL";
        $pur = !empty($next['purchase_date']) ? "'".$conn->real_escape_string($next['purchase_date'])."'" : "NULL";

        if ($next) {
            $sel = $conn->real_escape_string($next['seller_store']);
            $conn->query("
                UPDATE products SET
                    name='$name', category='$category', brand='$brand',
                    pieces=$np, kg=$nk,
                    price={$next['price']}, purchase_price={$next['purchase_price']},
                    capital_type='{$next['capital_type']}',
                    image_path=$img, seller_store='$sel',
                    expiry_date=$exp, purchase_date=$pur,
                    measurement_type='{$next['measurement_type']}'
                WHERE id=$id
            ");
        } else {
            $conn->query("
                UPDATE products SET
                    name='$name', category='$category', brand='$brand',
                    pieces=$np, kg=$nk
                WHERE id=$id
            ");
        }

        if ($product_image) {
            $conn->query("UPDATE products SET image_path='$product_image' WHERE id=$id");
        }

        $_SESSION['swal'] = ['type'=>'success', 'title'=>'Updated!', 'text'=>'Product updated successfully.'];
        header("Location: product.php");
        exit;
    }

  // Handle new product addition
if (isset($_POST['add_product'])) {
    $r = $conn->query("SELECT MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)) AS mc FROM products")->fetch_assoc();
    $code = 'P'.(($r['mc'] ?? 0) + 1);
    $name_check = trim($_POST['name']);
$check_stmt = $conn->prepare(
    "SELECT p.id, p.name, p.code 
     FROM products p 
     INNER JOIN product_batches pb ON p.id = pb.product_id 
     WHERE LOWER(TRIM(p.name)) = LOWER(TRIM(?)) 
     AND pb.status = 'active' 
     LIMIT 1"
);
    $check_stmt->bind_param("s", $name_check);
    $check_stmt->execute();
    $existing = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if ($existing) {
        $_SESSION['swal'] = [
            'type'  => 'warning',
            'title' => '⚠️ Product Already Exists',
            'text'  => "A product named \"{$existing['name']}\" ({$existing['code']}) already exists. Please use the Restock button on that product instead of adding a duplicate."
        ];
        header("Location: product.php");
        exit;
    }
    
    $name = $conn->real_escape_string($_POST['name']);
    $brand = $conn->real_escape_string($_POST['brand'] ?? '');
    $category = $conn->real_escape_string($_POST['category']);
    $seller = $conn->real_escape_string($_POST['seller']);
    $purchase_price = floatval($_POST['purchase_price']);
    $capital_type = ($_POST['capital_type'] ?? 'batch') === 'unit' ? 'unit' : 'batch';
    $price = floatval($_POST['price']);
    $purchase_date = cleanDate($_POST['purchase_date'] ?? '') ?: date('Y-m-d');
    $expiry_date   = (($_POST['expiry_status'] ?? 'has_date') === 'na') ? null : cleanDate($_POST['expiry_date'] ?? '');
    $mtype    = ($_POST['measurement'] == 'kg') ? 'kg' : 'pieces';
    $quantity = ($mtype == 'pieces') ? intval($_POST['pieces']) : 0;
    $kg_val   = ($mtype == 'kg')     ? floatval($_POST['kg'])   : 0;
    
    // NEW: independent batch-whole quantities
    $initial_qty_in = ($mtype == 'pieces') ? readInitial('initial_pieces', $quantity, false) : 0;
    $initial_kg_in  = ($mtype == 'kg')     ? readInitial('initial_kg',     $kg_val,   true)  : 0;
    
    // Safety: batch-whole can never be less than current stock
    if ($initial_qty_in < $quantity) $initial_qty_in = $quantity;
    if ($initial_kg_in  < $kg_val)   $initial_kg_in  = $kg_val;

    $product_image = null;
    if (isset($_FILES['image_path']) && $_FILES['image_path']['error'] === UPLOAD_ERR_OK) {
        $dir = __DIR__.'/../uploads/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fn = uniqid('prod_', true) . '.' . strtolower(pathinfo($_FILES['image_path']['name'], PATHINFO_EXTENSION));
        if (move_uploaded_file($_FILES['image_path']['tmp_name'], $dir . $fn)) {
            $product_image = 'uploads/' . $fn;
        }
    }
    
    $sql = "INSERT INTO products
    (code, name, category, brand, seller_store,
    purchase_price, capital_type, price, pieces, kg, measurement_type,
    purchase_date, expiry_date, image_path)
    VALUES ('$code', '$name', '$category', '$brand', '$seller',
    $purchase_price, '$capital_type', $price, $quantity, $kg_val, '$mtype',
    ".($purchase_date ? "'$purchase_date'" : "NULL").",
    ".($expiry_date ? "'$expiry_date'" : "NULL").",
    ".($product_image ? "'$product_image'" : "NULL").")";
    
    if ($conn->query($sql)) {
        $product_id = $conn->insert_id;
        $batch_sql = "INSERT INTO product_batches
        (product_id, code, name, category, brand, seller_store,
        purchase_price, capital_type, price, quantity, kg,
        initial_quantity, initial_kg,
        measurement_type,
        purchase_date, expiry_date, image_path, status)
        VALUES ($product_id, '$code', '$name', '$category', '$brand', '$seller',
        $purchase_price, '$capital_type', $price, $quantity, $kg_val,
        $initial_qty_in, $initial_kg_in,
        '$mtype',
        ".($purchase_date ? "'$purchase_date'" : "NULL").",
        ".($expiry_date ? "'$expiry_date'" : "NULL").",
        ".($product_image ? "'$product_image'" : "NULL").", 'active')";
        
        if (!$conn->query($batch_sql)) {
            error_log("batch_sql failed: " . $conn->error);
            $conn->query("DELETE FROM products WHERE id = $product_id");
            $_SESSION['swal'] = ['type'=>'error', 'title'=>'Error', 'text'=>'Batch insert failed: ' . $conn->error];
        } else {
            $batch_id = $conn->insert_id;
            $audit_sql = "INSERT INTO inventory_audit
            (batch_id, product_id, action, new_quantity, new_kg, initial_quantity, initial_kg, seller_store, purchase_price, notes)
            VALUES ($batch_id, $product_id, 'restock', $quantity, $kg_val, $initial_qty_in, $initial_kg_in, '$seller', $purchase_price, 'Initial product creation')";
            $conn->query($audit_sql);
            $_SESSION['swal'] = ['type'=>'success', 'title'=>'Added!', 'text'=>'Product added successfully with batch tracking.'];
        }
    } else {
        $_SESSION['swal'] = ['type'=>'error', 'title'=>'Error', 'text'=>$conn->error];
    }
    
    header("Location: product.php");
    exit;
}
    // Handle restock (new batch arrival)
    if (isset($_POST['restock_product'])) {
        $product_id = intval($_POST['product_id']);
        $seller = $conn->real_escape_string($_POST['restock_seller']);
        $purchase_price = floatval($_POST['restock_purchase_price']);
        $capital_type = ($_POST['restock_capital_type'] ?? 'batch') === 'unit' ? 'unit' : 'batch';
        $price = floatval($_POST['restock_price']);
        $purchase_date = cleanDate($_POST['restock_purchase_date'] ?? '') ?: date('Y-m-d');
        $expiry_date   = (($_POST['restock_expiry_status'] ?? 'has_date') === 'na') ? null : cleanDate($_POST['restock_expiry_date'] ?? '');
        $mtype    = $_POST['restock_measurement'] ?? 'pieces';
        $quantity = ($mtype == 'pieces') ? intval($_POST['restock_pieces']) : 0;
$kg_val   = ($mtype == 'kg')     ? floatval($_POST['restock_kg'])   : 0;
// NEW: independent batch-whole quantities for this new batch
$restock_initial_qty = ($mtype == 'pieces') ? readInitial('restock_initial_pieces', $quantity, false) : 0;
$restock_initial_kg  = ($mtype == 'kg')     ? readInitial('restock_initial_kg',     $kg_val,   true)  : 0;
// Safety: batch-whole can never be less than current stock
if ($restock_initial_qty < $quantity) $restock_initial_qty = $quantity;
if ($restock_initial_kg  < $kg_val)   $restock_initial_kg  = $kg_val;
        $product = $conn->query("SELECT code, name, category, brand, image_path FROM products WHERE id = $product_id")->fetch_assoc();
        if (!$product) {
            $_SESSION['swal'] = ['type'=>'error', 'title'=>'Error', 'text'=>'Product not found!'];
            header("Location: product.php");
            exit;
        }

        $batch_sql = "INSERT INTO product_batches 
(product_id, code, name, category, brand, seller_store, 
 purchase_price, capital_type, price, quantity, kg, 
 initial_quantity, initial_kg,
 measurement_type, 
 purchase_date, expiry_date, image_path, status)
VALUES ($product_id, '{$product['code']}', '{$product['name']}', 
        '{$product['category']}', '{$product['brand']}', '$seller',
        $purchase_price, '$capital_type', $price,
        $quantity, $kg_val,
$restock_initial_qty, $restock_initial_kg,
        '$mtype',
        ".($purchase_date ? "'$purchase_date'" : "NULL").", 
        ".($expiry_date ? "'$expiry_date'" : "NULL").", 
        ".($product['image_path'] ? "'{$product['image_path']}'" : "NULL").", 'active')";

        if ($conn->query($batch_sql)) {
            $batch_id = $conn->insert_id;

            // Recompute product-level totals
            $total = $conn->query("
                SELECT SUM(quantity) as total_qty, SUM(kg) as total_kg 
                FROM product_batches 
                WHERE product_id = $product_id AND status = 'active'
            ")->fetch_assoc();

            $new_qty = (int)($total['total_qty'] ?? 0);
            $new_kg = (float)($total['total_kg'] ?? 0);

            $conn->query("UPDATE products SET pieces = $new_qty, kg = $new_kg WHERE id = $product_id");

            // ── BUG F FIX: Re-sync master fields from oldest active batch (FIFO) ──
            // Mirrors sell_batch logic so price/seller/expiry stay correct
            // when restocking a product whose previous batches sold out.
            $nextBatch = $conn->query("
                SELECT price, purchase_price, capital_type, image_path, seller_store,
                       expiry_date, purchase_date, measurement_type
                FROM product_batches
                WHERE product_id = $product_id
                  AND status = 'active'
                  AND (quantity > 0 OR kg > 0)
                ORDER BY id ASC
                LIMIT 1
            ")->fetch_assoc();

            if ($nextBatch) {
                $img = !empty($nextBatch['image_path'])
                    ? "'" . $conn->real_escape_string($nextBatch['image_path']) . "'" : "NULL";
                $exp = !empty($nextBatch['expiry_date'])
                    ? "'" . $conn->real_escape_string($nextBatch['expiry_date']) . "'" : "NULL";
                $pur = !empty($nextBatch['purchase_date'])
                    ? "'" . $conn->real_escape_string($nextBatch['purchase_date']) . "'" : "NULL";
                $sel = $conn->real_escape_string($nextBatch['seller_store']);

                $conn->query("
                    UPDATE products SET
                        price = {$nextBatch['price']},
                        purchase_price = {$nextBatch['purchase_price']},
                        capital_type = '{$nextBatch['capital_type']}',
                        image_path = $img,
                        seller_store = '$sel',
                        expiry_date = $exp,
                        purchase_date = $pur,
                        measurement_type = '{$nextBatch['measurement_type']}'
                    WHERE id = $product_id
                ");
            }

            // Log audit
$audit_sql = "INSERT INTO inventory_audit
(batch_id, product_id, action, new_quantity, new_kg, initial_quantity, initial_kg, seller_store, purchase_price, notes)
VALUES ($batch_id, $product_id, 'restock', $quantity, $kg_val, $restock_initial_qty, $restock_initial_kg, '$seller', $purchase_price, 'New stock arrival')";
$conn->query($audit_sql);

            $_SESSION['swal'] = ['type'=>'success', 'title'=>'Restocked!', 'text'=>'New batch added successfully.'];
        } else {
            $_SESSION['swal'] = ['type'=>'error', 'title'=>'Error', 'text'=>$conn->error];
        }

        header("Location: product.php"); 
        exit;
    }

    // Handle selling/deducting from specific batch
    if (isset($_POST['sell_batch'])) {
        $batch_id = intval($_POST['batch_id']);
        $product_id = intval($_POST['product_id']);
        $sell_qty = intval($_POST['sell_quantity']);

        if ($batch_id === 0) {
            $batch = $conn->query("
                SELECT * FROM product_batches
                WHERE product_id = $product_id AND status = 'active' AND (quantity > 0 OR kg > 0)
                ORDER BY id ASC
                LIMIT 1
            ")->fetch_assoc();
            if ($batch) $batch_id = $batch['id'];
        } else {
            $batch = $conn->query("
                SELECT * FROM product_batches
                WHERE id = $batch_id AND product_id = $product_id
            ")->fetch_assoc();
        }

        if (!$batch) {
            $_SESSION['swal'] = ['type'=>'error', 'title'=>'Error', 'text'=>'No active batch found!'];
            header("Location: product.php");
            exit;
        }

        // ── BUG D FIX: Over-sell guard ──
        $available = ($batch['measurement_type'] == 'pieces')
            ? (int)$batch['quantity']
            : (float)$batch['kg'];

        if ($sell_qty <= 0) {
            $_SESSION['swal'] = ['type'=>'error', 'title'=>'Invalid Quantity', 'text'=>'Enter a quantity greater than 0.'];
            header("Location: product.php"); exit;
        }

        if ($sell_qty > $available) {
            $_SESSION['swal'] = [
                'type'  => 'error',
                'title' => 'Insufficient Stock',
                'text'  => "Only {$available} " . ($batch['measurement_type']=='pieces'?'pcs':'kg') . " left in this batch."
            ];
            header("Location: product.php"); exit;
        }

        if ($batch['measurement_type'] == 'pieces') {
            $new_qty = max(0, $batch['quantity'] - $sell_qty);
            $new_kg = 0;
            $conn->query("UPDATE product_batches SET quantity = $new_qty WHERE id = $batch_id");
        } else {
            $new_kg = max(0, $batch['kg'] - floatval($sell_qty));
            $new_qty = 0;
            $conn->query("UPDATE product_batches SET kg = $new_kg WHERE id = $batch_id");
        }

        if ($new_qty == 0 && $new_kg == 0) {
            $conn->query("UPDATE product_batches SET status='soldout', soldout_at=NOW() WHERE id = $batch_id");
        }
$qtySold = ($batch['measurement_type'] == 'pieces') ? $batch['initial_quantity'] : $batch['initial_kg'];
sendInstantAlert($conn, 'Soldout', $batch['name'], $batch['code'], $batch['category'], $qtySold, $batch['measurement_type']);
        // Recalculate product-level stock from all ACTIVE batches
        $total_qty = $conn->query("
            SELECT SUM(quantity) as total_qty, SUM(kg) as total_kg
            FROM product_batches
            WHERE product_id = $product_id AND status = 'active'
        ")->fetch_assoc();

        $new_pieces = (int)($total_qty['total_qty'] ?? 0);
        $new_kg_total = (float)($total_qty['total_kg'] ?? 0);

        // Sync product master to next active batch (FIFO)
        $nextBatch = $conn->query("
            SELECT price, purchase_price, capital_type, image_path, seller_store,
                   expiry_date, purchase_date, measurement_type
            FROM product_batches
            WHERE product_id = $product_id
              AND status = 'active'
              AND (quantity > 0 OR kg > 0)
            ORDER BY id ASC
            LIMIT 1
        ")->fetch_assoc();

        if ($nextBatch) {
            $img = !empty($nextBatch['image_path'])
                ? "'" . $conn->real_escape_string($nextBatch['image_path']) . "'" : "NULL";
            $exp = !empty($nextBatch['expiry_date'])
                ? "'" . $conn->real_escape_string($nextBatch['expiry_date']) . "'" : "NULL";
            $pur = !empty($nextBatch['purchase_date'])
                ? "'" . $conn->real_escape_string($nextBatch['purchase_date']) . "'" : "NULL";
            $sel = $conn->real_escape_string($nextBatch['seller_store']);

            $conn->query("
                UPDATE products SET
                    pieces         = $new_pieces,
                    kg             = $new_kg_total,
                    price          = {$nextBatch['price']},
                    purchase_price = {$nextBatch['purchase_price']},
                    capital_type   = '{$nextBatch['capital_type']}',
                    image_path     = $img,
                    seller_store   = '$sel',
                    expiry_date    = $exp,
                    purchase_date  = $pur,
                    measurement_type = '{$nextBatch['measurement_type']}'
                WHERE id = $product_id
            ");
        } else {
            $conn->query("
                UPDATE products SET
                    pieces = $new_pieces,
                    kg     = $new_kg_total
                WHERE id = $product_id
            ");
        }

        // ── BUG E FIX: Audit log with correct previous/new semantics ──
        $prev_qty_log = ($batch['measurement_type'] == 'pieces') ? (int)$batch['quantity'] : 0;
        $new_qty_log  = ($batch['measurement_type'] == 'pieces') ? (int)$new_qty        : 0;
        $prev_kg_log  = ($batch['measurement_type'] == 'kg')     ? (float)$batch['kg']  : 0;
        $new_kg_log   = ($batch['measurement_type'] == 'kg')     ? (float)$new_kg       : 0;

        $notes = "Sold {$sell_qty} " . ($batch['measurement_type'] == 'pieces' ? 'pieces' : 'kg');

        $audit = $conn->prepare("
INSERT INTO inventory_audit
(batch_id, product_id, action, previous_quantity, new_quantity, previous_kg, new_kg, initial_quantity, initial_kg, notes)
VALUES (?, ?, 'sold', ?, ?, ?, ?, ?, ?, ?)
");
$audit->bind_param("iiiidddds",
$batch_id, $product_id,
$prev_qty_log, $new_qty_log,
$prev_kg_log, $new_kg_log,
$batch['initial_quantity'], $batch['initial_kg'],
$notes
);
$audit->execute();
$audit->close();

        $_SESSION['swal'] = ['type'=>'success', 'title'=>'Sold!', 'text'=>'Stock deducted successfully.'];
        header("Location: product.php"); 
        exit;
    }
}

/* ═══════ EXISTING PRODUCT NAMES (for duplicate detection in JS) ═══════ */
$existingNames = [];
$nameQuery = $conn->query("SELECT id, code, name FROM products");
if ($nameQuery) {
    while ($n = $nameQuery->fetch_assoc()) {
        $existingNames[] = [
            'id'   => (int)$n['id'],
            'code' => $n['code'],
            'name' => $n['name'],
        ];
    }
}
/* ═══════ FETCH LOW STOCK THRESHOLDS FROM SETTINGS ══════════════════════ */
$sysSettings = [];
$settingsRes = $conn->query("SELECT setting_key, setting_value FROM system_settings");
if ($settingsRes) {
    while ($s = $settingsRes->fetch_assoc()) {
        $sysSettings[$s['setting_key']] = $s['setting_value'];
    }
}
$lowStockPieces = (int)($sysSettings['low_stock_threshold_pieces'] ?? 20);
$lowStockKg     = (float)($sysSettings['low_stock_threshold_kg'] ?? 20.0);

/* ═══════ ALERT DATA ═════════════════════════════════════════════════════ */
$today = date('Y-m-d');
$warn3m = date('Y-m-d', strtotime('+3 months'));
$fiveDaysFromNow = date('Y-m-d', strtotime('+5 days'));
$viewMode = $_GET['view'] ?? 'active';
$activeCat = $_GET['cat'] ?? 'all';
$page = 1;
$limit = 10000; // Set a high limit to fetch and show ALL products
$offset = 0;

if ($viewMode === 'expired') {
    $expiredWhere = '';
    if ($activeCat === 'uncategorized') {
        $expiredWhere = "WHERE (category = '' OR category IS NULL)";
    } elseif ($activeCat !== 'all') {
        $escapedCat = $conn->real_escape_string($activeCat);
        $expiredWhere = "WHERE category = '$escapedCat'";
    }

    $countRow = $conn->query("SELECT COUNT(*) AS c FROM expired_products $expiredWhere")->fetch_assoc();
    $countForCat = (int)($countRow['c'] ?? 0);
    $totalPages = max(1, ceil($countForCat / $limit));

        $expiredRes = $conn->query("
        SELECT * FROM expired_products
        $expiredWhere
        ORDER BY expired_date DESC
        LIMIT $offset, $limit
    ");
    $activeBatches = $expiredRes ? $expiredRes->fetch_all(MYSQLI_ASSOC) : [];

    $expiredBatches = $activeBatches; // for the count display
    $lowStockBatches = $expiringBatches = $lowStockItems = $outOfStockItems = $expiringItems = [];
        $expiredItems = $activeBatches;
} elseif ($viewMode === 'soldout') {

    // ── SOLD OUT VIEW ────────────────────────────────────────────────
    $soldoutWhere = "WHERE b.status = 'soldout'";
    if ($activeCat === 'uncategorized') {
        $soldoutWhere .= " AND (p.category = '' OR p.category IS NULL)";
    } elseif ($activeCat !== 'all') {
        $escapedCat = $conn->real_escape_string($activeCat);
        $soldoutWhere .= " AND p.category = '$escapedCat'";
    }

    $soldoutQuery = "
        SELECT
            b.id,
            b.product_id,
            b.code,
            b.name,
            b.category,
            b.brand,
            b.seller_store,
            b.purchase_price,
            b.capital_type,
            b.price,
            b.quantity,
            b.kg,
            b.initial_quantity,
            b.initial_kg,
            b.measurement_type,
            b.purchase_date,
            b.expiry_date,
            b.image_path,
            b.status,
            b.soldout_at,
            DATEDIFF(CURDATE(), DATE(b.soldout_at)) AS days_since_soldout
        FROM product_batches b
        INNER JOIN products p ON b.product_id = p.id
        $soldoutWhere
        ORDER BY b.soldout_at DESC, b.id DESC
    ";

    $soldoutRes = $conn->query($soldoutQuery);
    if (!$soldoutRes) {
        error_log("Soldout query error: " . $conn->error);
        $soldoutBatches = [];
    } else {
        $soldoutBatches = $soldoutRes->fetch_all(MYSQLI_ASSOC);
    }

    $countForCat  = count($soldoutBatches);
    $totalPages   = max(1, (int)ceil($countForCat / $limit));

    // Keep these populated so the summary strip / alerts button don't fatal
    $activeBatches   = [];
    $expiredBatches  = [];
    $lowStockBatches = $expiringBatches = $lowStockItems = $outOfStockItems = $expiringItems = $expiredItems = [];

} else {
    $categoryWhere = '';
    if ($activeCat === 'uncategorized') {
        $categoryWhere = "AND (p.category = '' OR p.category IS NULL)";
    } elseif ($activeCat !== 'all') {
        $escapedCat = $conn->real_escape_string($activeCat);
        $categoryWhere = "AND p.category = '$escapedCat'";
    }
$countQuery = "
SELECT COUNT(DISTINCT p.id) as total
FROM products p
WHERE (
    p.id IN (SELECT DISTINCT product_id FROM product_batches WHERE status = 'active')
    OR NOT EXISTS (SELECT 1 FROM product_batches WHERE product_id = p.id)
)
$categoryWhere
";
    $countResult = $conn->query($countQuery);
    $countForCat = $countResult ? (int)$countResult->fetch_assoc()['total'] : 0;
    $totalPages = ceil($countForCat / $limit);
    
     $query = "
SELECT
p.id AS product_id,
p.code,
p.name,
p.capital_type,
p.category,
p.brand,
p.seller_store,
p.purchase_price,
p.price,
p.measurement_type,
p.pieces,
p.kg,
p.image_path,
p.purchase_date,
p.expiry_date,
COALESCE((SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_quantity,
COALESCE((SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_kg,
COALESCE((SELECT SUM(initial_quantity) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_initial_qty,
COALESCE((SELECT SUM(initial_kg) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_initial_kg,
(SELECT MAX(expiry_date) FROM product_batches WHERE product_id = p.id AND status = 'active') AS latest_expiry_date,
(SELECT MIN(expiry_date) FROM product_batches WHERE product_id = p.id AND status = 'active' AND expiry_date IS NOT NULL) AS nearest_expiry_date,
(SELECT COUNT(*) FROM product_batches WHERE product_id = p.id AND status = 'active') AS batch_count,
DATEDIFF((SELECT MIN(expiry_date) FROM product_batches WHERE product_id = p.id AND status = 'active' AND expiry_date IS NOT NULL), CURDATE()) as days_remaining
FROM products p
WHERE (
    p.id IN (SELECT DISTINCT product_id FROM product_batches WHERE status = 'active')
    OR NOT EXISTS (SELECT 1 FROM product_batches WHERE product_id = p.id)
)
$categoryWhere
ORDER BY p.id DESC
LIMIT $offset, $limit
";
    $result = $conn->query($query);
    
    if (!$result) {
        error_log("SQL Error: " . $conn->error);
        $activeBatches = [];
    } else {
        $activeBatches = $result->fetch_all(MYSQLI_ASSOC);
    }
    
    $lowStockQuery = "
SELECT
p.*,
COALESCE((SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_quantity,
COALESCE((SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_kg
FROM products p
WHERE p.id IN (SELECT DISTINCT product_id FROM product_batches WHERE status = 'active')
$categoryWhere
AND ((p.measurement_type = 'pieces' AND (SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active') > 0 
AND (SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active') <= $lowStockPieces) 
OR (p.measurement_type = 'kg' AND (SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active') > 0 
AND (SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active') <= $lowStockKg))
ORDER BY 
CASE WHEN p.measurement_type = 'kg' THEN (SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active')
ELSE (SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active') END ASC
";
        $lowStockRes = $conn->query($lowStockQuery);
    $lowStockBatches = $lowStockRes ? $lowStockRes->fetch_all(MYSQLI_ASSOC) : [];
    
    $expiringQuery = "
        SELECT b.*,
               DATEDIFF(b.expiry_date, CURDATE()) as days_remaining
        FROM product_batches b
        INNER JOIN products p ON b.product_id = p.id
        WHERE b.status = 'active' 
        AND b.expiry_date IS NOT NULL 
        AND b.expiry_date <= '$fiveDaysFromNow'
        AND b.expiry_date >= CURDATE()
        AND ((b.measurement_type = 'pieces' AND b.quantity > 0) 
             OR (b.measurement_type = 'kg' AND b.kg > 0))
        $categoryWhere
        ORDER BY b.expiry_date ASC
    ";
        $expiringRes = $conn->query($expiringQuery);
    $expiringBatches = $expiringRes ? $expiringRes->fetch_all(MYSQLI_ASSOC) : [];
        $expiredRes = $conn->query("
        SELECT * FROM expired_products 
        ORDER BY expired_date DESC 
        LIMIT 50
    ");
    $expiredBatches = $expiredRes ? $expiredRes->fetch_all(MYSQLI_ASSOC) : [];
    
    $lowStockItems = $lowStockBatches;
    $outOfStockItems = [];
    $expiringItems = $expiringBatches;
    $expiredItems = $expiredBatches;
}

/* ═══════ CATEGORIES WITH COUNTS ════════════════════════════════════════ */
$catResult = $conn->query("
    SELECT 
        MIN(category) AS category, 
        COUNT(*) as cnt 
    FROM products 
    WHERE category != '' AND category IS NOT NULL 
    GROUP BY LOWER(TRIM(category)) 
    ORDER BY category ASC
");
$categories = [];
$totalProducts = 0;
if ($catResult) {
    while ($c = $catResult->fetch_assoc()) {
        $categories[] = $c;
        $totalProducts += $c['cnt'];
    }
}
$uncatCount = $conn->query("SELECT COUNT(*) as c FROM products WHERE category='' OR category IS NULL")->fetch_assoc()['c'];
$totalAll = $conn->query("SELECT COUNT(*) as c FROM products")->fetch_assoc()['c'];

ob_end_flush();
/* ═══════ REAL TOTALS FOR VIEW TOGGLE BUTTONS ═══════ */
$activeTotal = (int)$conn->query("
    SELECT COUNT(DISTINCT p.id) AS c
    FROM products p
    WHERE (
    p.id IN (SELECT DISTINCT product_id FROM product_batches WHERE status = 'active')
    OR NOT EXISTS (SELECT 1 FROM product_batches WHERE product_id = p.id)
)
    " . ($activeCat === 'uncategorized'
            ? "AND (p.category = '' OR p.category IS NULL)"
            : ($activeCat !== 'all'
                ? "AND p.category = '" . $conn->real_escape_string($activeCat) . "'"
                : ''))
)->fetch_assoc()['c'];

$expiredTotal = (int)$conn->query("
    SELECT COUNT(*) AS c FROM expired_products
    " . ($activeCat === 'uncategorized'
            ? "WHERE (category = '' OR category IS NULL)"
            : ($activeCat !== 'all'
                ? "WHERE category = '" . $conn->real_escape_string($activeCat) . "'"
                : ''))
)->fetch_assoc()['c'];

$soldoutTotal = (int)$conn->query("
    SELECT COUNT(*) AS c FROM product_batches b
    INNER JOIN products p ON b.product_id = p.id
    WHERE b.status = 'soldout'
    " . ($activeCat === 'uncategorized'
        ? " AND (p.category = '' OR p.category IS NULL)"
        : ($activeCat !== 'all'
            ? " AND p.category = '" . $conn->real_escape_string($activeCat) . "'"
            : ''))
)->fetch_assoc()['c'];
?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
/* ═══════════════════════════════════════════════════════
   BASE / RESET
═══════════════════════════════════════════════════════ */
body.modal-open { overflow: hidden; }

/* Modal overlay */
.modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 9000;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, 0.6);
  padding: 12px;
  box-sizing: border-box;
}
.modal-overlay.show { display: flex; }

/* ═══════════════════════════════════════════════════════
   PAGE HERO
═══════════════════════════════════════════════════════ */
.page-hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14px;
  flex-wrap: wrap;
  gap: 10px;
}
.page-hero h2 { font-size: 16px; font-weight: 800; color: var(--text); margin: 0; }
.page-hero p  { font-size: 11px; color: var(--text3); margin-top: 2px; }

/* ═══════════════════════════════════════════════════════
   CATEGORY BAR
═══════════════════════════════════════════════════════ */
.cat-bar {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 12px;
}
.cat-bar-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
  gap: 8px;
  flex-wrap: wrap;
}
.cat-bar-title {
  font-size: 10px;
  font-weight: 700;
  color: var(--text3);
  text-transform: uppercase;
  letter-spacing: 1px;
}
.cat-search-wrap { display: flex; gap: 0; }
.cat-search-wrap input {
  background: var(--bg3);
  border: 1.5px solid var(--border);
  border-right: none;
  color: var(--text);
  border-radius: 6px 0 0 6px;
  padding: 5px 10px;
  font-size: 11px;
  width: 180px;
}
.cat-search-wrap input:focus { outline: none; border-color: var(--orange); }
.cat-search-wrap button {
  background: var(--orange);
  border: 1.5px solid var(--orange);
  color: white;
  border-radius: 0 6px 6px 0;
  padding: 5px 10px;
  cursor: pointer;
  font-size: 11px;
}

.cat-tabs-scroll {
  display: flex;
  gap: 6px;
  overflow-x: auto;
  padding-bottom: 4px;
  flex-wrap: wrap;
}
.cat-tabs-scroll::-webkit-scrollbar { height: 3px; }
.cat-tabs-scroll::-webkit-scrollbar-thumb { background: var(--border2); border-radius: 2px; }

.cat-tab-btn {
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 6px 11px;
  border-radius: 8px;
  border: 1.5px solid var(--border);
  background: var(--bg3);
  color: var(--text2);
  cursor: pointer;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
  text-decoration: none;
  transition: all .18s;
  position: relative;
}
.cat-tab-btn:hover { background: var(--card2); border-color: var(--border2); color: var(--text); }
.cat-tab-btn.active {
  background: linear-gradient(135deg, var(--orange), var(--orange-dk));
  border-color: var(--orange);
  color: white;
  box-shadow: 0 3px 14px rgba(255,136,0,.3);
}
.cat-tab-btn .ct-count {
  background: rgba(255,255,255,.18);
  color: white;
  border-radius: 10px;
  padding: 1px 6px;
  font-size: 9px;
  font-weight: 700;
}
.cat-tab-btn:not(.active) .ct-count { background: var(--border2); color: var(--text3); }
.cat-tab-btn .ct-icon { font-size: 13px; }

.cat-add-btn {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  margin-left: 3px;
  padding: 1px 5px;
  border-radius: 4px;
  background: rgba(255,255,255,.2);
  color: white;
  font-size: 9px;
  font-weight: 700;
  cursor: pointer;
  border: none;
  transition: background .15s;
}
.cat-add-btn:hover { background: rgba(255,255,255,.35); }
.cat-tab-btn:not(.active) .cat-add-btn { background: rgba(255,136,0,.15); color: var(--orange-lt); }
.cat-tab-btn:not(.active) .cat-add-btn:hover { background: rgba(255,136,0,.3); }
.swal2-container {
    z-index: 99999 !important;
}
/* ═══════════════════════════════════════════════════════
   SUMMARY STRIP
═══════════════════════════════════════════════════════ */
.sum-strip {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
.sum-tile {
  background: var(--card2);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 8px 12px;
  flex: 1;
  min-width: 110px;
  transition: border-color .15s;
}
.sum-tile:hover { border-color: var(--orange); }
.sum-tile .st-label {
  font-size: 9px;
  color: var(--text3);
  text-transform: uppercase;
  letter-spacing: 1px;
  margin-bottom: 3px;
}
.sum-tile .st-val { font-size: 16px; font-weight: 900; }
.st-val.orange { color: var(--orange-lt); }
.st-val.green  { color: #4dff88; }
.st-val.red    { color: #ff8888; }
.st-val.yellow { color: var(--yellow); }

/* ═══════════════════════════════════════════════════════
   LEGEND
═══════════════════════════════════════════════════════ */
.legend-strip {
  display: flex;
  gap: 5px;
  flex-wrap: wrap;
  margin-bottom: 10px;
  align-items: center;
}
.legend-chip {
  display: flex;
  align-items: center;
  gap: 4px;
  background: var(--card2);
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 3px 8px;
  font-size: 10px;
  color: var(--text2);
}
.lc-dot { width: 7px; height: 7px; border-radius: 50%; }

/* ═══════════════════════════════════════════════════════
PANEL (Removed overflow:hidden to allow sticky header)
═══════════════════════════════════════════════════════ */
.panel {
background: var(--card);
border: 1px solid var(--border);
border-radius: 10px;
/* overflow: hidden; */ /* <-- COMMENTED OUT / REMOVED */
margin-bottom: 12px;
}

.panel-header {
padding: 10px 14px;
border-bottom: 1px solid var(--border);
display: flex;
align-items: center;
justify-content: space-between;
background: linear-gradient(90deg, var(--card2), var(--card));
flex-wrap: wrap;
gap: 8px;
/* Added top border-radius to match panel since overflow:hidden is gone */
border-radius: 10px 10px 0 0; 
}

/* ═══════════════════════════════════════════════════════
TABLE — STICKY HEADER FIX
═══════════════════════════════════════════════════════ */
.tbl-wrap {
    overflow-x: auto;
    overflow-y: auto;
    max-height: 78vh; /* Allows the table to scroll internally within the viewport */
    -webkit-overflow-scrolling: touch;
}
.tbl-wrap::-webkit-scrollbar { height: 5px; }
.tbl-wrap::-webkit-scrollbar-thumb { background: var(--border2); border-radius: 2px; }

.data-tbl {
width: 100%;
border-collapse: collapse;
min-width: 1100px; 
}

/* Apply sticky directly to TH for maximum browser compatibility */
.data-tbl thead th {
background: linear-gradient(90deg, var(--orange), var(--orange-dk));
position: sticky;
top: 0;
z-index: 5;
padding: 8px 9px;
font-size: 10px;
font-weight: 700;
color: rgba(255,255,255,.9);
text-transform: uppercase;
letter-spacing: .6px;
white-space: nowrap;
border-right: 1px solid rgba(255,255,255,.1);
text-align: left;
}

/* Restore the rounded top corners for the table header */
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
.data-tbl tbody tr:hover { background: rgba(255,255,255,.025); }
.data-tbl tbody td {
  padding: 7px 9px;
  font-size: 11px;
  color: var(--text2);
  vertical-align: middle;
  white-space: nowrap;
}

.td-code {
  background: rgba(255,136,0,.1);
  color: var(--orange-lt);
  border-radius: 4px;
  padding: 2px 6px;
  font-size: 10px;
  font-weight: 700;
  font-family: monospace;
}
.td-name { color: var(--text); font-weight: 600; }
.td-price { color: #4dff88; font-weight: 700; }
.td-cap   { color: var(--text3); }

.cat-chip {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  background: rgba(68,136,255,.12);
  color: #88bbff;
  border: 1px solid rgba(68,136,255,.2);
  border-radius: 12px;
  padding: 2px 8px;
  font-size: 10px;
  font-weight: 600;
  cursor: pointer;
  transition: all .15s;
  text-decoration: none;
}
.cat-chip:hover { background: rgba(68,136,255,.25); color: #aaccff; }

.row-expired td { background: rgba(192,57,43,.06); }
.row-oos td     { background: rgba(233,30,99,.06); }
.row-low td     { background: rgba(248,29,14,.04); }
.row-nearing td { background: rgba(255,152,0,.04); }

/* ═══════════════════════════════════════════════════════
   BELL ICON
═══════════════════════════════════════════════════════ */
.bell-wrap {
  position: relative;
  display: inline-flex;
  cursor: help;
  margin-left: 5px;
  vertical-align: middle;
  animation: bell-pulse 2s ease-in-out infinite;
}
.bell-wrap .bi { font-size: 13px; filter: drop-shadow(0 0 3px rgba(255,255,255,0.3)); }
.bell-wrap.ls   .bi { color: #2bff00; }
.bell-wrap.oos  .bi { color: #ff2d95; }
.bell-wrap.exp  .bi { color: #6200ff; }
.bell-wrap.exd  .bi { color: #ffffff; }
.bell-wrap.both .bi { color: #ff1493; }
.bell-tip {
  visibility: hidden;
  opacity: 0;
  position: absolute;
  bottom: calc(100% + 8px);
  left: 50%;
  transform: translateX(-50%);
  background: #1e2330;
  border: 1px solid var(--border2);
  color: var(--text);
  border-radius: 6px;
  padding: 5px 9px;
  font-size: 10px;
  white-space: nowrap;
  z-index: 999;
  transition: opacity 0.2s, visibility 0.2s;
  pointer-events: none;
  box-shadow: 0 4px 15px rgba(0,0,0,0.5);
}
.bell-tip::after {
  content: '';
  position: absolute;
  top: 100%;
  left: 50%;
  transform: translateX(-50%);
  border: 5px solid transparent;
  border-top-color: #1e2330;
}
.bell-wrap:hover .bell-tip { visibility: visible; opacity: 1; }
.bell-wrap::before {
  content: '';
  position: absolute;
  top: -2px;
  right: -2px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  border: 1px solid var(--bg);
}
.bell-wrap.ls::before   { background: #ff3b30; }
.bell-wrap.oos::before  { background: #ff2d95; }
.bell-wrap.exp::before  { background: #ffa500; }
.bell-wrap.exd::before  { background: #dc143c; }
.bell-wrap.both::before { background: #ff1493; }
@keyframes bell-pulse {
  0%, 100% { transform: scale(1); }
  50%      { transform: scale(1.15); }
}

/* ═══════════════════════════════════════════════════════
   BADGES
═══════════════════════════════════════════════════════ */
.qty-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 2px 7px;
  border-radius: 12px;
  font-size: 10px;
  font-weight: 700;
}
.qty-ok  { background: rgba(0,200,83,.12);  color: #4dff88; border: 1px solid rgba(0,200,83,.2); }
.qty-low { background: rgba(248,29,14,.12); color: #ff8888; border: 1px solid rgba(248,29,14,.2); }
.qty-oos { background: rgba(233,30,99,.12); color: #ff88cc; border: 1px solid rgba(233,30,99,.2); }

.exp-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 2px 6px;
  border-radius: 12px;
  font-size: 10px;
  font-weight: 700;
}
.exp-ok   { background: rgba(0,200,83,.1);   color: #4dff88; }
.exp-warn { background: rgba(255,152,0,.1);  color: #ffcc66; }
.exp-crit { background: rgba(255,69,0,.1);   color: #ff8888; }
.exp-dead { background: rgba(192,57,43,.15); color: #ff6666; }

/* ═══════════════════════════════════════════════════════
   PRODUCT IMAGE
═══════════════════════════════════════════════════════ */
.prod-img    { width: 38px; height: 38px; object-fit: cover; border-radius: 6px; border: 1px solid var(--border); }
.prod-img-ph {
  width: 38px; height: 38px;
  background: var(--bg3);
  border-radius: 6px;
  border: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 15px;
  color: var(--text3);
}

/* ═══════════════════════════════════════════════════════
   REFILL FORM (inline)
═══════════════════════════════════════════════════════ */
.refill-form { display: flex; align-items: center; gap: 3px; }
.refill-inp {
  background: var(--bg3);
  border: 1px solid var(--border);
  color: var(--text);
  border-radius: 4px;
  padding: 3px 5px;
  width: 58px;
  font-size: 11px;
  text-align: center;
}
.refill-inp:focus { outline: none; border-color: var(--orange); }

.rf-btn {
  width: 24px;
  height: 24px;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  font-size: 13px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: filter .15s;
}
.rf-btn:hover { filter: brightness(1.15); }
.rf-dec { background: linear-gradient(135deg, var(--red), #aa1111); color: white; }
.rf-inc { background: linear-gradient(135deg, var(--green), #007a2e); color: white; }

/* ═══════════════════════════════════════════════════════
   PAGINATION
═══════════════════════════════════════════════════════ */
.pager {
  display: flex;
  gap: 3px;
  margin-top: 8px;
  justify-content: center;
  padding: 8px;
  flex-wrap: wrap;
}
.pg-btn {
  background: var(--card2);
  border: 1px solid var(--border);
  color: var(--text2);
  border-radius: 5px;
  padding: 3px 9px;
  font-size: 11px;
  text-decoration: none;
  transition: all .15s;
}
.pg-btn:hover { background: var(--orange); border-color: var(--orange); color: white; }
.pg-btn.active {
  background: linear-gradient(135deg, var(--orange), var(--orange-dk));
  border-color: var(--orange);
  color: white;
}

/* ═══════════════════════════════════════════════════════
   BUTTONS — COMPACT SIZES
═══════════════════════════════════════════════════════ */
.btn {
  padding: 5px 11px;
  border: none;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  text-decoration: none;
  transition: all .15s;
  white-space: nowrap;
  line-height: 1.2;
}
.btn:hover { filter: brightness(1.1); transform: translateY(-1px); }
.btn-orange { background: linear-gradient(135deg, var(--orange), var(--orange-dk)); color: white; }
.btn-red    { background: linear-gradient(135deg, var(--red), #aa1111); color: white; }
.btn-dark   { background: var(--bg3); border: 1px solid var(--border); color: var(--text2); }
.btn-dark:hover { background: var(--border2); filter: none; transform: none; }
.btn-green  { background: linear-gradient(135deg, var(--green), #007a2e); color: white; }
.btn-blue   { background: linear-gradient(135deg, var(--blue), #1a4fa0); color: white; }
.btn-sm     { padding: 3px 8px; font-size: 10px; }

/* Action buttons in table */
.action-btns { display: flex; gap: 3px; flex-wrap: wrap; }
.action-btns .btn {
  width: 26px;
  height: 26px;
  padding: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  border-radius: 5px;
  border: none;
  cursor: pointer;
  transition: all 0.2s;
}
.action-btns .btn:hover { transform: scale(1.08); filter: brightness(1.2); }
.action-btns .btn-dark  { background: var(--bg3); border: 1px solid var(--border); color: var(--text2); }
.action-btns .btn-dark:hover  { background: var(--border2); color: var(--text); }
.action-btns .btn-blue  { background: linear-gradient(135deg, #4a7cf7, #3b5fbf); color: white; }
.action-btns .btn-orange{ background: linear-gradient(135deg, var(--orange), var(--orange-dk)); color: white; }
.action-btns .btn-red   { background: linear-gradient(135deg, var(--red), #aa1111); color: white; }

/* ═══════════════════════════════════════════════════════
   MODALS — RESPONSIVE (NOT full-screen on mobile)
═══════════════════════════════════════════════════════ */
.modal-box {
  background: var(--card2);
  border: 1px solid var(--border2);
  border-radius: 10px;
  width: 100%;
  max-width: 680px;
  max-height: 92vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 28px 80px rgba(0,0,0,.8);
  animation: mfade .22s ease;
  cursor: grab;
  position: relative;
  margin: auto;
}
.modal-box:active { cursor: grabbing; }
@keyframes mfade {
  from { opacity: 0; transform: scale(.95) translateY(-10px); }
  to   { opacity: 1; transform: none; }
}

.modal-hdr { padding: 14px 18px 0; flex-shrink: 0; cursor: grab; }
.modal-hdr:active { cursor: grabbing; }
.modal-hdr-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 10px;
  gap: 8px;
}
.modal-hdr-top h3 { font-size: 14px; font-weight: 800; color: var(--text); margin: 0; }
.mclose {
  background: var(--bg3);
  color: var(--text2);
  border: 1px solid var(--border);
  border-radius: 6px;
  width: 26px;
  height: 26px;
  font-size: 13px;
  cursor: pointer;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.mclose:hover { background: var(--red); color: white; border-color: var(--red); }

.modal-cat-pill {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  background: rgba(255,136,0,.15);
  border: 1px solid rgba(255,136,0,.3);
  border-radius: 12px;
  padding: 2px 9px;
  font-size: 10px;
  color: var(--orange-lt);
  font-weight: 600;
}

.step-tabs {
  display: flex;
  gap: 0;
  border-bottom: 1px solid var(--border);
  overflow-x: auto;
}
.step-tab {
  flex: 1;
  min-width: 90px;
  padding: 8px 5px;
  text-align: center;
  font-size: 11px;
  font-weight: 600;
  color: var(--text3);
  cursor: pointer;
  border-bottom: 2px solid transparent;
  transition: all .15s;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  white-space: nowrap;
}
.step-tab:hover { color: var(--text2); }
.step-tab.active { color: var(--orange-lt); border-bottom-color: var(--orange); }
.step-tab .st-num {
  width: 17px;
  height: 17px;
  border-radius: 50%;
  background: var(--bg3);
  border: 1px solid var(--border2);
  font-size: 9px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.step-tab.active .st-num { background: var(--orange); border-color: var(--orange); color: white; }
.step-tab.done .st-num { background: var(--green); border-color: var(--green); color: white; }
.step-tab.done { color: #66dd88; }

.modal-body { padding: 14px 18px; overflow-y: auto; flex: 1; }
.modal-body::-webkit-scrollbar { width: 4px; }
.modal-body::-webkit-scrollbar-thumb { background: var(--border2); }

.step-panel { display: none; }
.step-panel.active { display: block; animation: stepfade .2s ease; }
@keyframes stepfade {
  from { opacity: 0; transform: translateX(8px); }
  to   { opacity: 1; transform: none; }
}

.form-section { margin-bottom: 14px; }
.form-section-title {
  font-size: 10px;
  font-weight: 700;
  color: var(--text3);
  text-transform: uppercase;
  letter-spacing: 1.2px;
  margin-bottom: 8px;
  padding-bottom: 5px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  gap: 5px;
}
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.form-grid.g1 { grid-template-columns: 1fr; }
.fg-span2 { grid-column: span 2; }

.form-group { display: flex; flex-direction: column; gap: 3px; }
.form-group label {
  font-size: 10px;
  font-weight: 700;
  color: var(--text3);
  text-transform: uppercase;
  letter-spacing: .5px;
}
.form-input, .form-select {
  background: var(--bg3);
  border: 1.5px solid var(--border);
  color: var(--text);
  border-radius: 6px;
  padding: 7px 10px;
  font-size: 12px;
  transition: all .15s;
  width: 100%;
  box-sizing: border-box;
}
.form-input:focus, .form-select:focus {
  outline: none;
  border-color: var(--orange);
  background: rgba(255,136,0,.04);
}
/* ═══════ INPUT TEXT vs PLACEHOLDER CONTRAST ═══════ */

/* Typed text — clearly visible, medium weight */
.form-input,
.form-select,
textarea {
  font-weight: 500;
  color: var(--text);
}

/* Placeholder — thin, lighter grey, distinctly "empty" */
.form-input::placeholder,
.form-select::placeholder,
textarea::placeholder {
  color: #6f7891;       /* much lighter than --text3 */
  font-weight: 300;
  font-style: normal;
  opacity: 1;           /* override browser default of 0.5 so the color is exact */
  -webkit-text-fill-color: #6f7891;  /* Safari/Chrome respect this */
}

/* Same treatment inside the 3 modals (higher specificity, beats any later CSS) */
#addModal .form-input,
#editModal .form-input,
#restockModal .form-input,
#addModal .form-select,
#editModal .form-select,
#restockModal .form-select,
#addModal textarea,
#editModal textarea,
#restockModal textarea {
  font-weight: 500;
  color: var(--text);
}

#addModal .form-input::placeholder,
#editModal .form-input::placeholder,
#restockModal .form-input::placeholder,
#addModal .form-select::placeholder,
#editModal .form-select::placeholder,
#restockModal .form-select::placeholder,
#addModal textarea::placeholder,
#editModal textarea::placeholder,
#restockModal textarea::placeholder,
#addModal input[type="text"]::placeholder,
#editModal input[type="text"]::placeholder,
#restockModal input[type="text"]::placeholder,
#addModal input[type="number"]::placeholder,
#editModal input[type="number"]::placeholder,
#restockModal input[type="number"]::placeholder,
#addModal input[type="date"]::placeholder,
#editModal input[type="date"]::placeholder,
#restockModal input[type="date"]::placeholder {
  color: #6f7891;
  font-weight: 300;
  opacity: 1;
  -webkit-text-fill-color: #6f7891;
}
.form-select option { background: var(--card2); }

.toggle-group { display: flex; gap: 5px; }
.toggle-opt { flex: 1; }
.toggle-opt input { display: none; }
.toggle-opt label {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  padding: 7px;
  background: var(--bg3);
  border: 1.5px solid var(--border);
  border-radius: 6px;
  cursor: pointer;
  font-size: 11px;
  font-weight: 600;
  color: var(--text2);
  transition: all .15s;
  text-align: center;
}
.toggle-opt input:checked + label {
  background: rgba(255,136,0,.12);
  border-color: var(--orange);
  color: var(--orange-lt);
}

.img-upload-zone {
  border: 2px dashed var(--border2);
  border-radius: 6px;
  padding: 14px;
  text-align: center;
  cursor: pointer;
  transition: all .15s;
  position: relative;
  overflow: hidden;
}
.img-upload-zone:hover { border-color: var(--orange); background: rgba(255,136,0,.03); }
.img-upload-zone input[type=file] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%;
  height: 100%;
}
.img-upload-zone .uz-icon { font-size: 22px; margin-bottom: 4px; opacity: .5; }
.img-upload-zone .uz-text { font-size: 11px; color: var(--text3); }
.img-preview-zone {
  width: 100%;
  max-height: 110px;
  object-fit: contain;
  border-radius: 6px;
  border: 1px solid var(--border);
  display: none;
  margin-top: 6px;
}

.modal-foot {
  padding: 10px 18px;
  border-top: 1px solid var(--border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-shrink: 0;
  gap: 6px;
  flex-wrap: wrap;
}
.step-indicator { font-size: 10px; color: var(--text3); }

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — TABLET (≤ 900px)
   Keep table as table, horizontal scroll, smaller UI
═══════════════════════════════════════════════════════ */
@media (max-width: 900px) {
  .page-hero { flex-direction: column; align-items: stretch; gap: 8px; }
  .page-hero > div:last-child {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
  }
  .page-hero .btn { flex: 1; justify-content: center; padding: 6px 10px; font-size: 11px; }
  .page-hero h2 { font-size: 15px; }

  .cat-bar-top { flex-direction: column; align-items: stretch; gap: 6px; }
  .cat-search-wrap { width: 100%; }
  .cat-search-wrap input { width: 100%; }
  .cat-tabs-scroll { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 6px; }

  .sum-strip { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; }
  .sum-tile { min-width: 0; padding: 7px 10px; }
  .sum-tile .st-val { font-size: 15px; }

  .legend-strip { justify-content: flex-start; }
  .legend-strip .btn { margin-left: auto !important; }

  /* Modals — fit nicely, not full-screen */
  .modal-overlay { padding: 8px; }
  .modal-box {
    max-width: 96vw;
    max-height: 94vh;
    border-radius: 10px;
  }
  .modal-hdr { padding: 12px 14px 0; }
  .modal-body { padding: 12px 14px; }
  .modal-foot { padding: 10px 14px; }

  .form-grid { grid-template-columns: 1fr; }
  .fg-span2 { grid-column: span 1; }

  .step-tab { font-size: 10px; padding: 7px 4px; min-width: 80px; }
  .step-tab .st-num { width: 16px; height: 16px; font-size: 9px; }
}

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — MOBILE (≤ 640px)
═══════════════════════════════════════════════════════ */
@media (max-width: 640px) {
  .page-hero h2 { font-size: 14px; }
  .page-hero p  { font-size: 10px; }

  .cat-bar { padding: 8px 10px; }
  .cat-bar-title { font-size: 9px; }
  .cat-tab-btn { padding: 5px 9px; font-size: 10px; }
  .cat-tab-btn .ct-icon { font-size: 12px; }

  .sum-strip { grid-template-columns: repeat(2, 1fr); gap: 5px; }
  .sum-tile { padding: 6px 8px; }
  .sum-tile .st-label { font-size: 8px; }
  .sum-tile .st-val { font-size: 14px; }

  .legend-chip { font-size: 9px; padding: 2px 6px; }

  .panel-header { padding: 8px 10px; }
  .panel-title { font-size: 11px; }

  /* Table — keep as table, smaller cells */
  .data-tbl { min-width: 1000px; }
  .data-tbl thead th { padding: 6px 7px; font-size: 9px; }
  .data-tbl tbody td { padding: 6px 7px; font-size: 10px; }

  .td-code { font-size: 9px; padding: 1px 5px; }
  .td-name { font-size: 11px; }
  .cat-chip { font-size: 9px; padding: 1px 6px; }
  .qty-badge { font-size: 9px; padding: 1px 6px; }
  .exp-badge { font-size: 9px; padding: 1px 5px; }

  .prod-img, .prod-img-ph { width: 32px; height: 32px; font-size: 13px; }

  .refill-form { gap: 2px; }
  .refill-inp { width: 50px; font-size: 10px; padding: 2px 4px; }
  .rf-btn { width: 22px; height: 22px; font-size: 12px; }

  .action-btns .btn { width: 24px; height: 24px; font-size: 11px; }

  .pager { gap: 2px; padding: 6px; }
  .pg-btn { padding: 3px 7px; font-size: 10px; }

  /* Modal on mobile */
  .modal-overlay { padding: 6px; }
  .modal-box {
    max-width: 100%;
    max-height: 96vh;
    border-radius: 8px;
  }
  .modal-hdr { padding: 10px 12px 0; }
  .modal-hdr-top h3 { font-size: 13px; }
  .modal-body { padding: 10px 12px; }
  .modal-foot {
    padding: 8px 12px;
    flex-direction: column;
    align-items: stretch;
    gap: 6px;
  }
  .modal-foot > div { display: flex; gap: 6px; width: 100%; }
  .modal-foot .btn { flex: 1; justify-content: center; }
  .step-indicator { text-align: center; width: 100%; }

  .form-section-title { font-size: 9px; }
  .form-group label { font-size: 9px; }
  .form-input, .form-select { padding: 6px 8px; font-size: 11px; }
  .toggle-opt label { font-size: 10px; padding: 6px; }
}

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — SMALL MOBILE (≤ 420px)
═══════════════════════════════════════════════════════ */
@media (max-width: 420px) {
  .page-hero h2 { font-size: 13px; }
  .sum-tile .st-val { font-size: 13px; }
  .sum-tile .st-label { font-size: 8px; }
  .cat-tab-btn { padding: 4px 8px; font-size: 9px; }
  .data-tbl thead th { font-size: 8px; padding: 5px 6px; }
  .data-tbl tbody td { font-size: 9px; padding: 5px 6px; }
  .td-name { font-size: 10px; }
  .refill-inp { width: 44px; font-size: 9px; }
  .rf-btn { width: 20px; height: 20px; font-size: 11px; }
  .action-btns .btn { width: 22px; height: 22px; font-size: 10px; }
  .modal-hdr-top h3 { font-size: 12px; }
  .step-tab { font-size: 9px; min-width: 70px; padding: 6px 3px; }
}

/* ═══════════════════════════════════════════════════════
   LANDSCAPE SMALL DEVICES
═══════════════════════════════════════════════════════ */
@media (max-height: 500px) and (orientation: landscape) {
  .modal-box { max-height: 96vh; }
  .modal-hdr { padding: 8px 12px 0; }
  .modal-body { padding: 8px 12px; }
  .modal-foot { padding: 6px 12px; }
  .form-section { margin-bottom: 10px; }
}
/* Compact Alert Modal */
.compact-alert-modal {
  max-width: 95vw !important;
  margin: 10px auto !important;
}

.compact-alert-modal .swal2-title {
  font-size: 16px !important;
  padding: 10px 15px !important;
}

.compact-alert-modal .swal2-html-container {
  padding: 0 15px !important;
}

.compact-alert-modal .swal2-confirm {
  padding: 8px 20px !important;
  font-size: 12px !important;
}

@media (max-width: 640px) {
  .compact-alert-modal {
    width: 95vw !important;
    max-width: 95vw !important;
  }
  
  .compact-alert-modal .swal2-title {
    font-size: 14px !important;
  }
  
  .compact-alert-modal table {
    font-size: 9px !important;
  }
  
  .compact-alert-modal td,
  .compact-alert-modal th {
    padding: 3px 4px !important;
  }
}

@media (max-width: 480px) {
  .compact-alert-modal {
    width: 98vw !important;
    max-width: 98vw !important;
  }
  
  .compact-alert-modal .swal2-html-container {
    max-height: 45vh !important;
  }
}
/* ═══════════════════════════════════════════════════════
   CAPITAL TYPE BADGE
═══════════════════════════════════════════════════════ */
.cap-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  border-radius: 10px;
  font-size: 9px;
  font-weight: 700;
  margin-left: 4px;
  vertical-align: middle;
  white-space: nowrap;
  border: 1px solid transparent;
}
.cap-badge.cap-batch {
  background: rgba(255,136,0,.12);
  color: var(--orange-lt);
  border-color: rgba(255,136,0,.25);
}
.cap-badge.cap-unit {
  background: rgba(68,136,255,.12);
  color: #88bbff;
  border-color: rgba(68,136,255,.25);
}

@media (max-width: 640px) {
  .cap-badge { font-size: 8px; padding: 1px 4px; margin-left: 2px; }
}
</style>
<!-- MAIN -->
<div class="main" id="mainContent">
  <div class="page-hero">
    <div>
      <h2>📦 Products Management</h2>
      <p><?= $totalAll ?> total products across <?= count($categories) ?> categories</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="export_products.php" class="btn btn-green">📊 Export Excel</a>
      <button class="btn btn-orange" onclick="openAddModal('')">➕ Add New Product</button>
    </div>
  </div>
  <!-- ════════════ CATEGORY TABS ════════════ -->
  <div class="cat-bar">
    <div class="cat-bar-top">
      <span class="cat-bar-title">🗂 Browse by Category</span>
      <div class="cat-search-wrap">
        <input type="text" id="tableSearch" placeholder="🔍 Search products…" oninput="searchTable()">
        <button onclick="clearSearch()">✕</button>
      </div>
    </div>

    <div class="cat-tabs-scroll">
      <!-- ALL -->
     <a href="product.php?view=active&cat=all"
   class="cat-tab-btn <?= $activeCat==='all'?'active':'' ?>">
        <span class="ct-icon">🗃</span>
        All Products
        <span class="ct-count"><?= $totalAll ?></span>
        <button class="cat-add-btn" onclick="event.preventDefault();openAddModal('')">+</button>
      </a>

      <!-- Per category -->
      <?php
      $catIcons = ['bread'=>'🍞','pastry'=>'🥐','cake'=>'🎂','drink'=>'🥤','beverage'=>'🍹',
                   'snack'=>'🍿','cookie'=>'🍪','pie'=>'🥧','donut'=>'🍩','roll'=>'🥖',
                   'general'=>'📦','other'=>'🏷'];
      foreach ($categories as $cat):
        $catName  = $cat['category'];
        $catSlug  = urlencode($catName);
        $isActive = ($activeCat === $catName);
        $icon     = '📦';
        foreach ($catIcons as $k=>$v) if (stripos($catName,$k)!==false){$icon=$v;break;}
      ?>
      <a href="product.php?view=active&cat=<?= $catSlug ?>"
   class="cat-tab-btn <?= $isActive?'active':'' ?>">
        <span class="ct-icon"><?= $icon ?></span>
        <?= htmlspecialchars($catName) ?>
        <span class="ct-count"><?= $cat['cnt'] ?></span>
        <button class="cat-add-btn"
                onclick="event.preventDefault();openAddModal('<?= htmlspecialchars($catName,ENT_QUOTES) ?>')">
          +
        </button>
      </a>
      <?php endforeach; ?>

      <!-- Uncategorized -->
      <?php if ($uncatCount > 0): ?>
     <a href="product.php?view=active&cat=uncategorized"
   class="cat-tab-btn <?= $activeCat==='uncategorized'?'active':'' ?>">
        <span class="ct-icon">🏷</span>
        Uncategorized
        <span class="ct-count"><?= $uncatCount ?></span>
        <button class="cat-add-btn" onclick="event.preventDefault();openAddModal('')">+</button>
      </a>
      <?php endif; ?>
    </div>
  </div>

    <!-- Summary tiles -->
  <div class="sum-strip">
    <div class="sum-tile">
      <div class="st-label">Showing</div>
      <div class="st-val orange">
        <?= $viewMode === 'soldout'
            ? count($soldoutBatches)
            : ($viewMode === 'expired' ? count($expiredBatches) : count($activeBatches)) ?>
      </div>
    </div>

    <?php if ($viewMode === 'active'): ?>
      <div class="sum-tile">
        <div class="st-label">Low Stock</div>
        <div class="st-val red"><?= count($lowStockBatches) ?></div>
      </div>
      <div class="sum-tile">
        <div class="st-label">Out of Stock</div>
        <div class="st-val red"><?= count($outOfStockItems) ?></div>
      </div>
      <div class="sum-tile">
        <div class="st-label">Nearing Expiry</div>
        <div class="st-val yellow"><?= count($expiringBatches) ?></div>
      </div>
      <div class="sum-tile">
        <div class="st-label">Expired</div>
        <div class="st-val red"><?= count($expiredBatches) ?></div>
      </div>

    <?php elseif ($viewMode === 'expired'): ?>
      <div class="sum-tile" style="grid-column:span 2;">
        <div class="st-label">Total Expired Items</div>
        <div class="st-val red"><?= count($expiredBatches) ?></div>
      </div>

    <?php else: /* soldout */ ?>
      <div class="sum-tile" style="grid-column:span 2;">
        <div class="st-label">Total Soldout Batches</div>
        <div class="st-val red"><?= count($soldoutBatches) ?></div>
      </div>
    <?php endif; ?>
  </div>
  <!-- View Toggle Buttons -->
 <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
  <a href="product.php?view=active<?= $activeCat !== 'all' ? '&cat='.urlencode($activeCat) : '' ?>"
     class="btn <?= $viewMode === 'active' ? 'btn-orange' : 'btn-dark' ?>">
    📦 Active Products (<?= $activeTotal ?>)
  </a>
    <a href="product.php?view=expired<?= $activeCat !== 'all' ? '&cat='.urlencode($activeCat) : '' ?>"
     class="btn <?= $viewMode === 'expired' ? 'btn-red' : 'btn-dark' ?>">
    🗑️ Expired Products (<?= $expiredTotal ?>)
  </a>
  <a href="product.php?view=soldout<?= $activeCat !== 'all' ? '&cat='.urlencode($activeCat) : '' ?>"
     class="btn <?= $viewMode === 'soldout' ? 'btn-red' : 'btn-dark' ?>">
    ⛔ Soldout Batches (<?= $soldoutTotal ?>)
  </a>
  <?php if($viewMode === 'expired' || $viewMode === 'soldout'): ?>
  <button class="btn btn-green" onclick="location.reload()">
    🔄 Refresh
  </button>
  <?php endif; ?>
</div>
<?php if ($viewMode === 'soldout'): ?>
  <div style="
      background: linear-gradient(135deg, rgba(255,136,0,.12), rgba(192,57,43,.08));
      border: 1.5px solid rgba(255,136,0,.35);
      border-left: 4px solid var(--orange);
      border-radius: 8px;
      padding: 10px 14px;
      margin-bottom: 12px;
      display: flex;
      align-items: flex-start;
      gap: 10px;
      font-size: 11px;
      color: var(--text2);
      line-height: 1.5;
  ">
      <span style="font-size: 18px; line-height: 1; flex-shrink: 0;">⏳</span>
      <div>
          <strong style="color: var(--orange-lt); display: block; margin-bottom: 2px; font-size: 12px;">
              Auto-Deletion Policy — Soldout Batches
          </strong>
          Soldout batches are automatically <strong style="color: #ff8888;">permanently deleted 2 months (60 days)</strong>
          after their soldout date. Each batch below shows its remaining lifespan —
          batches marked <span style="color:#ff6666;font-weight:700;">"Expires soon"</span> will be removed on the next cleanup run.
          Export your data first if you need to keep a record.
      </div>
  </div>
  <?php endif; ?>
  <!-- Legend + alerts button -->
 <div class="legend-strip">
  <div class="legend-chip">
    <div class="lc-dot" style="background:#ff3b30;box-shadow:0 0 6px #ff3b30;"></div>
    Low Stock
  </div>
  <div class="legend-chip">
    <div class="lc-dot" style="background:#ff2d95;box-shadow:0 0 6px #ff2d95;"></div>
    Out of Stock
  </div>
  <div class="legend-chip">
    <div class="lc-dot" style="background:#ffa500;box-shadow:0 0 6px #ffa500;"></div>
    Nearing Expiry
  </div>
  <div class="legend-chip">
    <div class="lc-dot" style="background:#dc143c;box-shadow:0 0 6px #dc143c;"></div>
    Expired
  </div>
  <?php if(count($lowStockItems)+count($outOfStockItems)+count($expiringItems)+count($expiredItems)>0): ?>
  <button class="btn btn-red btn-sm" onclick="showAlerts()" style="margin-left:auto;">
    🚨 Inventory Alerts (<?= count($lowStockItems)+count($outOfStockItems)+count($expiringItems)+count($expiredItems) ?>)
  </button>
  <?php endif; ?>
</div>

   <!-- Products table -->
<div class="panel">
    <div class="panel-header">
        <div class="panel-title">
            <div class="pt-dot"></div>
           <?php if ($viewMode === 'soldout'): ?>
    ⛔ Soldout Batches
<?php elseif ($viewMode === 'expired'): ?>
    🗑️ Expired Products
<?php elseif ($activeCat === 'all'): ?>
    All Products
<?php elseif ($activeCat === 'uncategorized'): ?>
    Uncategorized Products
<?php else: ?>
    <?= htmlspecialchars($activeCat) ?>
<?php endif; ?>
           <span style="background:var(--bg3);color:var(--text3);border-radius:10px;padding:1px 8px;font-size:10px;">
    <?= $viewMode === 'soldout'
        ? count($soldoutBatches)
        : ($viewMode === 'expired' ? count($expiredBatches) : count($activeBatches)) ?>
</span>
        </div>
        <div style="display:flex;gap:6px;align-items:center;">
            <?php if($viewMode === 'expired'): ?>
            <button id="deleteSelectedBtn" class="btn btn-red btn-sm" style="display:none;" onclick="deleteSelectedExpired()">
                🗑️ Delete Selected
            </button>
            <?php endif; ?>
        <span style="font-size:10px;color:var(--text3);">
    <?= $viewMode === 'soldout'
        ? count($soldoutBatches)
        : ($viewMode === 'expired' ? count($expiredBatches) : count($activeBatches)) ?>
    Items
</span>
        </div>
    </div>
    <div style="padding:0;">
        <div class="tbl-wrap">
            <table class="data-tbl" id="productTable">
                               <thead>
                <?php if ($viewMode === 'soldout'): ?>
                    <tr>
                        <th>Batch ID</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Brand</th>
                        <th>Seller</th>
                        <th>Capital</th>
                        <th>Price</th>
                        <th>Purchased</th>
                        <th>Expiry</th>
                        <th>Image</th>
                        <th>Stock</th>
                        <th>Batch Whole Qty</th>
                        <th>Soldout Date</th>
                        <th>Actions</th>
                    </tr>
                <?php else: ?>
                    <tr>
                        <?php if($viewMode === 'expired'): ?>
                        <th style="width:40px;">
                            <input type="checkbox" id="selectAllExpired" onchange="toggleAllExpired()" style="width:16px;height:16px;cursor:pointer;">
                        </th>
                        <?php endif; ?>
                        <th>Code</th><th>Name</th><th>Category</th><th>Brand</th>
                        <th>Seller</th><th>Capital</th><th>Price</th>
                        <th>Purchased</th><th>Expiry</th><th>Image</th>
                        <th>Stock</th><th>Batch whole Qnty</th><th>Refill/Deduct</th><th>Actions</th>
                    </tr>
                <?php endif; ?>
                </thead>
                               <tbody>
<?php if ($viewMode === 'soldout'): ?>

    <?php if (empty($soldoutBatches)): ?>
    <tr>
        <td colspan="14" style="text-align:center;padding:40px;color:var(--text3);">
            No soldout batches found.
        </td>
    </tr>
    <?php else: ?>
  <?php foreach ($soldoutBatches as $batch):
    $unit       = ($batch['measurement_type'] === 'kg') ? 'kg' : 'pcs';
    $initialQty = ($batch['measurement_type'] === 'kg')
        ? (float)$batch['initial_kg']
        : (int)$batch['initial_quantity'];
    $daysSince  = (int)($batch['days_since_soldout'] ?? 0);
    $expiry     = $batch['expiry_date'];
    $hasExp     = !empty($expiry) && $expiry !== '0000-00-00';

    // ── Lifespan before auto-deletion (2 months = 60 days from soldout_at) ──
    $LIFESPAN_DAYS   = 60;
    $daysRemaining   = max(0, $LIFESPAN_DAYS - $daysSince);
    $isExpiringSoon  = $daysRemaining <= 7 && $daysRemaining > 0;
    $isExpiredToday  = $daysRemaining === 0;
?>
    <tr class="row-oos">
        <td><span class="td-code">#<?= (int)$batch['id'] ?></span></td>
        <td><span class="td-name"><?= htmlspecialchars($batch['name'] ?? '') ?></span></td>
        <td><a href="product.php?view=soldout&cat=<?= urlencode($batch['category'] ?? '') ?>"
               class="cat-chip"><?= htmlspecialchars($batch['category'] ?? '—') ?></a></td>
        <td style="color:var(--text2);"><?= htmlspecialchars($batch['brand'] ?? '') ?></td>
        <td style="color:var(--text3);font-size:10px;"><?= htmlspecialchars($batch['seller_store'] ?? '') ?></td>
        <td class="td-cap">
            ₱<?= number_format((float)$batch['purchase_price'], 2) ?>
            <?php if (($batch['capital_type'] ?? 'batch') === 'unit'): ?>
                <span class="cap-badge cap-unit">🧮 Unit</span>
            <?php else: ?>
                <span class="cap-badge cap-batch">📦 Batch</span>
            <?php endif; ?>
        </td>
        <td class="td-price">₱<?= number_format((float)$batch['price'], 2) ?></td>
        <td>
            <?php if (!empty($batch['purchase_date'])): ?>
                <span class="exp-badge exp-ok" style="background:rgba(68,136,255,.1);color:#88bbff;">
                    📅 <?= date('M j, Y', strtotime($batch['purchase_date'])) ?>
                </span>
            <?php else: ?><span style="color:var(--text3);">N/A</span><?php endif; ?>
        </td>
        <td>
            <?php if ($hasExp): ?>
                <span class="exp-badge exp-ok"><?= date('M j, Y', strtotime($expiry)) ?></span>
            <?php else: ?><span style="color:var(--text3);">N/A</span><?php endif; ?>
        </td>
        <td>
            <?php if (!empty($batch['image_path']) && file_exists(__DIR__ . '/../' . $batch['image_path'])): ?>
                <img src="/Store/<?= htmlspecialchars($batch['image_path']) ?>" class="prod-img" alt=""
                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                <div class="prod-img-ph" style="display:none;">📦</div>
            <?php else: ?>
                <div class="prod-img-ph">📦</div>
            <?php endif; ?>
        </td>
        <td><span class="qty-badge qty-oos">0 <?= $unit ?> left</span></td>
        <td>
            <div style="font-weight:700;color:var(--text);font-size:11px;">
                <?= $initialQty ?> <?= $unit ?> sold
            </div>
            <?php if ($initialQty > 0): ?>
                <div style="font-size:9px;color:#ff8888;font-weight:600;">-<?= $initialQty ?> deducted</div>
            <?php endif; ?>
        </td>
        <td style="white-space:nowrap;">
    <span style="color:var(--text2);">
        <?= !empty($batch['soldout_at']) ? date('M j, Y g:i A', strtotime($batch['soldout_at'])) : 'Unknown' ?>
    </span>
    <div style="color:var(--text3);font-size:9px;">
        <?= $daysSince ?> day<?= $daysSince !== 1 ? 's' : '' ?> ago
    </div>
    <div style="margin-top:4px;">
        <?php if ($isExpiredToday): ?>
            <span class="exp-badge exp-dead" style="font-size:9px;">
                🗑️ Deletes today
            </span>
        <?php elseif ($isExpiringSoon): ?>
            <span class="exp-badge exp-crit" style="font-size:9px;" title="This batch will be auto-deleted on the next cleanup run">
                ⏳ <?= $daysRemaining ?>d left
            </span>
        <?php else: ?>
            <span class="exp-badge exp-ok" style="font-size:9px;background:rgba(68,136,255,.1);color:#88bbff;">
                ✅ <?= $daysRemaining ?>d until auto-delete
            </span>
        <?php endif; ?>
    </div>
</td>
        <td style="white-space:nowrap;">
            <div style="display:flex;gap:4px;flex-wrap:wrap;">
              <button class="btn btn-dark btn-sm" onclick="openViewModal(<?= $batch['product_id'] ?>, 'soldout')" title="View Soldout Batches">👁️</button>
                <button class="btn btn-orange btn-sm" onclick="openRestockModal(<?= (int)$batch['product_id'] ?>)" title="Restock">📦</button>
               <button class="btn btn-red btn-sm" onclick="openDeleteBatchModal(<?= $batch['product_id'] ?>)" title="Delete Batches">🗑️</button>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php endif; ?>

<?php elseif (empty($activeBatches)): ?>
<tr>
    <td colspan="<?= $viewMode === 'expired' ? '15' : '14' ?>" style="text-align:center;padding:40px;color:var(--text3);">
        <?= $viewMode === 'expired' ? 'No expired products found.' : 'No products found. Add your first product!' ?>
    </td>
</tr>
<?php else: ?>
<?php foreach ($activeBatches as $batch): 
    // Use aggregated quantities with safe fallback for expired products
    if ($viewMode === 'expired') {
        // For expired products, use quantity/kg directly
        $curQty = ($batch['measurement_type'] === 'kg') ? (float)($batch['kg'] ?? 0) : (int)($batch['quantity'] ?? 0);
    } else {
        // For active products, use aggregated totals
        $curQty = ($batch['measurement_type'] === 'kg') ? (float)($batch['total_kg'] ?? 0) : (int)($batch['total_quantity'] ?? 0);
    }
 $unit = ($batch['measurement_type'] === 'kg') ? 'kg' : 'pcs';
$lowThr = ($batch['measurement_type'] === 'kg') ? $lowStockKg : $lowStockPieces;  // ✅ from settings
$isOOS = $curQty == 0;
$isLow = !$isOOS && $curQty <= $lowThr;
    
        // Use the nearest expiry date for expiry display (with safe fallback)
    $nearestExpiry = isset($batch['nearest_expiry_date']) ? $batch['nearest_expiry_date'] : null;
    $batchExpiry = isset($batch['expiry_date']) ? $batch['expiry_date'] : null;
    
    $expiry_date = !empty($nearestExpiry) ? $nearestExpiry : $batchExpiry;
    $hasExp = !empty($expiry_date) && $expiry_date != '0000-00-00' && $expiry_date != 'N/A';
    $isExpd = $hasExp && $expiry_date < $today;
    $isNear = $hasExp && !$isExpd && $expiry_date <= $fiveDaysFromNow;
    $dLeft = $hasExp ? floor((strtotime($expiry_date) - strtotime($today)) / (3600*24)) : null;
    
    $rowClass = '';
    if ($isExpd) $rowClass = 'row-expired';
    elseif ($isOOS) $rowClass = 'row-oos';
    elseif ($isLow) $rowClass = 'row-low';
    elseif ($isNear) $rowClass = 'row-nearing';
    
    $qtyClass = $isOOS ? 'qty-oos' : ($isLow ? 'qty-low' : 'qty-ok');
    
    // Get the expired record ID for deletion
    $expiredId = isset($batch['id']) ? $batch['id'] : (isset($batch['batch_id']) ? $batch['batch_id'] : 0);
?>
<tr class="<?= $rowClass ?>" data-expired-id="<?= $expiredId ?>">
    <?php if($viewMode === 'expired'): ?>
    <td style="text-align:center;">
        <input type="checkbox" class="expired-checkbox" data-id="<?= $expiredId ?>" onchange="updateDeleteButton()" style="width:16px;height:16px;cursor:pointer;">
    </td>
    <?php endif; ?>
        <td><span class="td-code"><?= htmlspecialchars($batch['code'] ?? '') ?></span></td>
    <td>
        <span class="td-name"><?= htmlspecialchars($batch['name'] ?? '') ?></span>
        <?php if ($viewMode !== 'expired'): ?>
        <?php if ($isNear && $isLow): ?>
        <span class="bell-wrap both">
            <i class="bi bi-bell-fill"></i>
            <span class="bell-tip">Low stock + Expires in <?= $dLeft ?>d</span>
        </span>
        <?php elseif ($isNear): ?>
        <span class="bell-wrap exp">
            <i class="bi bi-bell-fill"></i>
            <span class="bell-tip">Expires in <?= $dLeft ?>d</span>
        </span>
        <?php elseif ($isLow): ?>
        <span class="bell-wrap ls">
            <i class="bi bi-bell-fill"></i>
            <span class="bell-tip">Low stock: <?= $curQty ?> <?= $unit ?> left</span>
        </span>
        <?php endif; ?>
        <?php endif; ?>
    </td>
    <td><a href="product.php?view=active&cat=<?= urlencode($batch['category'] ?? '') ?>" class="cat-chip"><?= htmlspecialchars($batch['category'] ?? '—') ?></a></td>
    <td style="color:var(--text2);"><?= htmlspecialchars($batch['brand'] ?? '') ?></td>
    <td style="color:var(--text3);font-size:10px;"><?= htmlspecialchars($batch['seller_store'] ?? '') ?></td>
        <td class="td-cap">
        ₱<?= number_format($batch['purchase_price'], 2) ?>
        <?php if (($batch['capital_type'] ?? 'batch') === 'unit'): ?>
            <span class="cap-badge cap-unit" title="Capital is the cost per single piece/kg">🧮 Unit</span>
        <?php else: ?>
            <span class="cap-badge cap-batch" title="Capital is the total cost of the whole batch">📦 Batch</span>
        <?php endif; ?>
    </td>
    <td class="td-price">₱<?= number_format($batch['price'], 2) ?></td>
   <td>
    <?php if (!empty($batch['purchase_date'])): ?>
        <span class="exp-badge exp-ok" style="background:rgba(68,136,255,.1);color:#88bbff;">
            📅 <?= date('M j, Y', strtotime($batch['purchase_date'])) ?>
        </span>
    <?php else: ?>
        <span style="color:var(--text3);">N/A</span>
    <?php endif; ?>
</td>
       <td>
       <?php if ($hasExp && !empty($expiry_date) && $expiry_date != '0000-00-00'): ?>
    <?php if ($isExpd): ?>
        <span class="exp-badge exp-dead"><?= date('M j, Y', strtotime($expiry_date)) ?></span>
    <?php elseif ($dLeft !== null && $dLeft <= 5): ?>
        <span class="exp-badge exp-crit"><?= date('M j', strtotime($expiry_date)) ?> (<?= $dLeft ?>d)</span>
    <?php elseif ($dLeft !== null && $dLeft <= 30): ?>
        <span class="exp-badge exp-warn"><?= date('M j', strtotime($expiry_date)) ?> (<?= $dLeft ?>d)</span>
    <?php else: ?>
        <span class="exp-badge exp-ok"><?= date('M j, Y', strtotime($expiry_date)) ?></span>
    <?php endif; ?>
<?php else: ?>
    <span style="color:var(--text3);">N/A</span>
<?php endif; ?>
    </td>
   <td>
    <?php 
$image_path = !empty($batch['image_path']) ? $batch['image_path'] : null;

if (!empty($image_path)): 
    // Try different path combinations
    $fullPath = __DIR__ . '/../' . $image_path;
    $altPath = __DIR__ . '/' . $image_path;
    
    if (file_exists($fullPath)): ?>
        <img src="/Store/<?= htmlspecialchars($image_path) ?>" class="prod-img" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="prod-img-ph" style="display:none;">📦</div>
    <?php elseif (file_exists($altPath)): ?>
        <img src="<?= htmlspecialchars($image_path) ?>" class="prod-img" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="prod-img-ph" style="display:none;">📦</div>
    <?php else: ?>
        <div class="prod-img-ph">📦</div>
    <?php endif; ?>
<?php else: ?>
    <div class="prod-img-ph">📦</div>
<?php endif; ?>
</td>
    <td>
    <span class="qty-badge <?= $qtyClass ?>">
        <?= $curQty ?> <?= $unit ?>
    </span>
</td>
<td>
    <?php 
    // Match soldout table logic: show the batch-whole (initial) quantity
    if ($viewMode === 'expired') {
        // expired_products stores the batch's own initial columns
        $initQty = ($batch['measurement_type'] === 'kg')
            ? (float)($batch['initial_kg'] ?? $batch['kg'] ?? 0)
            : (int)($batch['initial_quantity'] ?? $batch['quantity'] ?? 0);
    } else {
        // active products: aggregate initial across active batches
        $initQty = ($batch['measurement_type'] === 'kg')
            ? (float)($batch['total_initial_kg'] ?? 0)
            : (int)($batch['total_initial_qty'] ?? 0);
    }
    $deducted = $initQty - $curQty;
    ?>
    <div style="font-weight:700;color:var(--text);font-size:11px;"><?= $initQty ?> <?= $unit ?></div>
    <?php if ($deducted > 0): ?>
    <div style="font-size:9px;color:#ff8888;font-weight:600;">-<?= $deducted ?> deducted</div>
    <?php endif; ?>
</td>
    <td>
        <?php if ($viewMode !== 'expired'): ?>
        <form action="product.php" method="POST" class="refill-form" style="flex-wrap:wrap;">
    <input type="hidden" name="sell_batch" value="1">
    <input type="hidden" name="batch_id" value="0">
        <input type="hidden" name="product_id" value="<?= isset($batch['product_id']) ? $batch['product_id'] : '' ?>">
            <input type="number" name="sell_quantity" placeholder="0" min="1" max="<?= $curQty ?>" class="refill-inp" required>
            <button type="submit" name="action" value="sell" class="rf-btn rf-dec" title="Sell">−</button>
            <button type="button" class="rf-btn rf-inc" title="Restock" onclick="openRestockModal(<?= $batch['product_id'] ?>)">+</button>
        </form>
        <?php else: ?>
        <span style="color:var(--text3);font-size:10px;">
            Expired: <?= date('M j, Y', strtotime($batch['expired_date'] ?? $batch['expiry_date'])) ?>
        </span>
        <?php endif; ?>
    </td>
    <td style="white-space:nowrap;">
    <?php if ($viewMode !== 'expired'): ?>
    <div style="display:flex;gap:4px;flex-wrap:wrap;">
        <!-- View Button -->
       <button class="btn btn-dark btn-sm" onclick="openViewModal(<?= $batch['product_id'] ?>, 'active')" title="View Active Batches">👁️</button>
        <!-- Edit Button -->
        <button class="btn btn-blue btn-sm" onclick="openEditModal(<?= $batch['product_id'] ?>)" title="Edit Product">
            ✏️
        </button>
        <!-- Restock Button -->
        <button class="btn btn-orange btn-sm" onclick="openRestockModal(<?= $batch['product_id'] ?>)" title="Restock">
            📦
        </button>
        <!-- Delete Button -->
<button class="btn btn-red btn-sm" onclick="openDeleteBatchModal(<?= $batch['product_id'] ?>)" title="Delete Batches">🗑️</button>
    </div>
    <?php else: ?>
    <div style="display:flex;gap:4px;flex-wrap:wrap;">
        <button class="btn btn-red btn-sm" onclick="deleteSingleExpired(<?= $expiredId ?>)" title="Delete from Expired">
            🗑️
        </button>
    </div>
    <?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
            </table>
        </div>
    </div>
</div>

</div><!-- end main -->

<!-- ═══════ ADD PRODUCT MODAL (3 Steps) ════════════════════════════════ -->
<div class="modal-overlay" id="addModal">
  <div class="modal-box" id="addModalBox">
    <div class="modal-hdr" id="addModalHdr">
      <div class="modal-hdr-top">
        <div style="display:flex;align-items:center;gap:10px;">
          <h3>➕ Add New Product</h3>
          <span class="modal-cat-pill" id="addCatPill" style="display:none;"></span>
        </div>
        <button class="mclose" onclick="closeModal('addModal')">✕</button>
      </div>
      <div class="step-tabs">
        <div class="step-tab active" onclick="goStep('add',1)" id="addTab1"><span class="st-num">1</span> Basic Info</div>
        <div class="step-tab" onclick="goStep('add',2)" id="addTab2"><span class="st-num">2</span> Stock & Pricing</div>
        <div class="step-tab" onclick="goStep('add',3)" id="addTab3"><span class="st-num">3</span> Dates & Photo</div>
      </div>
    </div>

    <form id="addProductForm" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="add_product" value="1">
      <div class="modal-body">

        <!-- STEP 1 -->
        <div class="step-panel active" id="addStep1">
          <div class="form-section">
            <div class="form-section-title">🏷 Product Identity</div>
            <div class="form-grid">
              <div class="form-group fg-span2">
                <label>Product Name *</label>
                <input type="text" name="name" id="addName" class="form-input" placeholder="e.g. Pandesal" required>
              </div>
              <div class="form-group">
                <label>Brand</label>
                <input type="text" name="brand" class="form-input" placeholder="e.g. Golden Crust">
              </div>
              <div class="form-group">
                <label>Category *</label>
                <input type="text" name="category" id="addCategory" list="catList" class="form-input" placeholder="e.g. Bread" required>
                <datalist id="catList">
                  <?php foreach($categories as $c): ?>
                    <option value="<?= htmlspecialchars($c['category']) ?>">
                  <?php endforeach; ?>
                </datalist>
              </div>
              <div class="form-group fg-span2">
                <label>Seller / Store *</label>
                <input type="text" name="seller" class="form-input" placeholder="e.g. Angeles Bakery Supplier" required>
              </div>
            </div>
          </div>
        </div>

        <!-- STEP 2 -->
        <div class="step-panel" id="addStep2">
          <div class="form-section">
            <div class="form-section-title">💰 Pricing</div>
            <div class="form-grid">
              <div class="form-group fg-span2">
                <label>Capital Type *</label>
                <div class="toggle-group" style="gap:6px;">
                  <div class="toggle-opt">
                    <input type="radio" name="capital_type" id="addCapBatch" value="batch" checked onchange="updateAddCapitalHint()">
                    <label for="addCapBatch">📦 Whole Batch Total</label>
                  </div>
                  <div class="toggle-opt">
                    <input type="radio" name="capital_type" id="addCapUnit" value="unit" onchange="updateAddCapitalHint()">
                    <label for="addCapUnit">🧮 Per Piece</label>
                  </div>
                </div>
                <small id="addCapitalHint" style="font-size:10px;color:var(--orange-lt);margin-top:4px;">
                  Enter the TOTAL cost you paid for this whole batch.
                </small>
              </div>
              <div class="form-group fg-span2">
                <label id="addPurchasePriceLabel">Total Batch Capital (₱) *</label>
                <input type="number" name="purchase_price" class="form-input" placeholder="e.g. 186000" step="0.01" min="0" required>
              </div>
              <div class="form-group fg-span2">
                <label>Selling Price (₱) *</label>
                <input type="number" name="price" class="form-input" placeholder="0.00" step="0.01" min="0" required>
              </div>
            </div>
          </div>

          <div class="form-section">
            <div class="form-section-title">📦 Measurement & Quantity</div>
            <div class="toggle-group" style="margin-bottom:11px;">
              <div class="toggle-opt">
                <input type="radio" name="measurement" id="addMPcs" value="pieces" checked onchange="toggleAddMeasure()">
                <label for="addMPcs">🧮 Pieces</label>
              </div>
              <div class="toggle-opt">
                <input type="radio" name="measurement" id="addMKg" value="kg" onchange="toggleAddMeasure()">
                <label for="addMKg">⚖ Kilograms</label>
              </div>
            </div>
            <div id="addPcsWrap">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (pieces) *</label>
      <input type="number" name="pieces" id="addPieces" class="form-input"
             placeholder="0" min="0" value="1" oninput="syncAddInitial('pieces')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (pieces) *</label>
      <input type="number" name="initial_pieces" id="addInitialPieces" class="form-input"
             placeholder="0" min="0" value="1">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original size of this batch — used for "Batch whole Qty" display.
      </small>
    </div>
  </div>
</div>
<div id="addKgWrap" style="display:none;">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (kg) *</label>
      <input type="number" name="kg" id="addKg" class="form-input"
             placeholder="0.00" min="0" step="0.01" value="1" oninput="syncAddInitial('kg')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (kg) *</label>
      <input type="number" name="initial_kg" id="addInitialKg" class="form-input"
             placeholder="0.00" min="0" step="0.01" value="1">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original weight of this batch — used for "Batch whole Qty" display.
      </small>
    </div>
  </div>
</div>
          </div>
        </div>

        <!-- STEP 3 -->
        <div class="step-panel" id="addStep3">
          <div class="form-section">
            <div class="form-section-title">📅 Dates</div>
            <div class="form-grid">
              <div class="form-group">
                <label>Date of Purchase</label>
                <input type="date" name="purchase_date" class="form-input">
              </div>
              <div class="form-group">
                <label>Expiry Status</label>
                <div class="toggle-group" style="gap:4px;">
                  <div class="toggle-opt">
                    <input type="radio" name="expiry_status" id="addExpHas" value="has_date" checked onchange="toggleAddExpiry()">
                    <label for="addExpHas" style="font-size:10px;">📅 Set Date</label>
                  </div>
                  <div class="toggle-opt">
                    <input type="radio" name="expiry_status" id="addExpNA" value="na" onchange="toggleAddExpiry()">
                    <label for="addExpNA" style="font-size:10px;">∞ N/A</label>
                  </div>
                </div>
              </div>
              <div class="form-group" id="addExpiryField">
                <label>Expiry Date</label>
                <input type="date" name="expiry_date" class="form-input">
              </div>
            </div>
          </div>
          <div class="form-section">
            <div class="form-section-title">🖼 Product Photo (Optional)</div>
            <div class="img-upload-zone">
              <input type="file" name="image_path" id="addImgInput" accept="image/*" onchange="previewAddImg(this)">
              <div class="uz-icon">📷</div>
              <div class="uz-text">Click to upload<br><small style="color:var(--text3);">JPG, PNG accepted</small></div>
              <img id="addImgPreview" class="img-preview-zone" src="" alt="">
            </div>
          </div>
        </div>

      </div><!-- /.modal-body -->

      <div class="modal-foot">
        <span class="step-indicator" id="addStepInd">Step 1 of 3</span>
        <div style="display:flex;gap:7px;">
          <button type="button" class="btn btn-dark" id="addPrevBtn" onclick="prevStep('add')" style="display:none;">‹ Back</button>
          <button type="button" class="btn btn-orange" id="addNextBtn" onclick="nextStep('add',3)">Next ›</button>
          <button type="submit" class="btn btn-green" id="addSubmitBtn" style="display:none;">✓ Add Product</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══════ RESTOCK MODAL ════════════════════════════════════════════════ -->
<div class="modal-overlay" id="restockModal">
  <div class="modal-box" id="restockModalBox">
    <div class="modal-hdr" id="restockModalHdr">
      <div class="modal-hdr-top">
        <h3>📦 Restock / New Arrival</h3>
        <button class="mclose" onclick="closeModal('restockModal')">✕</button>
      </div>
      <div class="step-tabs">
        <div class="step-tab active" onclick="goStep('restock',1)" id="restockTab1">
          <span class="st-num">1</span> Supplier Info
        </div>
        <div class="step-tab" onclick="goStep('restock',2)" id="restockTab2">
          <span class="st-num">2</span> Stock & Pricing
        </div>
        <div class="step-tab" onclick="goStep('restock',3)" id="restockTab3">
          <span class="st-num">3</span> Dates & Confirm
        </div>
      </div>
    </div>

    <form id="restockProductForm" method="POST" novalidate>
      <input type="hidden" name="restock_product" value="1">
      <input type="hidden" name="product_id" id="restockProductId">
      <div class="modal-body">
        <!-- STEP 1 -->
        <div class="step-panel active" id="restockStep1">
          <div class="form-section">
            <div class="form-section-title">🏷 Supplier Information</div>
            <div class="form-grid">
              <div class="form-group fg-span2">
                <label>Product Name</label>
                <input type="text" id="restockProductName" class="form-input" disabled>
              </div>
              <div class="form-group fg-span2">
                <label>Seller / Supplier *</label>
               <input type="text" name="restock_seller" class="form-input" placeholder="e.g. New Supplier Name" required>
              </div>
              <div class="form-group fg-span2">
                <label>Notes (Optional)</label>
                <input type="text" name="restock_notes" class="form-input" placeholder="Any notes about this batch">
              </div>
            </div>
          </div>
        </div>

              <!-- STEP 2 -->
        <div class="step-panel" id="restockStep2">
          <div class="form-section">
            <div class="form-section-title">💰 Pricing</div>
            <div class="form-grid">
              <div class="form-group fg-span2">
                <label>Capital Type *</label>
                <div class="toggle-group" style="gap:6px;">
                  <div class="toggle-opt">
                    <input type="radio" name="restock_capital_type" id="restockCapBatch" value="batch" checked onchange="updateRestockCapitalHint()">
                    <label for="restockCapBatch">📦 Whole Batch Total</label>
                  </div>
                  <div class="toggle-opt">
                    <input type="radio" name="restock_capital_type" id="restockCapUnit" value="unit" onchange="updateRestockCapitalHint()">
                    <label for="restockCapUnit">🧮 Per Piece</label>
                  </div>
                </div>
                <small id="restockCapitalHint" style="font-size:10px;color:var(--orange-lt);margin-top:4px;">
                  Enter the TOTAL cost of this new batch.
                </small>
              </div>
              <div class="form-group fg-span2">
                <label id="restockPurchasePriceLabel">Total Batch Capital (₱) *</label>
                <input type="number" name="restock_purchase_price" class="form-input" placeholder="0.00" step="0.01" min="0">
              </div>
              <div class="form-group fg-span2">
                <label>Selling Price (₱) *</label>
                <input type="number" name="restock_price" class="form-input" placeholder="0.00" step="0.01" min="0">
              </div>
            </div>
          </div>
          <div class="form-section">
            <div class="form-section-title">📦 Quantity</div>
            <div class="toggle-group" style="margin-bottom:11px;">
              <div class="toggle-opt">
                <input type="radio" name="restock_measurement" id="restockMPcs" value="pieces" checked onchange="toggleRestockMeasure()">
                <label for="restockMPcs">🧮 Pieces</label>
              </div>
              <div class="toggle-opt">
                <input type="radio" name="restock_measurement" id="restockMKg" value="kg" onchange="toggleRestockMeasure()">
                <label for="restockMKg">⚖ Kilograms</label>
              </div>
            </div>
<div id="restockPcsWrap">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (pieces) *</label>
      <input type="number" name="restock_pieces" id="restockPieces" class="form-input"
             placeholder="0" min="0" oninput="syncRestockInitial('pieces')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (pieces) *</label>
      <input type="number" name="restock_initial_pieces" id="restockInitialPieces" class="form-input"
             placeholder="0" min="0">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original size of this batch.
      </small>
    </div>
  </div>
</div>
<div id="restockKgWrap" style="display:none;">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (kg) *</label>
      <input type="number" name="restock_kg" id="restockKg" class="form-input"
             placeholder="0.00" min="0" step="0.01" oninput="syncRestockInitial('kg')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (kg) *</label>
      <input type="number" name="restock_initial_kg" id="restockInitialKg" class="form-input"
             placeholder="0.00" min="0" step="0.01">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original weight of this batch.
      </small>
    </div>
  </div>
</div>
          </div>
        </div>

        <!-- STEP 3 -->
        <div class="step-panel" id="restockStep3">
          <div class="form-section">
            <div class="form-section-title">📅 Dates</div>
            <div class="form-grid">
              <div class="form-group">
                <label>Date of Purchase</label>
                <input type="date" name="restock_purchase_date" class="form-input" value="<?= date('Y-m-d') ?>">
              </div>
              <div class="form-group">
                <label>Expiry Status</label>
                <div class="toggle-group" style="gap:4px;">
                  <div class="toggle-opt">
                    <input type="radio" name="restock_expiry_status" id="restockExpHas" value="has_date" checked onchange="toggleRestockExpiry()">
                    <label for="restockExpHas" style="font-size:10px;">📅 Set Date</label>
                  </div>
                  <div class="toggle-opt">
                    <input type="radio" name="restock_expiry_status" id="restockExpNA" value="na" onchange="toggleRestockExpiry()">
                    <label for="restockExpNA" style="font-size:10px;">∞ N/A</label>
                  </div>
                </div>
              </div>
              <div class="form-group" id="restockExpiryField">
                <label>Expiry Date</label>
                <input type="date" name="restock_expiry_date" class="form-input">
              </div>
            </div>
          </div>
          <div class="form-section" style="background:rgba(255,136,0,.05);padding:12px;border:1px solid rgba(255,136,0,.2);">
            <div style="font-size:11px;color:var(--text2);">
              <strong>📌 Note:</strong> This will create a new batch with its own seller, price, and expiry date.
              Each batch is tracked separately for accurate inventory management.
            </div>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <span class="step-indicator" id="restockStepInd">Step 1 of 3</span>
        <div style="display:flex;gap:7px;">
          <button type="button" class="btn btn-dark" id="restockPrevBtn" onclick="prevStep('restock')" style="display:none;">‹ Back</button>
          <button type="button" class="btn btn-orange" id="restockNextBtn" onclick="nextStep('restock',3)">Next ›</button>
          <button type="submit" class="btn btn-green" id="restockSubmitBtn" style="display:none;">✓ Confirm Restock</button>
        </div>
      </div>
    </form>
  </div>
</div>
<!-- ═══════ VIEW PRODUCT MODAL ════════════════════════════════════════════ -->
<div class="modal-overlay" id="viewModal">
    <div class="modal-box" id="viewModalBox">
        <div class="modal-hdr" id="viewModalHdr">
            <div class="modal-hdr-top">
                <h3>👁️ Product Details</h3>
                <button class="mclose" onclick="closeModal('viewModal')">✕</button>
            </div>
        </div>
        <div class="modal-body" id="viewModalBody">
            <div style="text-align:center;padding:20px;">
                <div class="spinner">Loading...</div>
            </div>
        </div>
        <div class="modal-foot">
            <span></span>
            <button class="btn btn-dark" onclick="closeModal('viewModal')">Close</button>
        </div>
    </div>
</div>
<!-- MOVE THIS HERE - BEFORE JS DATA -->
<div class="modal-overlay" id="editModal">
    <div class="modal-box" id="editModalBox">
        <div class="modal-hdr" id="editModalHdr">
            <div class="modal-hdr-top">
                <h3>✏️ Edit Product</h3>
                <button class="mclose" onclick="closeModal('editModal')">✕</button>
            </div>
            <div class="step-tabs">
                <div class="step-tab active" onclick="goStep('edit',1)" id="editTab1">
                    <span class="st-num">1</span> Basic Info
                </div>
                <div class="step-tab" onclick="goStep('edit',2)" id="editTab2">
                    <span class="st-num">2</span> Stock & Pricing
                </div>
                <div class="step-tab" onclick="goStep('edit',3)" id="editTab3">
                    <span class="st-num">3</span> Dates & Photo
                </div>
            </div>
        </div>
  <form id="editProductForm" method="POST" enctype="multipart/form-data" onsubmit="return submitEditForm(this)">
    <input type="hidden" name="update_product" value="1">
    <input type="hidden" name="product_id" id="editProductId">
    <input type="hidden" name="edit_batch_id" id="editBatchId" value="0">
            <div class="modal-body" id="editModalBody">
                <!-- EDIT STEP 1 -->
                <div class="step-panel active" id="editStep1">
                    <div class="form-section">
                        <div class="form-section-title">🏷️ Product Identity</div>
                        <div class="form-grid">
                            <div class="form-group fg-span2">
                                <label>Product Name *</label>
                                <input type="text" name="name" id="editName" class="form-input" required>
                            </div>
                            <div class="form-group">
                                <label>Brand</label>
                                <input type="text" name="brand" id="editBrand" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>Category *</label>
                                <input type="text" name="category" id="editCategory" list="catList" class="form-input" required>
                            </div>
                            <div class="form-group fg-span2">
                                <label>Seller / Store</label>
                                <input type="text" name="seller_store" id="editSellerStore" class="form-input">
                            </div>
                        </div>
                    </div>
                </div>
                             <!-- EDIT STEP 2 -->
                <div class="step-panel" id="editStep2">
                    <div class="form-section">
                        <div class="form-section-title">💰 Pricing</div>
                        <div class="form-grid">
                            <div class="form-group fg-span2">
                                <label>Capital Type *</label>
                                <div class="toggle-group" style="gap:6px;">
                                    <div class="toggle-opt">
                                        <input type="radio" name="edit_capital_type" id="editCapBatch" value="batch" onchange="updateEditCapitalHint()">
                                        <label for="editCapBatch">📦 Whole Batch Total</label>
                                    </div>
                                    <div class="toggle-opt">
                                        <input type="radio" name="edit_capital_type" id="editCapUnit" value="unit" onchange="updateEditCapitalHint()">
                                        <label for="editCapUnit">🧮 Per Piece</label>
                                    </div>
                                </div>
                                <small id="editCapitalHint" style="font-size:10px;color:var(--orange-lt);margin-top:4px;"></small>
                            </div>
                            <div class="form-group fg-span2">
                                <label id="editPurchasePriceLabel">Capital (₱) *</label>
                                <input type="number" name="purchase_price" id="editPurchasePrice" class="form-input" step="0.01" min="0" required>
                            </div>
                            <div class="form-group fg-span2">
                                <label>Selling Price (₱) *</label>
                                <input type="number" name="price" id="editPrice" class="form-input" step="0.01" min="0" required>
                            </div>
                        </div>
                    </div>
                    <div class="form-section">
                        <div class="form-section-title">📦 Measurement & Quantity</div>
                        <div class="toggle-group" style="margin-bottom:11px;">
                            <div class="toggle-opt">
                                <input type="radio" name="edit_measurement" id="editMPcs" value="pieces" onchange="toggleEditMeasure()">
                                <label for="editMPcs">🧮 Pieces</label>
                            </div>
                            <div class="toggle-opt">
                                <input type="radio" name="edit_measurement" id="editMKg" value="kg" onchange="toggleEditMeasure()">
                                <label for="editMKg">⚖ Kilograms</label>
                            </div>
                        </div>
                       <div id="editPcsWrap">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (pieces) *</label>
      <input type="number" name="pieces" id="editPieces" class="form-input"
             placeholder="0" min="0"
             oninput="syncEditInitial('pieces')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (pieces) *</label>
      <input type="number" name="initial_pieces" id="editInitialPieces" class="form-input"
             placeholder="0" min="0">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original size of this batch.
      </small>
    </div>
  </div>
</div>
<div id="editKgWrap" style="display:none;">
  <div class="form-grid">
    <div class="form-group">
      <label>Current Stock (kg) *</label>
      <input type="number" name="kg" id="editKg" class="form-input"
             placeholder="0.00" min="0" step="0.01"
             oninput="syncEditInitial('kg')">
    </div>
    <div class="form-group">
      <label>Batch Whole Qty (kg) *</label>
      <input type="number" name="initial_kg" id="editInitialKg" class="form-input"
             placeholder="0.00" min="0" step="0.01">
      <small style="font-size:9px;color:var(--text3);margin-top:2px;">
        Original weight of this batch.
      </small>
    </div>
  </div>
</div>
                    </div>
                </div>
                <!-- EDIT STEP 3 -->
                <div class="step-panel" id="editStep3">
                    <div class="form-section">
                        <div class="form-section-title">📅 Dates</div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Date of Purchase</label>
                                <input type="date" name="purchase_date" id="editPurchaseDate" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>Expiry Status</label>
                                <div class="toggle-group" style="gap:4px;">
                                    <div class="toggle-opt">
                                        <input type="radio" name="edit_expiry_status" id="editExpHas" value="has_date" checked onchange="toggleEditExpiry()">
                                        <label for="editExpHas" style="font-size:10px;">📅 Set Date</label>
                                    </div>
                                    <div class="toggle-opt">
                                        <input type="radio" name="edit_expiry_status" id="editExpNA" value="na" onchange="toggleEditExpiry()">
                                        <label for="editExpNA" style="font-size:10px;">∞ N/A</label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group" id="editExpiryField">
                                <label>Expiry Date</label>
                                <input type="date" name="expiry_date" id="editExpiryDate" class="form-input">
                            </div>
                        </div>
                    </div>
                    <div class="form-section">
                        <div class="form-section-title">🖼️ Product Photo</div>
                        <div style="display:flex;gap:12px;align-items:flex-start;">
                            <img id="editImgPreview" src="" alt="" style="width:68px;height:68px;object-fit:cover;border-radius:8px;border:1px solid var(--border);flex-shrink:0;display:none;">
                            <div class="img-upload-zone" style="flex:1;">
                                <input type="file" name="edit_image_path" id="editImgInput" accept="image/*" onchange="previewEditImg(this)">
                                <div class="uz-icon">📷</div>
                                <div class="uz-text">Click to change<br><small style="color:var(--text3);">Leave empty to keep current</small></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="step-indicator" id="editStepInd">Step 1 of 3</span>
                <div style="display:flex;gap:7px;">
                    <button type="button" class="btn btn-dark" id="editPrevBtn" onclick="prevStep('edit')" style="display:none;">‹ Back</button>
                    <button type="button" class="btn btn-orange" id="editNextBtn" onclick="nextStep('edit',3)">Next ›</button>
                    <button type="submit" class="btn btn-green" id="editSubmitBtn" style="display:none;">💾 Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>
<!-- ═══════ BATCH SELECTION MODAL ════════════════════════════════════════ -->
<div class="modal-overlay" id="batchSelectModal">
    <div class="modal-box" id="batchSelectModalBox">
        <div class="modal-hdr" id="batchSelectModalHdr">
            <div class="modal-hdr-top">
                <h3>📦 Select Batch to Edit</h3>
                <button class="mclose" onclick="closeModal('batchSelectModal')">✕</button>
            </div>
        </div>
        <div class="modal-body" id="batchSelectModalBody">
            <div style="text-align:center;padding:20px;">
                <div class="spinner">Loading batches...</div>
            </div>
        </div>
        <div class="modal-foot">
            <span style="font-size:10px;color:var(--text3);">Choose a batch to edit its details</span>
            <button class="btn btn-dark" onclick="closeModal('batchSelectModal')">Cancel</button>
        </div>
    </div>
</div>

<!-- ═══════ DELETE BATCH SELECTION MODAL ════════════════════════════════════════ -->
<div class="modal-overlay" id="deleteBatchModal">
    <div class="modal-box" id="deleteBatchModalBox">
        <div class="modal-hdr" id="deleteBatchModalHdr">
            <div class="modal-hdr-top">
                <h3>🗑️ Select Batches to Delete</h3>
                <button class="mclose" onclick="closeModal('deleteBatchModal')">✕</button>
            </div>
        </div>
        <div class="modal-body" id="deleteBatchModalBody">
            <div style="text-align:center;padding:20px;">
                <div class="spinner">Loading batches...</div>
            </div>
        </div>
        <div class="modal-foot">
            <span style="font-size:10px;color:var(--text3);">Select one or more batches to permanently delete</span>
            <div style="display:flex;gap:7px;">
                <button class="btn btn-dark" onclick="closeModal('deleteBatchModal')">Cancel</button>
                <button class="btn btn-red" id="confirmDeleteBatchesBtn" onclick="confirmDeleteSelectedBatches()" disabled>🗑️ Delete Selected</button>
            </div>
        </div>
    </div>
</div>
<!-- JS DATA -->
<script>
<?php
// Ensure all variables exist with default values
if (!isset($lowStockItems) || !is_array($lowStockItems)) $lowStockItems = [];
if (!isset($outOfStockItems) || !is_array($outOfStockItems)) $outOfStockItems = [];
if (!isset($expiringItems) || !is_array($expiringItems)) $expiringItems = [];
if (!isset($expiredItems) || !is_array($expiredItems)) $expiredItems = [];

// For lowStockItems - map safely with error handling
$lowStockMapped = [];
try {
    foreach ($lowStockItems as $r) {
        $lowStockMapped[] = [
            'code' => isset($r['code']) ? $r['code'] : '',
            'name' => isset($r['name']) ? $r['name'] : '',
            'measurement_type' => isset($r['measurement_type']) ? $r['measurement_type'] : '',
            'pieces' => isset($r['pieces']) ? (int)$r['pieces'] : 0,
            'kg' => isset($r['kg']) ? (float)$r['kg'] : 0
        ];
    }
} catch (Exception $e) {
    $lowStockMapped = [];
}

// For outOfStockItems - map safely
$outOfStockMapped = [];
try {
    foreach ($outOfStockItems as $r) {
        $outOfStockMapped[] = [
            'code' => isset($r['code']) ? $r['code'] : '',
            'name' => isset($r['name']) ? $r['name'] : '',
            'measurement_type' => isset($r['measurement_type']) ? $r['measurement_type'] : ''
        ];
    }
} catch (Exception $e) {
    $outOfStockMapped = [];
}

// For expiringItems - clean up
$expiringMapped = [];
try {
    foreach ($expiringItems as $r) {
        $expiringMapped[] = [
            'id' => isset($r['id']) ? (int)$r['id'] : 0,
            'code' => isset($r['code']) ? $r['code'] : '',
            'name' => isset($r['name']) ? $r['name'] : '',
            'expiry_date' => isset($r['expiry_date']) ? $r['expiry_date'] : '',
            'days_remaining' => isset($r['days_remaining']) ? (int)$r['days_remaining'] : 0
        ];
    }
} catch (Exception $e) {
    $expiringMapped = [];
}

// For expiredItems - clean up
$expiredMapped = [];
try {
    foreach ($expiredItems as $r) {
        $expiredMapped[] = [
            'id' => isset($r['id']) ? (int)$r['id'] : 0,
            'code' => isset($r['code']) ? $r['code'] : '',
            'name' => isset($r['name']) ? $r['name'] : '',
            'expiry_date' => isset($r['expiry_date']) ? $r['expiry_date'] : '',
            'days_expired' => isset($r['days_expired']) ? (int)$r['days_expired'] : 0
        ];
    }
} catch (Exception $e) {
    $expiredMapped = [];
}

// Now encode with error suppression
$lowStockJson = json_encode($lowStockMapped);
$outOfStockJson = json_encode($outOfStockMapped);
$expiringJson = json_encode($expiringMapped);
$expiredJson = json_encode($expiredMapped);

// If JSON encoding failed, use empty array
if ($lowStockJson === false) $lowStockJson = '[]';
if ($outOfStockJson === false) $outOfStockJson = '[]';
if ($expiringJson === false) $expiringJson = '[]';
if ($expiredJson === false) $expiredJson = '[]';
?>
const lowStockItems   = <?= $lowStockJson ?>;
const outOfStockItems = <?= $outOfStockJson ?>;
const expiringItems   = <?= $expiringJson ?>;
const expiredItems    = <?= $expiredJson ?>;
</script>
<script>
/* Clock */
function updateClock(){document.getElementById('currentTime').textContent=new Date().toLocaleString('en-US',{timeZone:'Asia/Manila',weekday:'short',year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true});}
setInterval(updateClock,1000); updateClock();
const existingProducts = <?= json_encode($existingNames, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
/* Sidebar */
function toggleSidebar(){const sb=document.getElementById('sidebar');sb.style.display=sb.style.display==='flex'?'none':'flex';document.getElementById('menuBtn').textContent=sb.style.display==='flex'?'✖':'☰';}
function toggleSub(btn){const sub=btn.nextElementSibling;const o=sub.classList.toggle('open');btn.classList.toggle('open',o);}

/* Modal */
function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.classList.remove('show');
        document.body.classList.remove('modal-open');
    }
}
function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.classList.add('show');
        document.body.classList.add('modal-open');
    }
}
document.addEventListener('click', function(e) {
    // If the click landed on a modal overlay background (not the box)
    if (e.target.classList.contains('modal-overlay')) {
        e.stopPropagation();
        // Optional: subtle shake so the user knows the click is ignored
        const box = e.target.querySelector('.modal-box');
        if (box) {
            box.animate(
                [
                    { transform: 'translateX(0)' },
                    { transform: 'translateX(-4px)' },
                    { transform: 'translateX(4px)' },
                    { transform: 'translateX(0)' }
                ],
                { duration: 200, easing: 'ease-in-out' }
            );
        }
    }
}, true);

/* ── Open Add Modal with optional category pre-fill ── */
function openAddModal(cat) {
    // Reset steps
    stepState.add = 1;
    renderStep('add');
    //  Clear any leftover duplicate lock + name value from a previous attempt
    clearDuplicateLock();
    const nameInput = document.getElementById('addName');
    if (nameInput) nameInput.value = '';
    // Pre-fill category
    const catInput = document.getElementById('addCategory');
    const pill = document.getElementById('addCatPill');
    if (cat) {
        catInput.value = cat;
        pill.textContent = '📂 ' + cat;
        pill.style.display = 'inline-flex';
    } else {
        catInput.value = '';
        pill.style.display = 'none';
    }
    openModal('addModal');
    makeDraggable('addModalBox', 'addModalHdr');
}
/* ── Step logic ── */
const stepState = {add: 1, edit: 1, restock: 1};

function renderStep(p) {
    // Check if stepState[p] exists
    if (!stepState[p]) return;
    
    const cur = stepState[p], total = 3;
    for (let i = 1; i <= total; i++) {
        const panel = document.getElementById(p + 'Step' + i);
        if (panel) panel.classList.toggle('active', i === cur);
        
        const tab = document.getElementById(p + 'Tab' + i);
        if (tab) {
            tab.classList.remove('active', 'done');
            if (i === cur) tab.classList.add('active');
            else if (i < cur) tab.classList.add('done');
        }
    }
    
    const indicator = document.getElementById(p + 'StepInd');
    if (indicator) indicator.textContent = 'Step ' + cur + ' of ' + total;
    
    const prev = document.getElementById(p + 'PrevBtn');
    const next = document.getElementById(p + 'NextBtn');
    const sub = document.getElementById(p + 'SubmitBtn');
    
    if (prev) prev.style.display = cur > 1 ? '' : 'none';
    if (next) next.style.display = cur < total ? '' : 'none';
    if (sub) sub.style.display = cur === total ? '' : 'none';
}
function nextStep(p, total) {
    // Check if we're on the restock form and moving from step 1 to step 2
    if (p === 'restock' && stepState[p] === 1) {
        const sellerInput = document.querySelector('input[name="restock_seller"]');
        if (sellerInput && !sellerInput.value.trim()) {
            Swal.fire({
                icon: 'warning',
                title: 'Missing Information',
                text: 'Please enter the seller/supplier name.',
                background: '#1e2330',
                color: '#e8eaf0'
            });
            return;
        }
    }
    
    // Check if we're on the restock form and moving from step 2 to step 3
    if (p === 'restock' && stepState[p] === 2) {
        const measurement = document.querySelector('input[name="restock_measurement"]:checked');
        if (measurement && measurement.value === 'pieces') {
            const piecesInput = document.querySelector('input[name="restock_pieces"]');
            if (piecesInput && (!piecesInput.value || parseInt(piecesInput.value) < 1)) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please enter the quantity in pieces.',
                    background: '#1e2330',
                    color: '#e8eaf0'
                });
                return;
            }
        } else if (measurement && measurement.value === 'kg') {
            const kgInput = document.querySelector('input[name="restock_kg"]');
            if (kgInput && (!kgInput.value || parseFloat(kgInput.value) < 0.01)) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please enter the quantity in kg.',
                    background: '#1e2330',
                    color: '#e8eaf0'
                });
                return;
            }
        }
        
        const purchasePrice = document.querySelector('input[name="restock_purchase_price"]');
        const price = document.querySelector('input[name="restock_price"]');
        if (purchasePrice && !purchasePrice.value) {
            Swal.fire({
                icon: 'warning',
                title: 'Missing Information',
                text: 'Please enter the capital price.',
                background: '#1e2330',
                color: '#e8eaf0'
            });
            return;
        }
        if (price && !price.value) {
            Swal.fire({
                icon: 'warning',
                title: 'Missing Information',
                text: 'Please enter the selling price.',
                background: '#1e2330',
                color: '#e8eaf0'
            });
            return;
        }
    }
    
    // Move to next step
    if (stepState[p] < total) {
        stepState[p]++;
        renderStep(p);
    }
}
function prevStep(p){if(stepState[p]>1){stepState[p]--;renderStep(p);}}
function goStep(p,n){stepState[p]=n;renderStep(p);}

/* ── Measurement toggles ── */
function toggleAddMeasure(){
  const v = document.querySelector('input[name="measurement"]:checked');
  if (!v) return;
  const val = v.value;
  const pcsWrap = document.getElementById('addPcsWrap');
  const kgWrap = document.getElementById('addKgWrap');
  if (pcsWrap) pcsWrap.style.display = val === 'pieces' ? '' : 'none';
  if (kgWrap) kgWrap.style.display = val === 'kg' ? '' : 'none';
}

function toggleEditMeasure(){
  const v = document.querySelector('input[name="edit_measurement"]:checked');
  if (!v) {
    // If no radio is checked, default to pieces
    const pcsRadio = document.getElementById('editMPcs');
    if (pcsRadio) pcsRadio.checked = true;
    const pcsWrap = document.getElementById('editPcsWrap');
    const kgWrap = document.getElementById('editKgWrap');
    if (pcsWrap) pcsWrap.style.display = '';
    if (kgWrap) kgWrap.style.display = 'none';
    return;
  }
  const val = v.value;
  const pcsWrap = document.getElementById('editPcsWrap');
  const kgWrap = document.getElementById('editKgWrap');
  if (pcsWrap) pcsWrap.style.display = val === 'pieces' ? '' : 'none';
  if (kgWrap) kgWrap.style.display = val === 'kg' ? '' : 'none';
}

function toggleAddExpiry(){
  const v = document.querySelector('input[name="expiry_status"]:checked');
  if (!v) return;
  const val = v.value;
  const expiryField = document.getElementById('addExpiryField');
  if (expiryField) expiryField.style.display = val === 'na' ? 'none' : '';
}

function toggleEditExpiry(){
  const v = document.querySelector('input[name="edit_expiry_status"]:checked');
  if (!v) {
    // If no radio is checked, default to has_date
    const hasRadio = document.getElementById('editExpHas');
    if (hasRadio) hasRadio.checked = true;
    const expiryField = document.getElementById('editExpiryField');
    if (expiryField) expiryField.style.display = '';
    return;
  }
  const val = v.value;
  const expiryField = document.getElementById('editExpiryField');
  if (expiryField) expiryField.style.display = val === 'na' ? 'none' : '';
}
/* ── Image preview ── */
function previewAddImg(input){
  if(!input.files||!input.files[0]) return;
  const r=new FileReader(); r.onload=e=>{const img=document.getElementById('addImgPreview');img.src=e.target.result;img.style.display='block';};
  r.readAsDataURL(input.files[0]);
}
function previewEditImg(input){
  if(!input.files||!input.files[0]) return;
  const r=new FileReader(); r.onload=e=>{const img=document.getElementById('editImgPreview');img.src=e.target.result;img.style.display='block';};
  r.readAsDataURL(input.files[0]);
}

/* ── Open Edit Modal - Show batch selection first ── */
function openEditModal(id) {
    // Show batch selection modal first
    const batchModal = document.getElementById('batchSelectModal');
    const batchBody = document.getElementById('batchSelectModalBody');
    if (!batchModal || !batchBody) {
        console.error('Batch selection modal not found');
        return;
    }
    // Show loading
    batchBody.innerHTML = '<div style="text-align:center;padding:20px;"><div class="spinner">Loading batches...</div></div>';
    openModal('batchSelectModal');
    makeDraggable('batchSelectModalBox', 'batchSelectModalHdr');
    fetch(`get_product.php?id=${id}`)
        .then(r => r.json())
        .then(p => {
            if (p.error) throw new Error(p.error);
            
            if (p.batches && p.batches.length > 0) {
                let batchesHtml = `
                    <div style="padding:10px;">
                        <div style="margin-bottom:10px;padding:10px;background:var(--bg3);border-radius:8px;">
                            <span style="font-weight:700;color:var(--text);">${p.name}</span>
                            <span class="td-code" style="margin-left:8px;">${p.code}</span>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:8px;">
                `;
                p.batches.forEach(batch => {
                    const statusColor = batch.status === 'active' ? '#4dff88' : batch.status === 'soldout' ? '#ff8888' : '#ffcc66';
                    const qty = batch.measurement_type === 'kg' ? parseFloat(batch.kg).toFixed(2) + ' kg' : parseInt(batch.quantity) + ' pcs';
                    batchesHtml += `
                        <div style="background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:12px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;transition:all .15s;" 
                             onmouseover="this.style.borderColor='var(--orange)'" 
                             onmouseout="this.style.borderColor='var(--border)'"
                             onclick="openEditBatchModal(${p.id}, ${batch.id})">
                            <div>
                                <div style="font-weight:700;color:var(--text);">Batch #${batch.id}</div>
                                <div style="font-size:10px;color:var(--text3);margin-top:3px;">
                                    Seller: ${batch.seller_store || '—'} | Qty: ${qty} | Expiry: ${batch.expiry_date || 'N/A'}
                                </div>
                            </div>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="font-size:9px;padding:2px 8px;border-radius:10px;background:${statusColor}20;color:${statusColor};font-weight:700;">${batch.status.toUpperCase()}</span>
                                <span style="color:var(--orange-lt);">✏️</span>
                            </div>
                        </div>
                    `;
                });
                
                batchesHtml += `
                        </div>
                    </div>
                `;
                
                batchBody.innerHTML = batchesHtml;
            } else {
                batchBody.innerHTML = `
                    <div style="text-align:center;padding:40px;color:var(--text3);">
                        <div style="font-size:48px;">📦</div>
                        <p>No batches available for this product</p>
                    </div>
                `;
            }
        })
        .catch(e => {
            batchBody.innerHTML = `
                <div style="text-align:center;padding:40px;color:#ff4444;">
                    <p>Error loading batches</p>
                    <p style="font-size:12px;color:var(--text3);">${e.message}</p>
                </div>
            `;
        });
}

/* ── Open Edit Modal for specific batch ── */
function openEditBatchModal(productId, batchId) {
    // Close batch selection modal
    closeModal('batchSelectModal');
    // Open edit modal
    const modalEl = document.getElementById('editModal');
    if (!modalEl) {
        console.error('Edit modal not found');
        return;
    }
    openModal('editModal');
    makeDraggable('editModalBox', 'editModalHdr');
    // Show loading state
    const loadingOverlay = document.createElement('div');
    loadingOverlay.id = 'editLoadingOverlay';
    loadingOverlay.style.cssText = 'position:absolute;top:0;left:0;right:0;bottom:0;background:rgba(30,35,48,0.9);display:flex;align-items:center;justify-content:center;z-index:10;';
    loadingOverlay.innerHTML = '<div style="text-align:center;color:#fff;">Loading batch data...</div>';
    const existingOverlay = document.getElementById('editLoadingOverlay');
    if (existingOverlay) existingOverlay.remove();
    const modalBox = document.getElementById('editModalBox');
    if (modalBox) {
        modalBox.style.position = 'relative';
        modalBox.appendChild(loadingOverlay);
    }
    
    fetch(`get_batch.php?id=${batchId}`)
        .then(r => {
            if (!r.ok) throw new Error(`HTTP ${r.status}: ${r.statusText}`);
            return r.json();
        })
        .then(batch => {
            if (batch.error) throw new Error(batch.error);
            // Remove loading overlay
            const overlay = document.getElementById('editLoadingOverlay');
            if (overlay) overlay.remove();
            // Helper functions
            function setValue(id, value, defaultValue = '') {
                const el = document.getElementById(id);
                if (el) {
                    el.value = (value !== null && value !== undefined) ? value : defaultValue;
                    return true;
                }
                return false;
            }
            function setChecked(id, checked) {
                const el = document.getElementById(id);
                if (el) {
                    el.checked = checked;
                    return true;
                }
                return false;
            }
            // Set batch ID
            setValue('editProductId', batch.product_id);
            setValue('editBatchId', batch.id);
            // Set all values from batch data
            setValue('editName', batch.name);
            setValue('editCategory', batch.category);
            setValue('editBrand', batch.brand);
            setValue('editSellerStore', batch.seller_store);
            setValue('editPurchasePrice', batch.purchase_price);
            // Set capital type radio
            const capType = batch.capital_type || 'batch';
            setChecked('editCapBatch', capType === 'batch');
            setChecked('editCapUnit',  capType === 'unit');
            updateEditCapitalHint();
            setValue('editPrice', batch.price);
            setValue('editPurchaseDate', batch.purchase_date);
            // Handle expiry
            const hasExp = batch.expiry_date && batch.expiry_date !== 'N/A' && batch.expiry_date !== '0000-00-00';
            setChecked('editExpHas', hasExp);
            setChecked('editExpNA', !hasExp);
            setValue('editExpiryDate', hasExp ? batch.expiry_date : '');
            
           // Handle measurement type
const mt = batch.measurement_type || 'pieces';
setChecked('editMPcs', mt === 'pieces');
setChecked('editMKg', mt === 'kg');
// Current stock
setValue('editPieces', batch.quantity, 0);
setValue('editKg', parseFloat(batch.kg || 0).toFixed(2), '0.00');
// Batch-whole (FIXED SNAPSHOT) — must come from initial_* columns,
// NOT from quantity/kg. Falls back to current only for legacy rows
// where initial_* is NULL (pre-feature data).
const _initQty =
    (batch.initial_quantity !== null && batch.initial_quantity !== undefined && batch.initial_quantity !== '')
        ? batch.initial_quantity
        : (batch.quantity ?? 0);
const _initKg =
    (batch.initial_kg !== null && batch.initial_kg !== undefined && batch.initial_kg !== '')
        ? parseFloat(batch.initial_kg).toFixed(2)
        : parseFloat(batch.kg || 0).toFixed(2);

setValue('editInitialPieces', _initQty, 0);
            // Handle image preview
            const prevEl = document.getElementById('editImgPreview');
            if (prevEl) {
                if (batch.image_path) {
                    prevEl.src = '/Store/' + batch.image_path;
                    prevEl.style.display = 'block';
                } else {
                    prevEl.src = '';
                    prevEl.style.display = 'none';
                }
            }
            // Toggle fields
            toggleEditMeasure();
            toggleEditExpiry();
            // Reset step
            if (typeof stepState !== 'undefined') {
                stepState.edit = 1;
                if (typeof renderStep === 'function') {
                    renderStep('edit');
                }
            }
        })
        .catch(e => {
            console.error('Edit error:', e);
            
            // Remove loading overlay
            const overlay = document.getElementById('editLoadingOverlay');
            if (overlay) overlay.remove();
            
            closeModal('editModal');
            
            Swal.fire({
                icon: 'error',
                title: 'Error Loading Batch',
                text: e.message || 'Failed to load batch details.',
                background: '#1e2330',
                color: '#e8eaf0'
            });
        });
}
document.getElementById('restockProductForm').addEventListener('submit', function(e) {
    // Check if we're on the last step
    if (stepState.restock !== 3) {
        e.preventDefault();
        // Navigate to step 3
        if (stepState.restock === 1) {
            nextStep('restock', 3);
        } else if (stepState.restock === 2) {
            nextStep('restock', 3);
        }
        return false;
    }
    
    // Validate step 3 fields
    const purchaseDate = document.querySelector('input[name="restock_purchase_date"]');
    if (purchaseDate && !purchaseDate.value) {
        purchaseDate.value = new Date().toISOString().split('T')[0];
    }
    
    // Allow form submission
    return true;
});
/* ── Drag functionality for all modals ── */
function makeDraggable(modalBoxId, handleId) {
    const modalBox = document.getElementById(modalBoxId);
    const handle = document.getElementById(handleId) || modalBox;
    
    if (!modalBox || !handle) return;
    
    let isDragging = false;
    let startX, startY, initialX, initialY;
    
    handle.style.cursor = 'grab';
    
    handle.addEventListener('mousedown', function(e) {
        // Don't start dragging if clicking on a button, input, select, or textarea
        if (e.target.closest('button') || 
            e.target.closest('input') || 
            e.target.closest('select') || 
            e.target.closest('textarea') ||
            e.target.closest('a')) {
            return;
        }
        
        isDragging = true;
        const rect = modalBox.getBoundingClientRect();
        startX = e.clientX;
        startY = e.clientY;
        initialX = rect.left;
        initialY = rect.top;
        
        // Set position to fixed if not already
        if (!modalBox.style.position || modalBox.style.position === 'relative') {
            modalBox.style.position = 'fixed';
            modalBox.style.left = initialX + 'px';
            modalBox.style.top = initialY + 'px';
            modalBox.style.margin = '0';
        }
        
        handle.style.cursor = 'grabbing';
        e.preventDefault();
    });
    
    document.addEventListener('mousemove', function(e) {
        if (!isDragging) return;
        
        const deltaX = e.clientX - startX;
        const deltaY = e.clientY - startY;
        
        // Optional: Keep modal within viewport bounds
        const maxX = window.innerWidth - modalBox.offsetWidth;
        const maxY = window.innerHeight - modalBox.offsetHeight;
        
        let newX = initialX + deltaX;
        let newY = initialY + deltaY;
        
        // Constrain to viewport
        newX = Math.max(0, Math.min(newX, maxX));
        newY = Math.max(0, Math.min(newY, maxY));
        
        modalBox.style.left = newX + 'px';
        modalBox.style.top = newY + 'px';
    });
    
    document.addEventListener('mouseup', function() {
        if (isDragging) {
            isDragging = false;
            handle.style.cursor = 'grab';
        }
    });
}

/* ── Edit submit ── */
function submitEditForm(form){
  event.preventDefault();
  if(!form.checkValidity()){form.reportValidity();return false;}
  const btn=document.getElementById('editSubmitBtn');
  btn.disabled=true;btn.textContent='⏳ Saving…';
  fetch('product.php',{method:'POST',body:new FormData(form),redirect:'follow'})
    .then(r=>{if(r.redirected)window.location.href=r.url;else window.location.reload();})
    .catch(e=>{Swal.fire({icon:'error',title:'Error',text:e.message,background:'#1e2330',color:'#e8eaf0'});btn.disabled=false;btn.textContent='💾 Save Changes';});
  return false;
}

/* ── Delete ── */
function confirmDelete(id){
  Swal.fire({title:'Delete Product?',text:'This cannot be undone.',icon:'warning',showCancelButton:true,
    confirmButtonColor:'#ff4444',cancelButtonColor:'#555',confirmButtonText:'Yes, delete!',
    background:'#1e2330',color:'#e8eaf0'
  }).then(r=>{if(r.isConfirmed)window.location.href='delete_product.php?id='+id;});
}

/* ── Table search ── */
function searchTable(){
  const q=document.getElementById('tableSearch').value.toUpperCase();
  document.querySelectorAll('#productTable tbody tr').forEach(row=>{
    row.style.display=Array.from(row.cells).some(c=>c.textContent.toUpperCase().includes(q))?'':'none';
  });
}
function clearSearch(){document.getElementById('tableSearch').value='';document.querySelectorAll('#productTable tbody tr').forEach(r=>r.style.display='');}

/* ── Inventory Alerts ── */
/* ── Inventory Alerts ── */
function showAlerts() {
    // Safety check - make sure variables exist
    const lowItems = typeof lowStockItems !== 'undefined' ? lowStockItems : [];
    const outItems = typeof outOfStockItems !== 'undefined' ? outOfStockItems : [];
    const expiringItemsList = typeof expiringItems !== 'undefined' ? expiringItems : [];
    const expiredItemsList = typeof expiredItems !== 'undefined' ? expiredItems : [];
    
    function fmtR(d) {
        if (d < 0) return `<span style="color:#c0392b;font-weight:700;">EXPIRED ${Math.abs(d)}d ago</span>`;
        if (d === 0) return `<span style="color:#ff0000;font-weight:700;">TODAY</span>`;
        if (d <= 7) return `<span style="color:#ff4500;font-weight:700;">${d}d</span>`;
        const m = Math.floor(d / 30), rd = d % 30;
        return `<span style="color:#f0ad4e;">${m}mo${rd > 0 ? ' ' + rd + 'd' : ''}</span>`;
    }
    
    const tblStyle = 'width:100%;border-collapse:collapse;font-size:11px;';
    const thStyle = 'padding:4px 8px;text-align:left;color:#9aa3bc;font-size:10px;border-bottom:1px solid #2a3145;';
    const tdStyle = 'padding:5px 8px;border-bottom:1px solid #1e2330;';
    let html = '<div style="text-align:left;max-height:58vh;overflow-y:auto;color:#e8eaf0;">';
    
    if (outItems.length) {
        html += `<div style="margin-bottom:12px;"><div style="color:#e91e63;font-weight:700;margin-bottom:6px;">⛔ OUT OF STOCK (${outItems.length})</div><table style="${tblStyle}"><tr><th style="${thStyle}">Code</th><th style="${thStyle}">Product</th><th style="${thStyle}">Type</th></tr>`;
        outItems.forEach(i => html += `<tr><td style="${tdStyle}">${i.code}</td><td style="${tdStyle}">${i.name}</td><td style="${tdStyle}"><span style="background:rgba(233,30,99,.15);color:#ff88cc;border-radius:10px;padding:1px 7px;font-size:10px;">${i.measurement_type}</span></td></tr>`);
        html += '</table></div>';
    }
    
    if (lowItems.length) {
        html += `<div style="margin-bottom:12px;"><div style="color:#f81d0e;font-weight:700;margin-bottom:6px;">⚠ LOW STOCK (${lowItems.length})</div><table style="${tblStyle}"><tr><th style="${thStyle}">Code</th><th style="${thStyle}">Product</th><th style="${thStyle}">Qty</th></tr>`;
        lowItems.forEach(i => {
            const q = i.measurement_type === 'kg' ? parseFloat(i.kg).toFixed(2) : parseInt(i.pieces);
            const u = i.measurement_type === 'kg' ? 'kg' : 'pcs';
            html += `<tr><td style="${tdStyle}">${i.code}</td><td style="${tdStyle}">${i.name}</td><td style="${tdStyle};color:#ff8888;font-weight:700;">${q} ${u}</td></tr>`;
        });
        html += '</table></div>';
    }
    
    if (expiringItemsList.length) {
        html += `<div style="margin-bottom:12px;"><div style="color:#ff9800;font-weight:700;margin-bottom:6px;">🕐 NEARING EXPIRY (${expiringItemsList.length})</div><table style="${tblStyle}"><tr><th style="${thStyle}">Code</th><th style="${thStyle}">Product</th><th style="${thStyle}">Expiry</th><th style="${thStyle}">Remaining</th></tr>`;
        expiringItemsList.forEach(i => html += `<tr><td style="${tdStyle}">${i.code}</td><td style="${tdStyle}">${i.name}</td><td style="${tdStyle};color:#ffcc66;">${i.expiry_date}</td><td style="${tdStyle}">${fmtR(parseInt(i.days_remaining))}</td></tr>`);
        html += '</table></div>';
    }
    
    if (expiredItemsList.length) {
        html += `<div style="margin-bottom:6px;"><div style="color:#c0392b;font-weight:700;margin-bottom:6px;">💀 EXPIRED (${expiredItemsList.length})</div><table style="${tblStyle}"><tr><th style="${thStyle}">Code</th><th style="${thStyle}">Product</th><th style="${thStyle}">Expired</th></tr>`;
        expiredItemsList.forEach(i => html += `<tr><td style="${tdStyle}">${i.code}</td><td style="${tdStyle}">${i.name}</td><td style="${tdStyle};color:#ff6666;">${i.expiry_date} (${i.days_expired}d ago)</td></tr>`);
        html += '</table></div>';
    }
    
    html += '</div>';
    
    Swal.fire({
        title: '🚨 Inventory Alerts',
        html: html,
        icon: 'warning',
        confirmButtonText: '✓ Acknowledged',
        confirmButtonColor: '#ff8800',
        width: '780px',
        background: '#1e2330',
        color: '#e8eaf0',
        showCloseButton: true,
        allowOutsideClick: false
    });
}
/* Auto-alerts + session SweetAlert */
document.addEventListener('DOMContentLoaded',function(){
  <?php if(count($lowStockItems)+count($outOfStockItems)+count($expiringItems)+count($expiredItems)>0): ?>
  setTimeout(showAlerts,700);
  <?php endif; ?>
  <?php if(isset($_SESSION['swal'])): ?>
  Swal.fire({icon:'<?= $_SESSION['swal']['type'] ?>',title:'<?= addslashes($_SESSION['swal']['title']) ?>',
    text:'<?= addslashes($_SESSION['swal']['text']) ?>',confirmButtonColor:'#ff8800',background:'#1e2330',color:'#e8eaf0'});
  <?php unset($_SESSION['swal']); endif; ?>
});
/* ── Restock Modal Functions ── */
function openRestockModal(productId) {
    // Reset steps - only if stepState.restock exists
    if (typeof stepState !== 'undefined' && stepState.restock !== undefined) {
        stepState.restock = 1;
        renderStep('restock');
    }
    // Clear previous values so a new restock starts blank
    ['restockPieces','restockKg','restockInitialPieces','restockInitialKg',
     'restock_purchase_price','restock_price','restock_seller',
     'restock_purchase_date','restock_expiry_date'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    // Re-arm auto-sync for the new batch
    ['restockInitialPieces','restockInitialKg'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.dataset.auto = '1';
    });
    // Fetch product details
    fetch(`get_product.php?id=${productId}`)
        .then(r => {
            if (!r.ok) throw new Error('Network response was not ok');
            return r.json();
        })
        .then(p => {
            if (p.error) throw new Error(p.error);
            // Check if elements exist before setting values
            const productIdEl     = document.getElementById('restockProductId');
            const productNameEl   = document.getElementById('restockProductName');
            const purchasePriceEl = document.getElementById('restock_purchase_price');
            const priceEl         = document.getElementById('restock_price');
            const modalEl         = document.getElementById('restockModal');
            // Only set values if elements exist
            if (productIdEl)     productIdEl.value     = p.id || '';
            if (productNameEl)   productNameEl.value   = p.name || '';
            if (purchasePriceEl) purchasePriceEl.value = p.purchase_price || '';
            if (priceEl)         priceEl.value         = p.price || '';
            // Show the modal
            if (modalEl) {
                openModal('restockModal');
                makeDraggable('restockModalBox', 'restockModalHdr');
            }
        })
        .catch(e => {
            console.error('Restock error:', e);
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: e.message || 'Failed to load product details',
                background: '#1e2330',
                color: '#e8eaf0'
            });
        });
}
function toggleRestockMeasure() {
    const checked = document.querySelector('input[name="restock_measurement"]:checked');
    if (!checked) return;
    
    const v = checked.value;
    const pcsWrap = document.getElementById('restockPcsWrap');
    const kgWrap = document.getElementById('restockKgWrap');
    
    if (pcsWrap) pcsWrap.style.display = v === 'pieces' ? '' : 'none';
    if (kgWrap) kgWrap.style.display = v === 'kg' ? '' : 'none';
}

function toggleRestockExpiry() {
    const checked = document.querySelector('input[name="restock_expiry_status"]:checked');
    if (!checked) return;
    
    const v = checked.value;
    const expiryField = document.getElementById('restockExpiryField');
    
    if (expiryField) expiryField.style.display = v === 'na' ? 'none' : '';
}
/* ── View Product Modal ── */
function openViewModal(id, filterStatus) {
    filterStatus = filterStatus || null;
    const modal = document.getElementById('viewModal');
    const body  = document.getElementById('viewModalBody');
    if (!modal || !body) { alert('View modal not found'); return; }
    
    body.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text3);">⏳ Loading…</div>';
    openModal('viewModal');
    makeDraggable('viewModalBox', 'viewModalHdr');

    fetch(`get_product.php?id=${id}`)
    .then(r => r.json())
    .then(p => {
        if (p.error) throw new Error(p.error);

        // ── FILTER batches to the status the user came from ──
        let batches = p.batches || [];
        if (filterStatus) {
            batches = batches.filter(b => b.status === filterStatus);
        }
        const statusLabel = {
            active:  '✅ Active Batches',
            soldout: '⛔ Soldout Batches',
            expired: '🗑️ Expired Batches'
        }[filterStatus] || '📦 Batch History';
        // ── CALCULATE STOCK METRICS ──
        // 1. Active Stock (from product master / active batches)
        const activeStockVal = p.measurement_type === 'kg' 
            ? parseFloat(p.total_kg || p.kg || 0) 
            : parseInt(p.total_quantity || p.pieces || 0);
        const activeStockDisplay = p.measurement_type === 'kg' ? activeStockVal.toFixed(2) + ' kg' : activeStockVal + ' pcs';
        // 2. Viewed Stock & Viewed Batch Whole Qty (sum of the filtered batches array)
        const isKgUnit = p.measurement_type === 'kg';
        const viewUnit = isKgUnit ? 'kg' : 'pcs';
        let viewedStockVal = 0;   // remaining stock across viewed batches
        let viewedWholeVal = 0;   // batch-whole qty across viewed batches
        batches.forEach(b => {
            viewedStockVal += isKgUnit ? parseFloat(b.kg || 0)         : parseInt(b.quantity || 0, 10);
            viewedWholeVal += isKgUnit ? parseFloat(b.initial_kg || 0) : parseInt(b.initial_quantity || 0, 10);
        });
        const viewedStockDisplay = isKgUnit ? viewedStockVal.toFixed(2) + ' kg' : viewedStockVal + ' pcs';
        // 3. Dynamic labels based on what tab the user clicked from
        let viewedLabel = 'Total Stock (Viewed)';
        let viewedSubtext = '';
        if (filterStatus === 'soldout') {
            viewedLabel = '⛔ Stock in Soldout Batches';
            viewedSubtext = '<div style="font-size:9px;color:#ff8888;margin-top:2px;">Not available for sale</div>';
        } else if (filterStatus === 'expired') {
            viewedLabel = '🗑️ Stock in Expired Batches';
            viewedSubtext = '<div style="font-size:9px;color:#ff8888;margin-top:2px;">Cannot be sold</div>';
        } else if (filterStatus === 'active') {
            viewedLabel = '✅ Stock in Active Batches';
            viewedSubtext = '<div style="font-size:9px;color:#4dff88;margin-top:2px;">Available for sale</div>';
        }

        // ── BUILD BATCH HISTORY TABLE ──
        let batchesHtml = '';
        if (batches.length > 0) {
            batchesHtml = `
            <div style="margin-top:15px;background:var(--bg3);border-radius:8px;padding:15px;">
                <div style="font-size:11px;font-weight:700;color:var(--orange-lt);margin-bottom:10px;">
                    ${statusLabel} (${batches.length})
                </div>
                <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:10px;">
                <thead>
                <tr style="background:var(--card2);">
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Batch ID</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Seller</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Capital</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Capital Type</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Price</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Remaining Stock</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Batch Whole Qty</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Purchased</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Expiry</th>
                    <th style="padding:6px;text-align:left;color:var(--text3);border-bottom:1px solid var(--border);">Status</th>
                </tr>
                </thead>
                <tbody>
                ${batches.map(batch => {
                    const unit      = batch.measurement_type === 'kg' ? 'kg' : 'pcs';
                    const remaining = batch.measurement_type === 'kg' ? parseFloat(batch.kg || 0) : parseInt(batch.quantity || 0, 10);
                    const whole     = batch.measurement_type === 'kg' ? parseFloat(batch.initial_kg || 0) : parseInt(batch.initial_quantity || 0, 10);
                    
                    let statusBadge = '';
                    if (batch.status === 'soldout') statusBadge = '<span style="background:rgba(255,68,68,.15);color:#ff8888;padding:2px 6px;border-radius:10px;font-size:9px;font-weight:700;">⛔ SOLD OUT</span>';
                    else if (batch.status === 'expired') statusBadge = '<span style="background:rgba(192,57,43,.15);color:#ff6666;padding:2px 6px;border-radius:10px;font-size:9px;font-weight:700;">🗑️ EXPIRED</span>';
                    else statusBadge = '<span style="background:rgba(0,200,83,.15);color:#66dd88;padding:2px 6px;border-radius:10px;font-size:9px;font-weight:700;">✅ Active</span>';

                    const remainingBadge = remaining === 0 
                        ? `<span class="qty-badge qty-oos">0 ${unit}</span>` 
                        : `<span class="qty-badge qty-ok">${remaining} ${unit}</span>`;

                    return `
                    <tr style="border-bottom:1px solid var(--border);">
                        <td style="padding:5px;color:var(--text2);"><span class="td-code">#${batch.id}</span></td>
                        <td style="padding:5px;color:var(--text2);">${batch.seller_store || '—'}</td>
                        <td style="padding:5px;color:var(--text2);">₱${parseFloat(batch.purchase_price || 0).toFixed(2)}</td>
                        <td style="padding:5px;color:var(--text2);">${batch.capital_type === 'unit' ? '🧮 Unit' : '📦 Batch'}</td>
                        <td style="padding:5px;color:var(--text2);">₱${parseFloat(batch.price || 0).toFixed(2)}</td>
                        <td style="padding:5px;">${remainingBadge}</td>
                        <td style="padding:5px;">
                            <span style="font-weight:700;color:var(--text);">${whole} ${unit}</span>
                            <div style="font-size:9px;color:var(--text3);">batch whole</div>
                        </td>
                        <td style="padding:5px;color:var(--text2);">${batch.purchase_date || '—'}</td>
                        <td style="padding:5px;color:var(--text2);">${batch.expiry_date || 'N/A'}</td>
                        <td style="padding:5px;">${statusBadge}</td>
                    </tr>
                    `;
                }).join('')}
                </tbody>
                </table>
                </div>
            </div>
            `;
        } else {
            batchesHtml = `
            <div style="margin-top:15px;background:var(--bg3);border-radius:8px;padding:15px;text-align:center;color:var(--text3);">
                No ${filterStatus || ''} batches found for this product.
            </div>
            `;
        }

        // ── BUILD PRODUCT DETAILS HTML ──
        let html = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;padding:10px;">
            <div style="grid-column:span 2;text-align:center;padding:10px;background:var(--bg3);border-radius:8px;">
                ${p.image_path ? `<img src="/Store/${p.image_path}" style="max-width:150px;max-height:150px;object-fit:contain;border-radius:8px;" onerror="this.style.display='none';this.nextElementSibling.style.display='block';"><div style="font-size:48px;display:none;">📦</div>` : '<div style="font-size:48px;">📦</div>'}
                <h3 style="margin:10px 0 5px;color:var(--text);">${p.name || 'N/A'}</h3>
                <span class="td-code" style="font-size:12px;">${p.code || 'N/A'}</span>
            </div>
            <div style="background:var(--bg3);padding:12px;border-radius:8px;">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Category</div>
                <div style="font-weight:600;color:var(--text);">${p.category || '—'}</div>
            </div>
            <div style="background:var(--bg3);padding:12px;border-radius:8px;">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Brand</div>
                <div style="font-weight:600;color:var(--text);">${p.brand || '—'}</div>
            </div>
            
            <!-- TOTAL ACTIVE STOCK -->
            <div style="background:var(--bg3);padding:12px;border-radius:8px;border:1px solid rgba(0,200,83,0.2);">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Total Active Stock</div>
                <div style="font-weight:600;color:#4dff88;font-size:14px;">${activeStockDisplay}</div>
                <div style="font-size:9px;color:var(--text3);margin-top:2px;">Currently available for sale</div>
            </div>

            <!-- BATCH WHOLE QTY (matches soldout table logic) -->
<div style="background:var(--bg3);padding:12px;border-radius:8px;border:1px solid rgba(255,136,0,0.2);">
    <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Batch Whole Qty</div>
    <div style="font-weight:700;color:var(--text);font-size:14px;">
        ${isKgUnit ? viewedWholeVal.toFixed(2) : viewedWholeVal} ${viewUnit} sold
    </div>
    ${viewedWholeVal > 0
        ? `<div style="font-size:9px;color:#ff8888;font-weight:600;margin-top:2px;">-${isKgUnit ? viewedWholeVal.toFixed(2) : viewedWholeVal} deducted</div>`
        : ''}
</div>
            
            <!-- VIEWED STOCK (Dynamic based on tab) -->
            <div style="background:var(--bg3);padding:12px;border-radius:8px;border:1px solid rgba(136,187,255,0.2);">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">${viewedLabel}</div>
                <div style="font-weight:600;color:#88bbff;font-size:14px;">${viewedStockDisplay}</div>
                ${viewedSubtext}
            </div>

            <div style="background:var(--bg3);padding:12px;border-radius:8px;">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Measurement Type</div>
                <div style="font-weight:600;color:var(--text);">${p.measurement_type === 'kg' ? '⚖ Kilograms' : '🧮 Pieces'}</div>
            </div>
            <div style="background:var(--bg3);padding:12px;border-radius:8px;">
                <div style="font-size:10px;color:var(--text3);text-transform:uppercase;">Capital Type</div>
                <div style="font-weight:600;color:var(--text);">${p.capital_type === 'unit' ? '🧮 Per Piece' : '📦 Whole Batch'}</div>
            </div>
        </div>
        ${batchesHtml}
        `;
        body.innerHTML = html;
    })
    .catch(e => {
        body.innerHTML = `
        <div style="text-align:center;padding:40px;color:#ff4444;">
            <div style="font-size:48px;">❌</div>
            <p>Error loading product details</p>
            <p style="font-size:12px;color:var(--text3);">${e.message}</p>
        </div>
        `;
    });
}
/* ── Delete ── */
function confirmDelete(id) {
    Swal.fire({
        title: 'Delete Product?',
        text: 'This cannot be undone. All batches and history will be removed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ff4444',
        cancelButtonColor: '#555',
        confirmButtonText: 'Yes, delete!',
        cancelButtonText: 'Cancel',
        background: '#1e2330',
        color: '#e8eaf0'
    }).then(result => {
        if (result.isConfirmed) {
            window.location.href = `delete_product.php?id=${id}`;
        }
    });
}
/* Connectivity */
function checkConn(){
  fetch('/Store/record/ping.php', {cache:'no-store'})
    .catch(() => {
      // Try alternate paths
      return fetch('../record/ping.php', {cache:'no-store'})
        .catch(() => {
          // If ping.php doesn't exist, just set offline
          return Promise.reject('ping.php not found');
        });
    })
    .then(r => {
      const el = document.getElementById('connStatus');
      if (!el) return;
      el.className = r.ok ? 's-conn online' : 's-conn offline';
      const span = el.querySelector('span');
      if (span) span.textContent = r.ok ? 'ONLINE' : 'OFFLINE';
    })
    .catch(() => {
      const el = document.getElementById('connStatus');
      if (!el) return;
      el.className = 's-conn offline';
      const span = el.querySelector('span');
      if (span) span.textContent = 'OFFLINE';
    });
}
/* ── Expired Products Functions ── */
function toggleAllExpired() {
    const selectAll = document.getElementById('selectAllExpired');
    const checkboxes = document.querySelectorAll('.expired-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAll.checked);
    updateDeleteButton();
}

function updateDeleteButton() {
    const checked = document.querySelectorAll('.expired-checkbox:checked');
    const btn = document.getElementById('deleteSelectedBtn');
    if (btn) {
        btn.style.display = checked.length > 0 ? 'inline-flex' : 'none';
        btn.textContent = `🗑️ Delete Selected (${checked.length})`;
    }
}

function deleteSingleExpired(id) {
    if (!id) {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Invalid ID provided',
            background: '#1e2330',
            color: '#e8eaf0'
        });
        return;
    }
    Swal.fire({
        title: 'Delete Expired Record?',
        text: 'This will permanently remove this expired product record.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ff4444',
        cancelButtonColor: '#555',
        confirmButtonText: 'Yes, delete!',
        cancelButtonText: 'Cancel',
        background: '#1e2330',
        color: '#e8eaf0'
    }).then(result => {
        if (result.isConfirmed) {
            // Simple redirect - this is the most reliable way
            window.location.href = `delete_expired.php?id=${id}`;
        }
    });
}

function deleteSelectedExpired() {
    const checkboxes = document.querySelectorAll('.expired-checkbox:checked');
    const ids = [];
    checkboxes.forEach(cb => ids.push(cb.dataset.id));
    
    if (ids.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'No Selection',
            text: 'Please select at least one expired product to delete.',
            background: '#1e2330',
            color: '#e8eaf0'
        });
        return;
    }
    
    Swal.fire({
        title: `Delete ${ids.length} Expired Record${ids.length > 1 ? 's' : ''}?`,
        text: `This will permanently remove ${ids.length} expired product record${ids.length > 1 ? 's' : ''}. This action cannot be undone.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ff4444',
        cancelButtonColor: '#555',
        confirmButtonText: `Yes, delete ${ids.length} record${ids.length > 1 ? 's' : ''}!`,
        cancelButtonText: 'Cancel',
        background: '#1e2330',
        color: '#e8eaf0'
    }).then(result => {
        if (result.isConfirmed) {
            // Use FormData for the request
            const formData = new FormData();
            formData.append('delete_expired', '1');
            formData.append('ids', JSON.stringify(ids));
            
            fetch('delete_expired.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: `Successfully deleted ${data.deleted} expired record${data.deleted > 1 ? 's' : ''}.`,
                        background: '#1e2330',
                        color: '#e8eaf0'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message || 'Failed to delete records',
                        background: '#1e2330',
                        color: '#e8eaf0'
                    });
                }
            })
            .catch(error => {
                console.error('Delete error:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Failed to delete records. Please try again.',
                    background: '#1e2330',
                    color: '#e8eaf0'
                });
            });
        }
    });
}
setInterval(checkConn,15000); checkConn();
// Initialize draggable modals on page load
document.addEventListener('DOMContentLoaded', function() {
    makeDraggable('addModalBox', 'addModalHdr');
    makeDraggable('editModalBox', 'editModalHdr');
    makeDraggable('restockModalBox', 'restockModalHdr');
    makeDraggable('viewModalBox', 'viewModalHdr');
});
</script>
<script>
/* ══════════════════════════════════════════════════════════════════
   DUPLICATE PRODUCT NAME DETECTION
   - Fires as the user types the product name in the Add modal
   - Matches case-insensitively, trimmed
   - On match: disables Step 2 + Step 3 + hides "Add Product"
     and shows a red banner with a "Restock instead" button
   ══════════════════════════════════════════════════════════════════ */
const DUP_UI_ID = 'dupNameWarning';

function normalizeName(s) {
  return (s || '').trim().toLowerCase();
}

function findDuplicate(name) {
  const key = normalizeName(name);
  if (!key) return null;
  return existingProducts.find(p => normalizeName(p.name) === key) || null;
}

function getDupWarningElement() {
  let el = document.getElementById(DUP_UI_ID);
  if (el) return el;

  // Insert the banner at the top of the Add modal body
  el = document.createElement('div');
  el.id = DUP_UI_ID;
  el.style.cssText = `
    display:none;
    margin: 0 0 14px;
    padding: 12px 14px;
    background: rgba(255,68,68,0.12);
    border: 1.5px solid #ff4444;
    border-radius: 8px;
    color: #ffaaaa;
    font-size: 12px;
    line-height: 1.5;
  `;
  const body = document.querySelector('#addModal .modal-body');
  if (body) body.insertBefore(el, body.firstChild);
  return el;
}

function applyDuplicateLock(duplicate) {
  const warning    = getDupWarningElement();
  const nextBtn    = document.getElementById('addNextBtn');
  const submitBtn  = document.getElementById('addSubmitBtn');
  const tab2       = document.getElementById('addTab2');
  const tab3       = document.getElementById('addTab3');

  // Disable every input/select/textarea inside Step 2 and Step 3
  const lockedPanels = [
    document.getElementById('addStep2'),
    document.getElementById('addStep3'),
  ];
  lockedPanels.forEach(panel => {
    if (!panel) return;
    panel.querySelectorAll('input, select, textarea, button').forEach(el => {
      // Don't disable the Restock button we add below
      if (el.id === 'dupRestockBtn') return;
      el.disabled = true;
    });
  });

  // Visually gray the step tabs for Step 2/3
  [tab2, tab3].forEach(t => { if (t) { t.style.opacity = '0.35'; t.style.pointerEvents = 'none'; } });

  // Hide the Add button, hide the Next button (nothing left to advance to)
  if (submitBtn) submitBtn.style.display = 'none';
  if (nextBtn)   nextBtn.style.display   = 'none';

  // Show the warning with a Restock button
  if (warning) {
    warning.style.display = 'block';
    warning.innerHTML = `
      <div style="font-weight:800;margin-bottom:4px;">⚠️ Product Already Exists</div>
      <div style="color:#ffcccc;margin-bottom:10px;">
        A product named <strong>"${escapeHtml(duplicate.name)}"</strong>
        (${escapeHtml(duplicate.code)}) is already in your product list.
        Duplicate names are not allowed.
        <br><br>
        If you received new stock, use <strong>Restock</strong> instead — it creates a new batch under the same product.
      </div>
      <button type="button" id="dupRestockBtn"
              style="padding:7px 14px;background:linear-gradient(180deg,#ff9900,#cc6600);
                     color:white;border:none;border-radius:6px;font-size:12px;
                     font-weight:700;cursor:pointer;">
        📦 Restock "${escapeHtml(duplicate.name)}" instead
      </button>
    `;
    document.getElementById('dupRestockBtn').addEventListener('click', () => {
      closeModal('addModal');
      openRestockModal(duplicate.id);
    });
  }
}

function clearDuplicateLock() {
  const warning = document.getElementById(DUP_UI_ID);
  if (warning) {
    warning.style.display = 'none';
    warning.innerHTML = '';
  }

  const nextBtn   = document.getElementById('addNextBtn');
  const submitBtn = document.getElementById('addSubmitBtn');
  const tab2      = document.getElementById('addTab2');
  const tab3      = document.getElementById('addTab3');

  const lockedPanels = [
    document.getElementById('addStep2'),
    document.getElementById('addStep3'),
  ];
  lockedPanels.forEach(panel => {
    if (!panel) return;
    panel.querySelectorAll('input, select, textarea, button').forEach(el => {
      el.disabled = false;
    });
  });

  [tab2, tab3].forEach(t => { if (t) { t.style.opacity = ''; t.style.pointerEvents = ''; } });

  // Restore the correct buttons based on the current step
  if (typeof renderStep === 'function' && typeof stepState !== 'undefined') {
    renderStep('add');
  } else {
    if (submitBtn) submitBtn.style.display = 'none';
    if (nextBtn)   nextBtn.style.display   = '';
  }
}

function checkDuplicateOnInput() {
  const nameInput = document.getElementById('addName');
  if (!nameInput) return;

  const dup = findDuplicate(nameInput.value);
  if (dup) {
    // Don't allow the user to proceed
    if (stepState.add > 1) {
      stepState.add = 1;
      renderStep('add');
    }
    applyDuplicateLock(dup);
  } else {
    clearDuplicateLock();
  }
}

function updateAddCapitalHint() {
    const isUnit = document.getElementById('addCapUnit').checked;
    document.getElementById('addCapitalHint').textContent = isUnit
        ? 'Enter the cost per single piece — total will be calculated from quantity.'
        : 'Enter the TOTAL cost you paid for this whole batch.';
    document.getElementById('addPurchasePriceLabel').textContent =
        isUnit ? 'Capital Per Piece (₱) *' : 'Total Batch Capital (₱) *';
}

function updateRestockCapitalHint() {
    const isUnit = document.getElementById('restockCapUnit').checked;
    document.getElementById('restockCapitalHint').textContent = isUnit
        ? 'Enter the cost per single piece for this new batch.'
        : 'Enter the TOTAL cost of this new batch.';
    document.getElementById('restockPurchasePriceLabel').textContent =
        isUnit ? 'Capital Per Piece (₱) *' : 'Total Batch Capital (₱) *';
}

function updateEditCapitalHint() {
    const isUnit = document.getElementById('editCapUnit').checked;
    document.getElementById('editCapitalHint').textContent = isUnit
        ? 'Capital is per single piece.'
        : 'Capital is the total for the whole batch.';
    document.getElementById('editPurchasePriceLabel').textContent =
        isUnit ? 'Capital Per Piece (₱) *' : 'Total Batch Capital (₱) *';
}
// Simple HTML escaper (avoid breaking the banner HTML)
function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}
let currentDeleteProductId = null;
let deleteProductOnly = false; // <-- ADD THIS FLAG

function openDeleteBatchModal(productId) {
    currentDeleteProductId = productId;
    deleteProductOnly = false; // <-- RESET THIS EVERY TIME

    const modalBody = document.getElementById('deleteBatchModalBody');
    const deleteBtn = document.getElementById('confirmDeleteBatchesBtn');
    
    modalBody.innerHTML = '<div style="text-align:center;padding:20px;"><div class="spinner">Loading batches...</div></div>';
    deleteBtn.disabled = true;
    deleteBtn.textContent = '🗑️ Delete Selected';
    
    openModal('deleteBatchModal');
    makeDraggable('deleteBatchModalBox', 'deleteBatchModalHdr');
    
    fetch(`get_product.php?id=${productId}`)
        .then(r => r.json())
        .then(p => {
            if (p.error) throw new Error(p.error);
            
            let batchesHtml = `
                <div style="padding:10px;">
                    <div style="margin-bottom:10px;padding:10px;background:var(--bg3);border-radius:8px;">
                        <span style="font-weight:700;color:var(--text);">${p.name}</span>
                        <span class="td-code" style="margin-left:8px;">${p.code}</span>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
            `;
            
            if (p.batches && p.batches.length > 0) {
                p.batches.forEach(batch => {
                    const statusColor = batch.status === 'active' ? '#4dff88' : (batch.status === 'soldout' ? '#ff8888' : '#ffcc66');
                    const qty = batch.measurement_type === 'kg' ? parseFloat(batch.kg).toFixed(2) + ' kg' : parseInt(batch.quantity) + ' pcs';
                    batchesHtml += `
                        <label style="background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:12px;display:flex;align-items:center;gap:12px;cursor:pointer;transition:all .15s;"
                               onmouseover="this.style.borderColor='var(--red)'"
                               onmouseout="this.style.borderColor='var(--border)'">
                            <input type="checkbox" class="batch-delete-checkbox" value="${batch.id}" onchange="updateDeleteBatchButton()" style="width:18px;height:18px;cursor:pointer;accent-color:var(--red);">
                            <div style="flex:1;">
                                <div style="font-weight:700;color:var(--text);">Batch #${batch.id}</div>
                                <div style="font-size:10px;color:var(--text3);margin-top:3px;">
                                    Seller: ${batch.seller_store || '—'} | Qty: ${qty} | Expiry: ${batch.expiry_date || 'N/A'}
                                </div>
                            </div>
                            <span style="font-size:9px;padding:2px 8px;border-radius:10px;background:${statusColor}20;color:${statusColor};font-weight:700;">${batch.status.toUpperCase()}</span>
                        </label>
                    `;
                });
            } else {
                // NO BATCHES FOUND: Enable product deletion
                deleteProductOnly = true;
                deleteBtn.disabled = false;
                deleteBtn.textContent = '🗑️ Delete Product Entry';
                batchesHtml += `
                    <div style="text-align:center;padding:24px;color:var(--text3);">
                        <div style="font-size:40px;margin-bottom:8px;">📭</div>
                        <div style="font-weight:700;color:var(--text);margin-bottom:4px;">No batches left</div>
                        <div style="font-size:11px;">This product entry has no stock records.<br>You can delete the product itself.</div>
                    </div>
                `;
            }
            
            batchesHtml += `</div></div>`;
            modalBody.innerHTML = batchesHtml;
        })
        .catch(e => {
            modalBody.innerHTML = `
                <div style="text-align:center;padding:40px;color:#ff4444;">
                    <p>Error loading batches</p>
                    <p style="font-size:12px;color:var(--text3);">${e.message}</p>
                </div>
            `;
        });
}

function updateDeleteBatchButton() {
    const checked = document.querySelectorAll('.batch-delete-checkbox:checked');
    const btn = document.getElementById('confirmDeleteBatchesBtn');
    if (btn) {
        btn.disabled = checked.length === 0;
        btn.textContent = `🗑️ Delete Selected (${checked.length})`;
    }
}

function confirmDeleteSelectedBatches() {
    // 1. CHECK IF WE ARE DELETING THE WHOLE PRODUCT INSTEAD
    if (deleteProductOnly) {
        return confirmDeleteWholeProduct();
    }

    // 2. NORMAL BATCH DELETION FLOW
    const checkboxes = document.querySelectorAll('.batch-delete-checkbox:checked');
    const batchIds = Array.from(checkboxes).map(cb => cb.value);
    
    if (batchIds.length === 0) return;
    
    Swal.fire({
        title: `Delete ${batchIds.length} Batch(es)?`,
        text: 'This action cannot be undone. The selected batches and their audit history will be permanently removed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ff4444',
        cancelButtonColor: '#555',
        confirmButtonText: `Yes, delete ${batchIds.length} batch(es)!`,
        cancelButtonText: 'Cancel',
        background: '#1e2330',
        color: '#e8eaf0'
    }).then(result => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('delete_batches', '1');
            formData.append('batch_ids', JSON.stringify(batchIds));
            formData.append('product_id', currentDeleteProductId);
            
            Swal.fire({
                title: 'Deleting...',
                text: 'Please wait',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); },
                background: '#1e2330',
                color: '#e8eaf0'
            });
            
            fetch('delete_batches.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: `Successfully deleted ${data.deleted} batch(es).`,
                        background: '#1e2330',
                        color: '#e8eaf0'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message || 'Failed to delete batches.',
                        background: '#1e2330',
                        color: '#e8eaf0'
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Failed to delete batches. Please try again.',
                    background: '#1e2330',
                    color: '#e8eaf0'
                });
            });
        }
    });
}

// 3. ADD THIS NEW FUNCTION TO HANDLE PRODUCT DELETION
function confirmDeleteWholeProduct() {
    const id = currentDeleteProductId;
    if (!id) return;
    
    Swal.fire({
        title: 'Delete Product Entry?',
        text: 'This product has no batches left. The entire product record will be permanently removed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ff4444',
        cancelButtonColor: '#555',
        confirmButtonText: 'Yes, delete product!',
        background: '#1e2330',
        color: '#e8eaf0'
    }).then(r => {
        if (r.isConfirmed) {
            // This redirects to your existing delete_product.php which safely handles the full deletion
            window.location.href = 'delete_product.php?id=' + encodeURIComponent(id);
        }
    });
}
/* ── Auto-sync batch-whole from current (add + restock only) ── */
function wireInitialAutoSync(currentId, initialId) {
    const cur = document.getElementById(currentId);
    const ini = document.getElementById(initialId);
    if (!cur || !ini) return;
    // Mark as auto-filled so we don't clobber user input
    ini.dataset.auto = '1';
    cur.addEventListener('input', () => {
        if (ini.dataset.auto === '1') ini.value = cur.value;
    });
    ini.addEventListener('input', () => {
        ini.dataset.auto = '0';   // user typed → stop auto-syncing
    });
    // Re-arm auto-sync when the modal re-opens with empty fields
    document.addEventListener('click', (e) => {
        if (e.target.closest('[onclick*="openAddModal"]') ||
            e.target.closest('[onclick*="openRestockModal"]')) {
            ini.dataset.auto = '1';
        }
    });
}
document.addEventListener('DOMContentLoaded', function () {
    // Add modal
    wireInitialAutoSync('addPieces', 'addInitialPieces');
    wireInitialAutoSync('addKg',     'addInitialKg');
    // Restock modal
    wireInitialAutoSync('restockPieces', 'restockInitialPieces');
    wireInitialAutoSync('restockKg',     'restockInitialKg');
});
// Wire the input when the modal opens
document.addEventListener('DOMContentLoaded', function () {
  const nameInput = document.getElementById('addName');
  if (nameInput) {
    nameInput.addEventListener('input', checkDuplicateOnInput);
    nameInput.addEventListener('blur',  checkDuplicateOnInput);
  }
});
</script>
<?php require_once __DIR__ . '/../include/admin_footer.php'; ?>
</body>
</html>