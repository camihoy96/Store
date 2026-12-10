
<?php
// cloud/receive.php — runs on your web host

// ─── Prevent warnings from corrupting JSON responses ────────────────────────
ob_start();
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    ob_end_clean();
    exit;
}

require __DIR__ . '/../dbconn.php';

// ─── API KEY ────────────────────────────────────────────────────────────────
// Generate a NEW random key and use the same key in your local upload.php.
$SHARED_API_KEY = 'ce6d7ea92a3106b91db7cb46cc5946d80eac3cb3fc9fb869e20715117446b7ec';

$incoming = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');

if (!hash_equals($SHARED_API_KEY, $incoming)) {
    http_response_code(401);
    ob_end_clean();

    echo json_encode([
        'ok' => false,
        'message' => 'Invalid API key'
    ]);
    exit;
}

// ─── Read request body once ─────────────────────────────────────────────────
$raw = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!is_array($body)) {
    $body = [];
}

// ─── PING ───────────────────────────────────────────────────────────────────
if (isset($_GET['ping']) || !empty($body['ping'])) {
    ob_end_clean();

    echo json_encode([
        'ok' => true,
        'message' => 'pong',
        'time' => date('c')
    ]);
    exit;
}

if (empty($body)) {
    http_response_code(400);
    ob_end_clean();

    echo json_encode([
        'ok' => false,
        'message' => 'Invalid JSON'
    ]);
    exit;
}

// ─── Defensive helper ───────────────────────────────────────────────────────
function v($row, $key) {
    if (!is_array($row) || !array_key_exists($key, $row)) {
        return null;
    }

    $val = $row[$key];

    return ($val === '' || $val === null) ? null : $val;
}

// ─── Error collector ────────────────────────────────────────────────────────
$rowErrors = [];

function recordRowError(&$rowErrors, $table, $id, $message) {
    $rowErrors[] = [
        'table' => $table,
        'id' => $id,
        'message' => $message
    ];

    error_log(
        "Cloud sync failed [$table] ID [$id]: $message"
    );
}

// ─── Prepare failure response ───────────────────────────────────────────────
function prepareFailed($table, $error) {
    http_response_code(500);

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    echo json_encode([
        'ok' => false,
        'message' => "Prepare $table failed",
        'error' => $error
    ]);

    exit;
}

// ─── Counts ─────────────────────────────────────────────────────────────────
$counts = [
    'transactions' => 0,
    'products' => 0,
    'users' => 0,
    'product_batches' => 0,
    'expired_products' => 0,
    'restock_requests' => 0,
    'inventory_audit' => 0,
    'edit_deletion_log' => 0
];

// ═══════════════════════════════════════════════════════════════════════════
// TRANSACTIONS
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['transactions'])) {

    $sql = "INSERT INTO transactions
        (id, cashier_name, date, time, total, paid, change_due,
         items, original_items, status, voided_by, edited_by,
         voided_at, edited_at, void_reason, edit_remarks,
         payment_method, reference_no,
         split_cash_amount, split_wallet_amount, split_wallet_provider)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            cashier_name          = VALUES(cashier_name),
            date                  = VALUES(date),
            time                  = VALUES(time),
            total                 = VALUES(total),
            paid                  = VALUES(paid),
            change_due            = VALUES(change_due),
            items                 = VALUES(items),
            original_items        = VALUES(original_items),
            status                = VALUES(status),
            voided_by             = VALUES(voided_by),
            edited_by             = VALUES(edited_by),
            voided_at             = VALUES(voided_at),
            edited_at             = VALUES(edited_at),
            void_reason           = VALUES(void_reason),
            edit_remarks          = VALUES(edit_remarks),
            payment_method        = VALUES(payment_method),
            reference_no          = VALUES(reference_no),
            split_cash_amount     = VALUES(split_cash_amount),
            split_wallet_amount   = VALUES(split_wallet_amount),
            split_wallet_provider = VALUES(split_wallet_provider)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('transactions', $conn->error);
    }

    foreach ($body['data']['transactions'] as $t) {

        $tid = (int)($t['id'] ?? 0);

        if ($tid === 0) {
            recordRowError(
                $rowErrors,
                'transactions',
                0,
                'Record skipped because ID is zero'
            );
            continue;
        }

        $cashier_name   = v($t, 'cashier_name');
        $date           = v($t, 'date');
        $time           = v($t, 'time');
        $total          = v($t, 'total');
        $paid           = v($t, 'paid');
        $change_due     = v($t, 'change_due');
        $items          = v($t, 'items');
        $original_items = v($t, 'original_items');
        $status         = v($t, 'status') ?? 'completed';
        $voided_by      = v($t, 'voided_by');
        $edited_by      = v($t, 'edited_by');
        $voided_at      = v($t, 'voided_at');
        $edited_at      = v($t, 'edited_at');
        $void_reason    = v($t, 'void_reason');
        $edit_remarks   = v($t, 'edit_remarks');
        $payment_method = v($t, 'payment_method') ?? 'Cash';
        $reference_no   = v($t, 'reference_no');
        $split_cash     = v($t, 'split_cash_amount');
        $split_wallet   = v($t, 'split_wallet_amount');
        $split_provider = v($t, 'split_wallet_provider');

        try {
            $stmt->bind_param(
                'isssdddsssssssssssdds',
                $tid,
                $cashier_name,
                $date,
                $time,
                $total,
                $paid,
                $change_due,
                $items,
                $original_items,
                $status,
                $voided_by,
                $edited_by,
                $voided_at,
                $edited_at,
                $void_reason,
                $edit_remarks,
                $payment_method,
                $reference_no,
                $split_cash,
                $split_wallet,
                $split_provider
            );

            if ($stmt->execute()) {
                $counts['transactions']++;
            } else {
                recordRowError(
                    $rowErrors,
                    'transactions',
                    $tid,
                    $stmt->error ?: 'Unknown execution error'
                );
            }

        } catch (Throwable $e) {
            recordRowError(
                $rowErrors,
                'transactions',
                $tid,
                $e->getMessage()
            );
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// PRODUCTS
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['products'])) {

    $sql = "INSERT INTO products
        (id, code, name, category, price, brand, seller_store,
         expiry_date, purchase_date, pieces, kg, measurement_type,
         purchase_price, image_path, date_added)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            code             = VALUES(code),
            name             = VALUES(name),
            category         = VALUES(category),
            price            = VALUES(price),
            brand            = VALUES(brand),
            seller_store     = VALUES(seller_store),
            expiry_date      = VALUES(expiry_date),
            purchase_date    = VALUES(purchase_date),
            pieces           = VALUES(pieces),
            kg               = VALUES(kg),
            measurement_type = VALUES(measurement_type),
            purchase_price   = VALUES(purchase_price),
            image_path       = VALUES(image_path)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('products', $conn->error);
    }

    foreach ($body['data']['products'] as $p) {

        $pid = (int)($p['id'] ?? 0);

        if ($pid === 0) {
            recordRowError($rowErrors, 'products', 0, 'Record skipped because ID is zero');
            continue;
        }

        $code             = v($p, 'code');
        $name             = v($p, 'name');
        $category         = v($p, 'category');
        $price            = v($p, 'price');
        $brand            = v($p, 'brand');
        $seller_store     = v($p, 'seller_store');
        $expiry_date      = v($p, 'expiry_date');
        $purchase_date    = v($p, 'purchase_date');
        $pieces           = (int)(v($p, 'pieces') ?? 0);
        $kg               = (float)(v($p, 'kg') ?? 0);
        $measurement_type = v($p, 'measurement_type') ?? 'pieces';
        $purchase_price   = v($p, 'purchase_price');
        $image_path       = v($p, 'image_path');
        $date_added       = v($p, 'date_added');

        try {
            $stmt->bind_param(
                'isssdssssidsdss',
                $pid,
                $code,
                $name,
                $category,
                $price,
                $brand,
                $seller_store,
                $expiry_date,
                $purchase_date,
                $pieces,
                $kg,
                $measurement_type,
                $purchase_price,
                $image_path,
                $date_added
            );

            if ($stmt->execute()) {
                $counts['products']++;
            } else {
                recordRowError($rowErrors, 'products', $pid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'products', $pid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// NEW_USER
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['users'])) {

    $sql = "INSERT INTO new_user
        (id, username, fullname, type, email, password, created_at)
        VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            username = VALUES(username),
            fullname = VALUES(fullname),
            type     = VALUES(type),
            email    = VALUES(email)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('users', $conn->error);
    }

    $tempHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    foreach ($body['data']['users'] as $u) {

        $uid = (int)($u['id'] ?? 0);

        if ($uid === 0) {
            recordRowError($rowErrors, 'users', 0, 'Record skipped because ID is zero');
            continue;
        }

        $username  = v($u, 'username');
        $fullname  = v($u, 'fullname');
        $type      = v($u, 'type');
        $email     = v($u, 'email');
        $createdAt = v($u, 'created_at') ?? date('Y-m-d H:i:s');

        try {
            $stmt->bind_param(
                'issssss',
                $uid,
                $username,
                $fullname,
                $type,
                $email,
                $tempHash,
                $createdAt
            );

            if ($stmt->execute()) {
                $counts['users']++;
            } else {
                recordRowError($rowErrors, 'users', $uid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'users', $uid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// PRODUCT_BATCHES
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['product_batches'])) {

    $sql = "INSERT INTO product_batches
        (id, product_id, code, name, category, brand, seller_store,
         purchase_price, price, quantity, kg, measurement_type,
         purchase_date, expiry_date, batch_date, status, image_path)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            product_id       = VALUES(product_id),
            code             = VALUES(code),
            name             = VALUES(name),
            category         = VALUES(category),
            brand            = VALUES(brand),
            seller_store     = VALUES(seller_store),
            purchase_price   = VALUES(purchase_price),
            price            = VALUES(price),
            quantity         = VALUES(quantity),
            kg               = VALUES(kg),
            measurement_type = VALUES(measurement_type),
            purchase_date    = VALUES(purchase_date),
            expiry_date      = VALUES(expiry_date),
            batch_date       = VALUES(batch_date),
            status           = VALUES(status),
            image_path       = VALUES(image_path)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('product_batches', $conn->error);
    }

    foreach ($body['data']['product_batches'] as $b) {

        $bid = (int)($b['id'] ?? 0);

        if ($bid === 0) {
            recordRowError($rowErrors, 'product_batches', 0, 'Record skipped because ID is zero');
            continue;
        }

        $product_id       = (int)($b['product_id'] ?? 0);
        $code             = v($b, 'code');
        $name             = v($b, 'name');
        $category         = v($b, 'category');
        $brand            = v($b, 'brand');
        $seller_store     = v($b, 'seller_store');
        $purchase_price   = v($b, 'purchase_price');
        $price            = v($b, 'price');
        $quantity         = (int)(v($b, 'quantity') ?? 0);
        $kg               = (float)(v($b, 'kg') ?? 0);
        $measurement_type = v($b, 'measurement_type') ?? 'pieces';
        $purchase_date    = v($b, 'purchase_date');
        $expiry_date      = v($b, 'expiry_date');
        $batch_date       = v($b, 'batch_date') ?? date('Y-m-d H:i:s');
        $status           = v($b, 'status') ?? 'active';
        $image_path       = v($b, 'image_path');

        try {
            $stmt->bind_param(
                'iisssssddidssssss',
                $bid,
                $product_id,
                $code,
                $name,
                $category,
                $brand,
                $seller_store,
                $purchase_price,
                $price,
                $quantity,
                $kg,
                $measurement_type,
                $purchase_date,
                $expiry_date,
                $batch_date,
                $status,
                $image_path
            );

            if ($stmt->execute()) {
                $counts['product_batches']++;
            } else {
                recordRowError($rowErrors, 'product_batches', $bid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'product_batches', $bid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// EXPIRED_PRODUCTS
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['expired_products'])) {

    $sql = "INSERT INTO expired_products
        (id, batch_id, product_id, code, name, category, brand, seller_store,
         purchase_price, price, quantity, kg, measurement_type,
         purchase_date, expiry_date, expired_date, days_expired,
         batch_date, moved_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            batch_id         = VALUES(batch_id),
            product_id       = VALUES(product_id),
            code             = VALUES(code),
            name             = VALUES(name),
            category         = VALUES(category),
            brand            = VALUES(brand),
            seller_store     = VALUES(seller_store),
            purchase_price   = VALUES(purchase_price),
            price            = VALUES(price),
            quantity         = VALUES(quantity),
            kg               = VALUES(kg),
            measurement_type = VALUES(measurement_type),
            purchase_date    = VALUES(purchase_date),
            expiry_date      = VALUES(expiry_date),
            expired_date     = VALUES(expired_date),
            days_expired     = VALUES(days_expired),
            batch_date       = VALUES(batch_date),
            moved_at         = VALUES(moved_at)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('expired_products', $conn->error);
    }

    foreach ($body['data']['expired_products'] as $e) {

        $eid = (int)($e['id'] ?? 0);

        if ($eid === 0) {
            recordRowError($rowErrors, 'expired_products', 0, 'Record skipped because ID is zero');
            continue;
        }

        $batch_id         = (int)($e['batch_id'] ?? 0);
        $product_id       = (int)($e['product_id'] ?? 0);
        $code             = v($e, 'code');
        $name             = v($e, 'name');
        $category         = v($e, 'category');
        $brand            = v($e, 'brand');
        $seller_store     = v($e, 'seller_store');
        $purchase_price   = v($e, 'purchase_price');
        $price            = v($e, 'price');
        $quantity         = (int)(v($e, 'quantity') ?? 0);
        $kg               = (float)(v($e, 'kg') ?? 0);
        $measurement_type = v($e, 'measurement_type') ?? 'pieces';
        $purchase_date    = v($e, 'purchase_date');
        $expiry_date      = v($e, 'expiry_date');
        $expired_date     = v($e, 'expired_date');
        $days_expired     = (int)(v($e, 'days_expired') ?? 0);
        $batch_date       = v($e, 'batch_date');
        $moved_at         = v($e, 'moved_at') ?? date('Y-m-d H:i:s');

        try {
            $stmt->bind_param(
                'iiisssssddidssssiss',
                $eid,
                $batch_id,
                $product_id,
                $code,
                $name,
                $category,
                $brand,
                $seller_store,
                $purchase_price,
                $price,
                $quantity,
                $kg,
                $measurement_type,
                $purchase_date,
                $expiry_date,
                $expired_date,
                $days_expired,
                $batch_date,
                $moved_at
            );

            if ($stmt->execute()) {
                $counts['expired_products']++;
            } else {
                recordRowError($rowErrors, 'expired_products', $eid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'expired_products', $eid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// RESTOCK_REQUESTS
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['restock_requests'])) {

    $sql = "INSERT INTO restock_requests
        (id, product_id, code, name, category, brand, seller_store,
         purchase_price, price, quantity, kg, measurement_type,
         purchase_date, expiry_date, notes, status,
         requested_at, approved_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            product_id       = VALUES(product_id),
            code             = VALUES(code),
            name             = VALUES(name),
            category         = VALUES(category),
            brand            = VALUES(brand),
            seller_store     = VALUES(seller_store),
            purchase_price   = VALUES(purchase_price),
            price            = VALUES(price),
            quantity         = VALUES(quantity),
            kg               = VALUES(kg),
            measurement_type = VALUES(measurement_type),
            purchase_date    = VALUES(purchase_date),
            expiry_date      = VALUES(expiry_date),
            notes            = VALUES(notes),
            status           = VALUES(status),
            approved_at      = VALUES(approved_at)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('restock_requests', $conn->error);
    }

    foreach ($body['data']['restock_requests'] as $r) {

        $rid = (int)($r['id'] ?? 0);

        if ($rid === 0) {
            recordRowError($rowErrors, 'restock_requests', 0, 'Record skipped because ID is zero');
            continue;
        }

        $product_id       = (int)($r['product_id'] ?? 0);
        $code             = v($r, 'code');
        $name             = v($r, 'name');
        $category         = v($r, 'category');
        $brand            = v($r, 'brand');
        $seller_store     = v($r, 'seller_store');
        $purchase_price   = v($r, 'purchase_price');
        $price            = v($r, 'price');
        $quantity         = (int)(v($r, 'quantity') ?? 0);
        $kg               = (float)(v($r, 'kg') ?? 0);
        $measurement_type = v($r, 'measurement_type') ?? 'pieces';
        $purchase_date    = v($r, 'purchase_date');
        $expiry_date      = v($r, 'expiry_date');
        $notes            = v($r, 'notes');
        $status           = v($r, 'status') ?? 'pending';
        $requested_at     = v($r, 'requested_at') ?? date('Y-m-d H:i:s');
        $approved_at      = v($r, 'approved_at');

        try {
            $stmt->bind_param(
                'iisssssddidsssssss',
                $rid,
                $product_id,
                $code,
                $name,
                $category,
                $brand,
                $seller_store,
                $purchase_price,
                $price,
                $quantity,
                $kg,
                $measurement_type,
                $purchase_date,
                $expiry_date,
                $notes,
                $status,
                $requested_at,
                $approved_at
            );

            if ($stmt->execute()) {
                $counts['restock_requests']++;
            } else {
                recordRowError($rowErrors, 'restock_requests', $rid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'restock_requests', $rid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// INVENTORY_AUDIT
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['inventory_audit'])) {

    $sql = "INSERT INTO inventory_audit
        (id, batch_id, product_id, action,
         previous_quantity, new_quantity, previous_kg, new_kg,
         seller_store, purchase_price, notes, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            batch_id          = VALUES(batch_id),
            product_id        = VALUES(product_id),
            action            = VALUES(action),
            previous_quantity = VALUES(previous_quantity),
            new_quantity      = VALUES(new_quantity),
            previous_kg       = VALUES(previous_kg),
            new_kg            = VALUES(new_kg),
            seller_store      = VALUES(seller_store),
            purchase_price    = VALUES(purchase_price),
            notes             = VALUES(notes),
            created_at        = VALUES(created_at)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('inventory_audit', $conn->error);
    }

    foreach ($body['data']['inventory_audit'] as $a) {

        $aid = (int)($a['id'] ?? 0);

        if ($aid === 0) {
            recordRowError($rowErrors, 'inventory_audit', 0, 'Record skipped because ID is zero');
            continue;
        }

        $batch_id       = (int)(v($a, 'batch_id') ?? 0);
        $product_id     = (int)(v($a, 'product_id') ?? 0);
        $action         = v($a, 'action');
        $prev_q         = (int)(v($a, 'previous_quantity') ?? 0);
        $new_q          = (int)(v($a, 'new_quantity') ?? 0);
        $prev_kg        = (float)(v($a, 'previous_kg') ?? 0);
        $new_kg         = (float)(v($a, 'new_kg') ?? 0);
        $seller_store   = v($a, 'seller_store');
        $purchase_price = v($a, 'purchase_price');
        $notes          = v($a, 'notes');
        $created_at     = v($a, 'created_at') ?? date('Y-m-d H:i:s');

        try {
            $stmt->bind_param(
                'iiisiiddssss',
                $aid,
                $batch_id,
                $product_id,
                $action,
                $prev_q,
                $new_q,
                $prev_kg,
                $new_kg,
                $seller_store,
                $purchase_price,
                $notes,
                $created_at
            );

            if ($stmt->execute()) {
                $counts['inventory_audit']++;
            } else {
                recordRowError($rowErrors, 'inventory_audit', $aid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'inventory_audit', $aid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// EDIT_DELETION_LOG
// ═══════════════════════════════════════════════════════════════════════════
if (!empty($body['data']['edit_deletion_log'])) {

    $sql = "INSERT INTO edit_deletion_log
        (id, transaction_id, edit_id, deleted_by, deleted_at, reason)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            transaction_id = VALUES(transaction_id),
            edit_id        = VALUES(edit_id),
            deleted_by     = VALUES(deleted_by),
            deleted_at     = VALUES(deleted_at),
            reason         = VALUES(reason)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        prepareFailed('edit_deletion_log', $conn->error);
    }

    foreach ($body['data']['edit_deletion_log'] as $l) {

        $lid = (int)($l['id'] ?? 0);

        if ($lid === 0) {
            recordRowError($rowErrors, 'edit_deletion_log', 0, 'Record skipped because ID is zero');
            continue;
        }

        $transaction_id = (int)(v($l, 'transaction_id') ?? 0);
        $edit_id        = (int)(v($l, 'edit_id') ?? 0);
        $deleted_by     = v($l, 'deleted_by');
        $deleted_at     = v($l, 'deleted_at');
        $reason         = v($l, 'reason');

        try {
            $stmt->bind_param(
                'iiisss',
                $lid,
                $transaction_id,
                $edit_id,
                $deleted_by,
                $deleted_at,
                $reason
            );

            if ($stmt->execute()) {
                $counts['edit_deletion_log']++;
            } else {
                recordRowError($rowErrors, 'edit_deletion_log', $lid, $stmt->error ?: 'Unknown execution error');
            }

        } catch (Throwable $e) {
            recordRowError($rowErrors, 'edit_deletion_log', $lid, $e->getMessage());
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// SYNC LOG
// ═══════════════════════════════════════════════════════════════════════════

$createLogSql = "CREATE TABLE IF NOT EXISTS sync_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    synced_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    origin VARCHAR(255),
    transactions INT DEFAULT 0,
    products INT DEFAULT 0,
    users INT DEFAULT 0,
    product_batches INT DEFAULT 0,
    expired_products INT DEFAULT 0,
    restock_requests INT DEFAULT 0,
    inventory_audit INT DEFAULT 0,
    edit_deletion_log INT DEFAULT 0
)";

if (!$conn->query($createLogSql)) {
    recordRowError(
        $rowErrors,
        'sync_log',
        0,
        'Could not create sync_log table: ' . $conn->error
    );
}

$logOrigin = trim((string)($body['origin'] ?? '')) ?: 'unknown';

$c_txn     = $counts['transactions'];
$c_prod    = $counts['products'];
$c_users   = $counts['users'];
$c_batches = $counts['product_batches'];
$c_expired = $counts['expired_products'];
$c_restock = $counts['restock_requests'];
$c_audit   = $counts['inventory_audit'];
$c_log     = $counts['edit_deletion_log'];

$stmt = $conn->prepare("INSERT INTO sync_log
    (origin, transactions, products, users, product_batches,
     expired_products, restock_requests, inventory_audit, edit_deletion_log)
    VALUES (?,?,?,?,?,?,?,?,?)");

if ($stmt) {

    try {
        $stmt->bind_param(
            'siiiiiiii',
            $logOrigin,
            $c_txn,
            $c_prod,
            $c_users,
            $c_batches,
            $c_expired,
            $c_restock,
            $c_audit,
            $c_log
        );

        if (!$stmt->execute()) {
            recordRowError(
                $rowErrors,
                'sync_log',
                0,
                $stmt->error ?: 'Unknown sync log error'
            );
        }

    } catch (Throwable $e) {
        recordRowError(
            $rowErrors,
            'sync_log',
            0,
            $e->getMessage()
        );
    }

} else {
    recordRowError(
        $rowErrors,
        'sync_log',
        0,
        $conn->error
    );
}

// ═══════════════════════════════════════════════════════════════════════════
// FINAL RESPONSE
// ═══════════════════════════════════════════════════════════════════════════

// Any failed row means the upload is not fully successful.
$hasErrors = !empty($rowErrors);

if ($hasErrors) {
    http_response_code(500);
}

// Discard accidental output from included files or PHP warnings.
$buffer = ob_get_clean();

if (!empty($buffer)) {
    error_log(
        'receive.php discarded output: ' . substr($buffer, 0, 500)
    );
}

echo json_encode([
    'ok' => !$hasErrors,

    'message' => $hasErrors
        ? 'Upload completed with errors. Some records were not synchronized.'
        : 'All records synchronized successfully.',

    'counts' => $counts,

    'inserted_txns' => $counts['transactions'],
    'inserted_products' => $counts['products'],
    'inserted_users' => $counts['users'],

    'received_at' => date('c'),

    'error_count' => count($rowErrors),
    'errors' => $rowErrors

], JSON_UNESCAPED_SLASHES);
