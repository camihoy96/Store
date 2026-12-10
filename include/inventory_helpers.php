function syncProductToNextActiveBatch($conn, $product_id) {
    $next = $conn->query("
        SELECT price, purchase_price, image_path, seller_store, expiry_date, purchase_date, measurement_type
        FROM product_batches
        WHERE product_id = $product_id AND status = 'active' AND (quantity > 0 OR kg > 0)
        ORDER BY id ASC LIMIT 1
    ")->fetch_assoc();

    $tot = $conn->query("
        SELECT SUM(quantity) AS q, SUM(kg) AS k
        FROM product_batches WHERE product_id = $product_id AND status = 'active'
    ")->fetch_assoc();
    $np = (int)($tot['q'] ?? 0);
    $nk = (float)($tot['k'] ?? 0);

    if ($next) {
        $img = !empty($next['image_path'])    ? "'".$conn->real_escape_string($next['image_path'])."'"    : "NULL";
        $exp = !empty($next['expiry_date'])   ? "'".$conn->real_escape_string($next['expiry_date'])."'"   : "NULL";
        $pur = !empty($next['purchase_date']) ? "'".$conn->real_escape_string($next['purchase_date'])."'" : "NULL";
        $sel = $conn->real_escape_string($next['seller_store']);
        $conn->query("
            UPDATE products SET pieces=$np, kg=$nk,
                price={$next['price']}, purchase_price={$next['purchase_price']},
                image_path=$img, seller_store='$sel',
                expiry_date=$exp, purchase_date=$pur,
                measurement_type='{$next['measurement_type']}'
            WHERE id=$product_id
        ");
    } else {
        $conn->query("UPDATE products SET pieces=$np, kg=$nk WHERE id=$product_id");
    }
}