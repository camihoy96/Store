<?php
session_start();

if (!isset($_SESSION['loggedin'])) { header("Location: index.php"); exit; }

require('dbconn.php');

// ─── FETCH SYSTEM SETTINGS ─────────────────────────────────────────────────────
$systemSettings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $result->fetch_assoc()) {
    $systemSettings[$row['setting_key']] = $row['setting_value'];
}

$businessName     = $systemSettings['business_name']       ?? 'Angel\'s Bakeshop';
$businessSubtitle = $systemSettings['business_subtitle']   ?? 'POS SYSTEM';
$businessAddress  = $systemSettings['business_address']    ?? 'Upper Batinguel, Dumaguete City, Negros Oriental 6200';
$businessPhone    = $systemSettings['business_phone']      ?? '0905 615 2262';
$currencySymbol   = $systemSettings['currency_symbol']     ?? '₱';
$enableCash       = $systemSettings['enable_cash']         ?? '1';
$enableEwallet    = $systemSettings['enable_ewallet']      ?? '1';
$receiptFooter    = $systemSettings['receipt_footer']      ?? 'Thank you for your purchase!';
$autoPrintReceipt = $systemSettings['auto_print_receipt']  ?? '1';
$logoPath         = $systemSettings['logo_path']           ?? '';
$themeBgColor = $systemSettings['theme_bg_color'] ?? '#111318';
$themeCardColor = $systemSettings['theme_card_color'] ?? '#1e2330';
$themeAccentColor = $systemSettings['theme_accent_color'] ?? '#ff8800';
$logoPillBgColor = $systemSettings['logo_pill_bg_color'] ?? '#ff8800';
$logoPillTextColor = $systemSettings['logo_pill_text_color'] ?? '#ffffff';
$enableCustomProduct = $systemSettings['enable_custom_product'] ?? '1';
$customProductLabel  = $systemSettings['custom_product_label']  ?? '➕ Add Custom Product';
$enableBreadType     = $systemSettings['enable_bread_type']     ?? '1';
$customNameLabel     = $systemSettings['custom_name_label']     ?? 'Custom Name';
$breadTypeLabel      = $systemSettings['bread_type_label']      ?? 'Bread Type';
$priceLabel          = $systemSettings['price_label']           ?? 'Price';
$qtyLabel            = $systemSettings['qty_label']             ?? 'Qty';
$unitLabel           = $systemSettings['unit_label']            ?? 'Unit';
$addButtonLabel      = $systemSettings['add_button_label']      ?? 'Add 🛒';
$receiptWidth     = (float)($systemSettings['receipt_width']     ?? 57);  // paper width (mm)
$receiptPrintable = (float)($systemSettings['receipt_printable'] ?? 48);  // printable area (mm)
$receiptFontSize  = (float)($systemSettings['receipt_font_size'] ?? 10); 
if ($receiptPrintable <= 0 || $receiptPrintable >= $receiptWidth) {
    $receiptPrintable = max(40, $receiptWidth - 9);
}
// ─── FETCH PAYMENT METHODS ─────────────────────────────────────────────────────
$paymentMethods = [];
$result = $conn->query("SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY display_order ASC");
while ($row = $result->fetch_assoc()) {
    $paymentMethods[] = $row;
}

// ─── LOAD PRODUCTS (INCLUDE OUT OF STOCK & EXPIRED) ────────────────────────────────────────
$products = [];
$result = $conn->query(
    "SELECT p.id, CONCAT('P', p.id) AS code, p.name, p.price,
    p.pieces, p.kg, p.measurement_type, p.image_path, p.brand, p.category,
    -- Only sum ACTIVE stock so available quantity correctly shows as 0 for soldout/expired
    COALESCE((SELECT SUM(quantity) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_quantity,
    COALESCE((SELECT SUM(kg) FROM product_batches WHERE product_id = p.id AND status = 'active'), 0) AS total_kg,
    -- Count all batches to ensure the product is included in the list
    (SELECT COUNT(*) FROM product_batches WHERE product_id = p.id AND status IN ('active', 'soldout', 'expired')) AS batch_count
    FROM products p
    WHERE p.id IN (
        SELECT DISTINCT product_id 
        FROM product_batches 
        WHERE status IN ('active', 'soldout', 'expired')
    )
    ORDER BY p.category, p.name"
);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Use aggregated totals from ACTIVE batches only
        $row['pieces'] = $row['total_quantity'] ?? 0;
        $row['kg'] = $row['total_kg'] ?? 0;
        $row['measurement_type'] = $row['measurement_type'] ?? 'pieces';
        
        // Fix image path
        if (!empty($row['image_path'])) {
            if (strpos($row['image_path'], 'uploads/') === 0 || strpos($row['image_path'], 'product/') === 0) {
                // Already has correct prefix
            } else {
                $row['image_path'] = 'uploads/' . $row['image_path'];
            }
        } else {
            $row['image_path'] = 'image/sje.png';
        }
        
        // Check if product has ACTIVE stock
        $hasStock = ($row['measurement_type'] === 'kg') ? ($row['kg'] > 0) : ($row['pieces'] > 0);
        
        // ALWAYS add to products array, but flag low/out of stock
        $row['is_low_stock'] = $hasStock && (($row['measurement_type'] === 'kg') ? ($row['kg'] < 5.0) : ($row['pieces'] < 5));
        $row['is_out_of_stock'] = !$hasStock;
        
        $products[] = $row;
    }
}
// Resolve the logo once — works from any page that includes this header.
// $logoPath is stored relative to /Store/, e.g. "image/logo/logo.png".
$logoWebUrl  = '/Store/' . ltrim($logoPath, '/');
$logoFsPath  = __DIR__ . '/../' . ltrim($logoPath, '/'); // header.php is in /include/
$logoExists  = !empty($logoPath) && file_exists($logoFsPath);
// ─── UNIQUE CATEGORIES ─────────────────────────────────────────────────────────
$categories = [];
foreach ($products as $p) {
    $cat = trim($p['category'] ?? 'General');
    if ($cat && !in_array($cat, $categories)) $categories[] = $cat;
}
if (empty($categories)) $categories = ['All'];

// ─── LOAD BREAD TYPES ──────────────────────────────────────────────────────────
$breads = [];
$br = $conn->query("SELECT name, price FROM breads ORDER BY name");
if ($br) while ($row = $br->fetch_assoc()) $breads[] = $row;

// ─── CASHIER ───────────────────────────────────────────────────────────────────
$cashierName = isset($_SESSION['fullname'])
    ? htmlspecialchars($_SESSION['fullname'])
    : 'Default Cashier';

date_default_timezone_set('Asia/Manila');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>St4nger POS</title>
<!-- ===== FAVICON ===== -->
<link rel="icon" type="image/png" sizes="96x96" href="/image/favicon/favicon-96x96.png?v=3">
<link rel="icon" type="image/svg+xml" href="/image/favicon/favicon.svg?v=3">
<link rel="shortcut icon" href="/image/favicon/favicon.svg?v=3">
<link rel="apple-touch-icon" sizes="180x180" href="/image/favicon/apple-touch-icon.png?v=3">
<link rel="manifest" href="/image/favicon/site.webmanifest">
<meta name="msapplication-TileColor" content="#ff8800">
<meta name="theme-color" content="#111318">
<!-- ===== END FAVICON ===== -->
<script src="js/sweetalert2.min.js"></script>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }

body {
  font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  font-size: 13px;
  background: #1a1a1a;
  color: #f0f0f0;
  height: 100vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  user-select: none;
}

/* ══ TOP BAR ══════════════════════════════════════════════════════════ */
.top-bar {
  background: linear-gradient(180deg, #3a3a3a 0%, #2a2a2a 100%);
  display: flex; align-items: center;
  padding: 0 8px; height: 42px;
  border-bottom: 2px solid #111;
  flex-shrink: 0; gap: 6px;
}
  .logo-block {
  background: linear-gradient(135deg, <?= htmlspecialchars($logoPillBgColor) ?>, <?= htmlspecialchars($logoPillBgColor) ?>);
  border-radius: 6px;
  padding: 3px 10px;
  display: flex;
  flex-direction: row;
  align-items: center;
  gap: 8px;
  line-height: 1.1;
  min-height: 36px;
}
.logo-block .logo-img {
  height: 60px;
  width: auto;
  max-width: 120px;
  display: block;
  border-radius: 3px;
  flex-shrink: 0;
  object-fit: contain;
}
.logo-block .logo-text {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}
.logo-block .brand { 
  font-weight: 900; 
  font-size: 13px; 
  color: <?= htmlspecialchars($logoPillTextColor) ?>; 
  letter-spacing: 0.5px; 
  margin-bottom: 1px;
}
.logo-block .sub   { 
  font-size: 9px; 
  color: <?= htmlspecialchars($logoPillTextColor) ?>; 
  letter-spacing: 1.5px; 
  font-weight: 600; 
}
.top-clock { color: #ffcc66; font-weight: 700; font-size: 12px; margin-left: 15px; }
.top-spacer { flex: 1; }
.top-icon-group { display: flex; gap: 10px; }
.top-icon {
  width: 34px; height: 30px;
  background: linear-gradient(180deg, #e7d8d8, #e2dada);
  border: 1px solid #666; border-radius: 4px;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; font-size: 14px; color: #ccc; transition: background 0.15s;
}
.top-icon:hover { background: linear-gradient(180deg, #ff8800, #cc5500); color: white; border-color: #ff8800; }
.menu-btn {
  background: linear-gradient(180deg, #555, #3a3a3a);
  border: 1px solid #666; border-radius: 4px;
  color: white; font-size: 18px; cursor: pointer;
  width: 34px; height: 30px;
  display: flex; align-items: center; justify-content: center;
  transition: background 0.15s;
}
.menu-btn:hover { background: linear-gradient(180deg, #ff8800, #cc5500); border-color: #ff8800; }

/* ══ SIDEBAR ══════════════════════════════════════════════════════════ */
.sidebar {
  width: 220px; background: #1c2a1e;
  position: fixed; top: 42px; left: 0;
  height: calc(100vh - 42px - 28px);
  display: none; flex-direction: column;
  z-index: 800; box-shadow: 3px 0 12px rgba(0,0,0,0.5);
  border-right: 1px solid #2a4030;
}
.sidebar a {
  display: flex; align-items: center; gap: 10px;
  padding: 12px 16px; color: #aaccb0; text-decoration: none;
  font-size: 13px; border-bottom: 1px solid #1e3022;
  transition: background 0.15s;
}
.sidebar a:hover { background: #ff8800; color: white; }

/* ══ MAIN LAYOUT ══════════════════════════════════════════════════════ */
.main-wrap { display: flex; flex: 1; overflow: hidden; }

/* ══ LEFT – ORDER PANEL ══════════════════════════════════════════════ */
.order-panel {
  width: 268px; background: #f0f0f0;
  display: flex; flex-direction: column;
  border-right: 2px solid #888; flex-shrink: 0; color: #222;
}
.order-type {
  background: linear-gradient(180deg, #e0e0e0, #d0d0d0);
  text-align: center; padding: 6px;
  font-weight: 700; font-size: 13px; color: #333;
  border-bottom: 1px solid #bbb; flex-shrink: 0;
}
.order-items { flex: 1; overflow-y: auto; }
.order-items::-webkit-scrollbar { width: 4px; }
.order-items::-webkit-scrollbar-thumb { background: #aaa; border-radius: 2px; }
.order-item {
  display: flex; align-items: center;
  padding: 5px 8px; border-bottom: 1px solid #ddd;
  cursor: pointer; font-size: 12px; gap: 4px; transition: background 0.1s;
}
.order-item:hover { background: #ddeeff; }
.order-item.selected { background: #2a6fc9; color: white; }
.order-item .qty   { width: 18px; font-weight: 700; flex-shrink: 0; }
.order-item .name  { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.order-item .price { min-width: 56px; text-align: right; font-weight: 600; }
.order-item .del   { color: #cc0000; font-weight: 900; font-size: 15px; cursor: pointer; padding: 0 2px; line-height: 1; }
.order-item.selected .del { color: #ffaaaa; }
.order-empty { text-align: center; color: #888; padding: 30px 10px; font-size: 12px; }

.order-footer { background: #ddd; border-top: 2px solid #bbb; padding: 8px; flex-shrink: 0; }
.total-row { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 2px; }
.total-label  { font-size: 11px; color: #0f0e0e; }
.total-count  { font-size: 13px; font-weight: 700; color: #444; }
.total-amount { font-size: 24px; font-weight: 900; color: #111; }
.cash-row { display: flex; gap: 6px; margin-top: 6px; align-items: center; }
.cash-row label { font-size: 11px; color: #555; font-weight: 600; white-space: nowrap; }
.cash-input {
  flex: 1; padding: 5px 8px;
  border: 1.5px solid #999; border-radius: 4px;
  font-size: 14px; font-weight: 700; background: white;
}
.cash-input:focus { outline: none; border-color: #ff8800; }
.change-row { margin-top: 4px; text-align: right; font-size: 12px; font-weight: 700; color: #006600; min-height: 18px; }
.change-row.short { color: #cc0000; }
.pay-btns { display: flex; gap: 5px; margin-top: 7px; }
.pay-btn {
  flex: 1; padding: 10px 4px; border: none; border-radius: 5px;
  cursor: pointer; font-weight: 700; font-size: 12px;
  display: flex; flex-direction: column; align-items: center; gap: 2px;
  transition: filter 0.15s; color: white;
}
.pay-btn:hover { filter: brightness(1.15); }
.pay-btn.cash   { background: linear-gradient(180deg, #ff9900, #dd6600); }
.pay-btn.wallet { background: linear-gradient(180deg, #dd3333, #aa1111); }
.pay-btn.more   { background: linear-gradient(180deg, #555, #333); }
.pay-btn .icon  { font-size: 16px; }

/* ══ RIGHT – MENU PANEL ══════════════════════════════════════════════ */
.menu-panel { flex: 1; display: flex; flex-direction: column; background: #2a2a2a; min-width: 0; }
.cat-tabs { display: flex; background: #444; flex-shrink: 0; overflow-x: auto; border-bottom: 2px solid #222; }
.cat-tabs::-webkit-scrollbar { height: 3px; }
.cat-tabs::-webkit-scrollbar-thumb { background: #ff8800; }
.cat-tab {
  padding: 9px 16px; font-size: 12px; font-weight: 600;
  cursor: pointer; background: #555; color: #ccc;
  border: none; white-space: nowrap;
  border-right: 1px solid #3a3a3a; transition: background 0.15s; flex-shrink: 0;
}
.cat-tab:hover { background: #666; color: white; }
.cat-tab.active { background: linear-gradient(180deg, #ff9900, #ff6600); color: white; }

.sub-bar { display: flex; align-items: center; background: #333; padding: 5px 8px; gap: 8px; flex-shrink: 0; border-bottom: 1px solid #222; }
.search-input {
  flex: 1; padding: 6px 10px;
  background: #555; border: 1.5px solid #666;
  border-radius: 5px; color: white; font-size: 12px; transition: border-color 0.15s;
}
.search-input::placeholder { color: #c0bbbb; }
.search-input:focus { outline: none; border-color: #ff8800; background: #444; }
.hint-key { background: #444; border: 1px solid #666; border-radius: 3px; padding: 2px 6px; font-family: monospace; color: #1ffa02; font-size: 10px; }

.menu-grid {
  flex: 1; display: grid;
  grid-template-columns: repeat(auto-fill, minmax(115px, 1fr));
  gap: 3px; padding: 5px; overflow-y: auto; align-content: start;
}
.menu-grid::-webkit-scrollbar { width: 5px; }
.menu-grid::-webkit-scrollbar-thumb { background: #555; border-radius: 3px; }
.menu-item {
  background: linear-gradient(180deg, #4a4a4a, #3a3a3a);
  color: #eee; border-radius: 5px; cursor: pointer;
  border: 1px solid #555; overflow: hidden;
  display: flex; flex-direction: column; height: 120px;
  transition: border-color 0.15s, transform 0.1s; position: relative;
}
.menu-item:hover  { border-color: #ff8800; transform: translateY(-1px); }
.menu-item.out    { opacity: 0.45; cursor: not-allowed; }
.menu-item.low-s  { border-color: #cc8800; }
.menu-item-img    { height: 55px; background-size: cover; background-position: center; background-color: #333; flex-shrink: 0; }
.menu-item-info   { flex: 1; padding: 4px 5px; display: flex; flex-direction: column; justify-content: center; }
.menu-item-name   { font-size: 10px; font-weight: 600; line-height: 1.2; color: #f0f0f0; }
.menu-item-price  { font-size: 10px; color: #ffcc66; font-weight: 700; margin-top: 1px; }
.menu-item-qty    { font-size: 9px; color: #ddcdcd; }
.menu-item-qty.low       { color: #ff8800; font-weight: 700; }
.menu-item-qty.out-label { color: #cc4444; font-weight: 700; }
.out-overlay { position: absolute; inset: 0; background: rgba(0,0,0,0.45); display: flex; align-items: center; justify-content: center; }
.out-overlay span { background: #cc0000; color: white; font-size: 9px; font-weight: 700; padding: 2px 6px; border-radius: 3px; }
.low-badge { position: absolute; top: 3px; right: 3px; background: #cc8800; color: white; font-size: 8px; font-weight: 700; padding: 1px 4px; border-radius: 2px; }
.no-items { grid-column: 1/-1; text-align: center; color: #666; padding: 40px; font-size: 14px; }

/* Custom strip */
.custom-strip { background: #222; border-top: 1px solid #333; padding: 6px 8px; flex-shrink: 0; }
.custom-strip-title { font-size: 10px; font-weight: 700; color: #fff8f8; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px; }
.custom-row { display: flex; gap: 5px; flex-wrap: wrap; }
.custom-input { background: #3a3a3a; border: 1px solid #555; color: #eee; border-radius: 4px; padding: 5px 7px; font-size: 12px; transition: border-color 0.15s; }
.custom-input::placeholder { color: #b8b4b4; }
.custom-input:focus { outline: none; border-color: #ff8800; background: #444; }
.ci-name { flex: 2; min-width: 100px; }
.ci-type { flex: 2; min-width: 120px; }
.ci-price { flex: 1; min-width: 70px; }
.ci-qty  { width: 60px; }
.ci-unit { width: 90px; }
.btn-custom-add { padding: 5px 14px; background: linear-gradient(180deg, #ff9900, #cc6600); color: white; border: none; border-radius: 4px; font-size: 12px; font-weight: 700; cursor: pointer; transition: filter 0.15s; white-space: nowrap; }
.btn-custom-add:hover { filter: brightness(1.1); }

.customer-bar { background: #3f3939; border-top: 1px solid #222; padding: 5px 10px; font-size: 11px; color: #ffeeee; flex-shrink: 0; display: flex; justify-content: space-between; align-items: center; }
.customer-bar .cashier-name { color: #67d40e; font-weight: 700; }

/* ══ STATUS BAR ══════════════════════════════════════════════════════ */
.status-bar { background: #1a1a1a; border-top: 1px solid #111; display: flex; align-items: center; padding: 3px 10px; gap: 16px; font-size: 10px; color: #fffefe; flex-shrink: 0; height: 28px; }
.status-bar span { border-right: 1px solid #333; padding-right: 16px; }
.status-bar span:last-child { border-right: none; }
.status-offline { color: #ec4747 !important; font-weight: 700; }
.status-online  { color: #6bf112 !important; font-weight: 700; }

/* ══ MODALS ══════════════════════════════════════════════════════════ */
.modal-overlay { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.45); display: none; align-items: center; justify-content: center; z-index: 9999; }
.modal-overlay.show { display: flex; }

.pay-modal { background: linear-gradient(180deg, #e0e0e0, #cccccc); border: 2px solid #888; border-radius: 7px; width: 370px; box-shadow: 0 12px 40px rgba(0,0,0,0.6); overflow: hidden; }
.pay-modal-title { background: linear-gradient(180deg, #ff9900, #ff6600); padding: 8px 14px; display: flex; justify-content: space-between; align-items: center; }
.pay-modal-title span { font-weight: 700; font-size: 13px; color: white; letter-spacing: 1px; }
.modal-x { background: #aa2200; color: white; border: none; border-radius: 3px; width: 22px; height: 22px; font-size: 13px; cursor: pointer; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.modal-x:hover { background: #cc0000; }
.pay-modal-body { padding: 16px; color: #222; }
.pm-row { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.pm-label { font-size: 11px; font-weight: 600; width: 80px; color: #444; }
.pm-input { flex: 1; padding: 7px 10px; border: 1.5px solid #aaa; border-radius: 4px; font-size: 14px; background: white; font-weight: 700; }
.pm-input:focus { outline: none; border-color: #ff8800; }
.pm-summary { background: #f8f8f8; border: 1px solid #ddd; border-radius: 4px; padding: 10px; margin-bottom: 12px; font-size: 12px; max-height: 180px; overflow-y: auto; }
.pm-summary-row { display: flex; justify-content: space-between; margin-bottom: 3px; }
.pm-summary-row.total { font-size: 15px; font-weight: 800; color: #006600; margin-top: 4px; border-top: 1px solid #ddd; padding-top: 4px; }
.pm-change { text-align: center; padding: 6px; border-radius: 4px; font-size: 13px; font-weight: 700; margin-bottom: 12px; background: #e8f5e8; color: #006600; transition: background 0.2s; }
.pm-change.short { background: #fde8e8; color: #cc0000; }
.pm-btns { display: flex; gap: 8px; }
.pm-btn { flex: 1; padding: 9px; border: none; border-radius: 5px; font-size: 13px; font-weight: 700; cursor: pointer; transition: filter 0.15s; color: white; }
.pm-btn:hover { filter: brightness(1.1); }
.pm-btn.cancel  { background: linear-gradient(180deg, #888, #555); }
.pm-btn.proceed { background: linear-gradient(180deg, #ff9900, #cc6600); }

.err-modal {
  background: linear-gradient(180deg, #eee, #ddd);
  border: 2px solid #888;
  border-radius: 7px;
  width: 320px;
  box-shadow: 0 12px 40px rgba(0,0,0,0.6);
  overflow: hidden;
  z-index: 99999 !important;
}
.err-bar { background: #cc2200; padding: 5px 14px; display: flex; justify-content: space-between; align-items: center; }
.err-bar span { font-weight: 700; font-size: 12px; color: white; }
.err-body { padding: 20px 16px; display: flex; gap: 14px; align-items: center; color: #222; }
.err-icon { width: 44px; height: 44px; background: #cc0000; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 22px; font-weight: 900; flex-shrink: 0; }
.err-msg { font-size: 13px; line-height: 1.4; }
.err-foot { padding: 0 16px 16px; display: flex; justify-content: center; }
.ok-btn { background: linear-gradient(180deg, #888, #666); color: white; border: none; border-radius: 4px; padding: 7px 44px; font-size: 13px; font-weight: 700; cursor: pointer; }
.ok-btn:hover { filter: brightness(1.1); }

.dash-modal { background: white; border-radius: 10px; width: 200%; max-width: 90%; height: 90%; padding: 24px; box-shadow: 0 16px 50px rgba(0,0,0,0.5); max-height: 150vh; overflow-y: auto; color: #222; }
.dash-modal h2 { color: #ff6600; text-align: center; margin-bottom: 8px; }
/* ══ CART PROTECTION ═══════════════════════════════════════════════ */
.top-icon.disabled, .menu-btn.disabled, .sidebar a.disabled {
  opacity: 0.4;
  pointer-events: none;
  cursor: not-allowed;
  filter: grayscale(1);
}

.cart-warning-badge {
  position: fixed;
  top: 50px;
  right: 20px;
  background: linear-gradient(135deg, #ff4444, #cc0000);
  color: white;
  padding: 10px 20px;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 700;
  z-index: 9999;
  box-shadow: 0 4px 15px rgba(255,0,0,0.3);
  animation: slideIn 0.3s ease, pulse 2s infinite;
  display: none;
  max-width: 300px;
}

@keyframes slideIn {
  from { transform: translateX(100%); opacity: 0; }
  to { transform: translateX(0); opacity: 1; }
}

@keyframes pulse {
  0%, 100% { box-shadow: 0 4px 15px rgba(255,0,0,0.3); }
  50% { box-shadow: 0 4px 25px rgba(255,0,0,0.6); }
}

.cart-warning-badge .close-warning {
  cursor: pointer;
  float: right;
  margin-left: 10px;
  font-weight: 900;
  opacity: 0.8;
}

.cart-warning-badge .close-warning:hover { opacity: 1; }

/* Modal overlay for cart confirmation */
.confirm-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.7);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 10000;
}

.confirm-overlay.show {
  display: flex;
}

.confirm-box {
  background: linear-gradient(180deg, #3a3a3a, #2a2a2a);
  border: 2px solid #ff8800;
  border-radius: 8px;
  padding: 24px;
  width: 400px;
  max-width: 90vw;
  box-shadow: 0 8px 32px rgba(0,0,0,0.5);
}

.confirm-box h3 {
  color: #ff8800;
  margin-bottom: 12px;
  font-size: 16px;
}

.confirm-box p {
  color: #ccc;
  font-size: 13px;
  margin-bottom: 20px;
  line-height: 1.5;
}

.confirm-btns {
  display: flex;
  gap: 10px;
}

.confirm-btn {
  flex: 1;
  padding: 10px;
  border: none;
  border-radius: 5px;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  color: white;
  transition: filter 0.15s;
}
/* ══ LOGOUT MODAL ═══════════════════════════════════════════════ */
.logout-modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.7);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 10001;
}

.logout-modal-overlay.show {
  display: flex;
}

.logout-modal {
  background: #282828;
  border: 2px solid #ff8800;
  border-radius: 12px;
  padding: 30px;
  width: 400px;
  max-width: 90vw;
  box-shadow: 0 20px 60px rgba(0,0,0,0.7);
  text-align: center;
  cursor: grab;
  position: relative;
}

.logout-modal:active {
  cursor: grabbing;
}

.logout-modal .lm-icon {
  width: 70px;
  height: 70px;
  margin: 0 auto 20px;
  background: linear-gradient(135deg, #ff4444, #cc0000);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 35px;
  pointer-events: none;
}

.logout-modal h3 {
  color: #f0f0f0;
  font-size: 20px;
  font-weight: 800;
  margin-bottom: 10px;
  pointer-events: none;
}

.logout-modal p {
  color: #aaa;
  font-size: 13px;
  line-height: 1.6;
  margin-bottom: 25px;
  pointer-events: none;
}

.logout-modal p strong {
  color: #ffcc66;
}

.logout-modal .lm-btns {
  display: flex;
  gap: 10px;
}

.logout-modal .lm-btn {
  flex: 1;
  padding: 12px;
  border: none;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.logout-modal .lm-btn:hover {
  filter: brightness(1.1);
  transform: translateY(-1px);
}

.logout-modal .lm-btn.cancel {
  background: #444;
  color: #ddd;
}

.logout-modal .lm-btn.confirm {
  background: linear-gradient(135deg, #ff4444, #cc0000);
  color: white;
}
.confirm-btn:hover { filter: brightness(1.15); }

.confirm-btn.stay {
  background: linear-gradient(180deg, #ff9900, #cc6600);
}
/* Custom Success Modal */
.success-modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.7);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 10002;
}
.success-modal-overlay.show { display: flex; }
.modal-overlay#errModal {
  z-index: 99999 !important;
  background: rgba(0, 0, 0, 0.6) !important;
}
#errModal .err-modal {
  background: linear-gradient(180deg, #eee, #ddd);
  border: 2px solid #888;
  border-radius: 7px;
  width: 320px;
  box-shadow: 0 12px 40px rgba(0,0,0,0.6);
  overflow: hidden;
  z-index: 99999 !important;
  position: relative;
}
.success-modal-overlay {
  z-index: 10002;
}
.success-modal {
  background: #282828;
  border: 2px solid #00c853;
  border-radius: 12px;
  padding: 30px;
  width: 400px;
  max-width: 90vw;
  box-shadow: 0 20px 60px rgba(0,200,83,0.3);
  text-align: center;
  cursor: grab;
  position: relative;
  animation: successIn 0.3s ease;
}
.success-modal:active { cursor: grabbing; }

@keyframes successIn {
  from { opacity: 0; transform: scale(0.9) translateY(-20px); }
  to { opacity: 1; transform: scale(1) translateY(0); }
}

.success-modal .sm-icon {
  width: 80px;
  height: 80px;
  margin: 0 auto 20px;
  background: linear-gradient(135deg, #00c853, #009624);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 40px;
  animation: successPulse 2s ease-in-out infinite;
}

@keyframes successPulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(0,200,83,0.4); }
  50% { box-shadow: 0 0 0 15px rgba(0,200,83,0); }
}

.success-modal h3 {
  color: #f0f0f0;
  font-size: 22px;
  font-weight: 800;
  margin-bottom: 8px;
}

.success-modal .sm-subtitle {
  color: #aaa;
  font-size: 13px;
  margin-bottom: 20px;
}

.success-modal .sm-details {
  background: #1e1e1e;
  border: 1px solid #333;
  border-radius: 8px;
  padding: 15px;
  margin-bottom: 20px;
  text-align: left;
}

.success-modal .sm-row {
  display: flex;
  justify-content: space-between;
  padding: 6px 0;
  font-size: 13px;
  border-bottom: 1px solid #2a2a2a;
}
.success-modal .sm-row:last-child { border-bottom: none; }
.success-modal .sm-label { color: #999; }
.success-modal .sm-value { color: #f0f0f0; font-weight: 600; }
.success-modal .sm-value.green { color: #4dff88; font-weight: 800; font-size: 16px; }

.success-modal .sm-btn {
  width: 100%;
  padding: 12px;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, #00c853, #009624);
  color: white;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s;
}
.success-modal .sm-btn:hover {
  filter: brightness(1.1);
  transform: translateY(-1px);
}
.confirm-btn.void {
  background: linear-gradient(180deg, #cc0000, #990000);
}
/* QR Card responsive */
@media (max-width: 640px) {
  #qrCard > div {
    flex-direction: column !important;
  }
  #qrCard > div > div:first-child {
    border-right: none !important;
    border-bottom: 1px solid #eee !important;
    min-width: auto !important;
    padding: 12px !important;
  }
  #qrCard > div > div:first-child > div {
    width: 160px !important;
    height: 160px !important;
  }
  #qrCard > div > div:last-child {
    padding: 12px 14px !important;
    min-width: auto !important;
  }
  #qrLogoText { font-size: 18px !important; }
  #qrAccountName { font-size: 13px !important; }
  #qrAccountNumber { font-size: 12px !important; }
}
/* ══ PRINT RECEIPT — matches reprint.php exactly ═══════════════════ */
@media print {
  body * { visibility: hidden !important; }
  #receipt, #receipt * { visibility: visible !important; }

  /* Force Arial (matches reprint.php receipt body font) */
  #receipt, #receipt * {
    font-family: Arial, Helvetica, sans-serif !important;
    box-sizing: border-box;
  }

  #receipt {
    position: fixed !important;
    left: 50% !important;
    top: 0 !important;
    transform: translateX(-50%) !important;
    width: 58mm !important;
    max-width: 58mm !important;
    background: #fff !important;
    color: #000 !important;
    margin: 0 !important;
    padding: 0 !important;
    z-index: 99999 !important;
    display: flex !important;
    justify-content: center !important;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }

  /* The inner .receipt block: 48mm inside 58mm, centered */
  #receipt > .receipt,
  #receipt .receipt {
    width: 48mm !important;
    max-width: 48mm !important;
    padding: 1mm 0 !important;
    margin: 0 auto !important;
    font-size: 9px !important;
    font-weight: 600 !important;
    line-height: 1.35 !important;
    color: #000 !important;
  }

  /* Center block */
  #receipt .center {
    text-align: center !important;
  }

  /* Logo */
  #receipt img {
    display: block !important;
    margin: 0 auto 4px !important;
    max-width: 55% !important;
    max-height: 18mm !important;
    width: auto !important;
    height: auto !important;
  }

  /* Brand name */
  #receipt .brand {
    font-size: 13px !important;
    font-weight: 900 !important;
    letter-spacing: 0.3px !important;
    margin: 2px 0 0 !important;
    line-height: 1.2 !important;
    text-align: center !important;
  }

  /* Subtitle */
  #receipt .subtitle {
    font-size: 8px !important;
    font-weight: 700 !important;
    letter-spacing: 1.2px !important;
    text-transform: uppercase !important;
    margin-top: 1px !important;
    text-align: center !important;
  }

  /* Address / phone block */
  #receipt .meta {
    font-size: 9px !important;
    line-height: 1.4 !important;
    margin-top: 4px !important;
    text-align: center !important;
  }

  /* Dashed separator */
  #receipt hr {
    border: none !important;
    border-top: 1px dashed #000 !important;
    margin: 3px 0 !important;
    width: 100% !important;
  }

  /* Meta rows (Date / Time / Cashier) */
  #receipt .meta-row {
    display: flex !important;
    justify-content: space-between !important;
    font-size: 9px !important;
    font-weight: 700 !important;
    margin: 0 !important;
  }

  /* Item rows (product name + amount) */
  #receipt .item-row,
  #receipt #r-items > div {
    display: flex !important;
    justify-content: space-between !important;
    gap: 4px !important;
    font-size: 9px !important;
    font-weight: 500 !important;
    margin: 1px 0 !important;
    padding: 0 !important;
  }

  /* Totals block */
  #receipt .totals {
    font-size: 10px !important;
    font-weight: 700 !important;
  }

  #receipt .totals > div,
  #receipt .totals div {
    display: flex !important;
    justify-content: space-between !important;
    margin: 1px 0 !important;
    font-weight: 700 !important;
    font-size: 10px !important;
    text-align: left !important;
  }

  /* Grand total row */
  #receipt .totals .grand,
  #receipt .grand {
    font-weight: 900 !important;
    font-size: 12px !important;
    margin-top: 2px !important;
    padding-top: 2px !important;
    border-top: 1px dashed #000 !important;
    display: flex !important;
    justify-content: space-between !important;
  }

  /* Footer text */
  #receipt .footer {
    text-align: center !important;
    font-size: 9px !important;
    font-weight: 700 !important;
    margin-top: 4px !important;
  }

  /* Hide all other UI on print */
  .modal-overlay,
  .success-modal-overlay,
  .logout-modal-overlay,
  .confirm-overlay {
    display: none !important;
  }
}
/* Wallet modal overlay - prevent closing on outside click */
#walletModal {
  cursor: default !important;
}
#walletModal .pay-modal {
  cursor: default;
}
/* Visual indicator when hovering outside the modal */
#walletModal:hover .pay-modal {
  box-shadow: 0 12px 40px rgba(255,136,0,0.15);
}
/* Prevent Enter from submitting forms in modals */
.pay-modal input[type="number"],
.pay-modal input[type="text"],
.pay-modal select {
  -webkit-appearance: none;
  appearance: none;
}
.success-modal .sm-btn:focus {
  outline: 3px solid rgba(0,200,83,0.5);
  outline-offset: 2px;
}
.pm-btn.proceed .hint-key {
  background: rgba(0,0,0,0.25);
  border: 1px solid rgba(255,255,255,0.5);
  color: #fff;
  font-size: 9px;
  padding: 1px 5px;
  border-radius: 3px;
  vertical-align: middle;
}
/* ══════════════════════════════════════════════════════════════════════
   📱 MOBILE RESPONSIVENESS (Tablets & Large Phones)
   ══════════════════════════════════════════════════════════════════════ */
@media (max-width: 768px) {
    /* ── TOP BAR ── */
    .top-bar {
        padding: 0 6px;
        gap: 4px;
        height: 48px;
    }
    .logo-block {
        padding: 2px 8px;
        min-height: 32px;
    }
    .logo-block .logo-img {
        height: 40px;
        max-width: 80px;
    }
    .logo-block .brand { font-size: 11px; }
    .logo-block .sub { font-size: 8px; }
    .top-clock { font-size: 10px; margin-left: 8px; }
    
    /* Hide address text on mobile to save horizontal space */
    .top-bar > div[style*="margin-left:45px"] { display: none !important; }
    
    .top-icon-group { gap: 4px; }
    .top-icon, .menu-btn {
        width: 32px; height: 32px; font-size: 12px;
    }
    .top-icon img { width: 16px !important; height: 16px !important; }

    /* ── MAIN LAYOUT (Stack Vertically) ── */
    .main-wrap { 
        flex-direction: column !important; 
    }

    /* ── MENU PANEL (Products) - Placed at the TOP ── */
    .menu-panel { 
        order: 1 !important;
        flex: 1 !important; 
        min-height: 0 !important; 
    }
    .cat-tabs { padding: 0 4px; }
    .cat-tab { padding: 8px 12px; font-size: 11px; }
    .sub-bar { padding: 4px 6px; gap: 4px; }
    .search-input { font-size: 11px; padding: 5px 8px; }
    
    /* Menu Grid - Smaller items for mobile touch */
    .menu-grid {
        grid-template-columns: repeat(auto-fill, minmax(95px, 1fr));
        gap: 4px; padding: 4px;
    }
    .menu-item { height: 105px; }
    .menu-item-img { height: 45px; }
    .menu-item-info { padding: 3px 4px; }
    .menu-item-name { font-size: 9px; }
    .menu-item-price { font-size: 9px; }
    .menu-item-qty { font-size: 8px; }

    /* ── ORDER PANEL (Cart) - Placed at the BOTTOM ── */
    .order-panel {
        order: 2 !important; /* Forces cart to the bottom */
        width: 100% !important;
        max-height: 45vh !important; /* Gives a bit more room for the cart at the bottom */
        border-right: none !important;
        border-top: 2px solid #888 !important; /* Move border to top since it's at the bottom */
        border-bottom: none !important;
        flex-shrink: 0 !important;
        display: flex !important;
        flex-direction: column !important;
    }
    .order-type { padding: 6px; font-size: 12px; }
    .order-footer { padding: 8px; }
    .total-amount { font-size: 20px; }
    .pay-btns { gap: 4px; }
    .pay-btn { padding: 8px 2px; font-size: 11px; }
    .pay-btn .icon { font-size: 14px; }

    /* ── HIDE CUSTOM PRODUCT STRIP ON MOBILE ── */
    .custom-strip { display: none !important; }

    /* ── CUSTOMER BAR ── */
    .customer-bar { font-size: 10px; padding: 4px 8px; }

    /* ── STATUS BAR ── */
    .status-bar {
        height: 24px; font-size: 9px; padding: 2px 6px;
        gap: 8px; overflow-x: auto; white-space: nowrap;
    }
    .status-bar span { padding-right: 8px; }
    /* Hide less important keyboard hints on mobile */
    .status-bar span:nth-child(n+6) { display: none; }

    /* ── MODALS (Prevent horizontal overflow on phones) ── */
    .pay-modal, .success-modal, .logout-modal, .confirm-box, .err-modal {
        width: 95vw !important; max-width: 95vw !important; margin: 10px;
    }
    #walletModal .pay-modal { width: 98vw !important; max-width: 98vw !important; }

    /* QR Card responsive adjustments */
    #qrCard > div { flex-direction: column !important; }
    #qrCard > div > div:first-child {
        border-right: none !important; border-bottom: 1px solid #eee !important;
        min-width: auto !important; padding: 12px !important;
    }
    #qrCard > div > div:first-child > div { width: 140px !important; height: 140px !important; }
    #qrCard > div > div:last-child { padding: 12px !important; min-width: auto !important; }
    #qrLogoText { font-size: 18px !important; }
    #qrAccountName { font-size: 13px !important; }
    #qrAccountNumber { font-size: 12px !important; }

    /* Split payment QR adjustments */
    #splitQrContainer > div > div { flex-direction: column !important; }
    #splitQrContainer > div > div > div:first-child {
        border-right: none !important; border-bottom: 1px solid #eee !important; min-width: auto !important;
    }
    #splitQrContainer > div > div > div:first-child > div { width: 120px !important; height: 120px !important; }
}

/* ══════════════════════════════════════════════════════════════════════
   📱 EXTRA SMALL MOBILE (Small Phones < 480px)
   ══════════════════════════════════════════════════════════════════════ */
@media (max-width: 480px) {
    .top-bar { height: 44px; }
    .logo-block .brand { font-size: 10px; }
    .logo-block .sub { display: none; } /* Hide subtitle to save space */
    .top-clock { display: none; } /* Hide clock to save space */
    
    .menu-grid {
        grid-template-columns: repeat(auto-fill, minmax(80px, 1fr));
        gap: 3px;
    }
    .menu-item { height: 95px; }
    .menu-item-img { height: 40px; }
    .menu-item-name { font-size: 8px; }
    .menu-item-price { font-size: 8px; }
}
/* ══════════════════════════════════════════════════════════════════════
   📱 MOBILE CUSTOM PRODUCT MODAL STYLES
   ══════════════════════════════════════════════════════════════════════ */

/* Hide the mobile button on desktop */
.mobile-add-custom-btn {
    display: none;
}

@media (max-width: 768px) {
    /* Show the button and adjust sub-bar for mobile */
    .sub-bar {
        flex-wrap: wrap;
    }
    .search-input {
        flex: 1;
        min-width: 0; /* Prevents overflow */
    }
    .mobile-add-custom-btn {
        display: flex !important;
        align-items: center;
        gap: 4px;
        background: linear-gradient(180deg, #ff9900, #cc6600);
        color: white;
        border: none;
        border-radius: 4px;
        padding: 6px 10px;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .mobile-add-custom-btn:hover {
        filter: brightness(1.1);
    }

    /* Modal Box Styling for Mobile */
    .mobile-custom-modal-box {
        background: #2a2a2a;
        border: 2px solid #ff8800;
        border-radius: 8px;
        width: 95vw;
        max-width: 400px;
        color: #f0f0f0;
        box-shadow: 0 12px 40px rgba(0,0,0,0.8);
    }
    .mobile-custom-modal-box .modal-title-bar {
        background: linear-gradient(180deg, #ff9900, #ff6600);
        padding: 10px 14px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-radius: 6px 6px 0 0;
    }
    .mobile-custom-modal-box .modal-title-bar span {
        font-weight: 700;
        font-size: 13px;
        color: white;
    }
    .mobile-custom-modal-box .modal-body {
        padding: 16px;
    }
    .mobile-custom-modal-box .form-group {
        margin-bottom: 12px;
    }
    .mobile-custom-modal-box .form-group label {
        font-size: 11px;
        color: #ccc;
        font-weight: 600;
        margin-bottom: 4px;
        display: block;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .mobile-custom-modal-box .form-input {
        background: #444;
        border: 1.5px solid #666;
        color: #fff;
        border-radius: 4px;
        padding: 8px 10px;
        font-size: 13px;
        width: 100%;
        box-sizing: border-box;
    }
    .mobile-custom-modal-box .form-input:focus {
        outline: none;
        border-color: #ff8800;
        background: #555;
    }
    .mobile-custom-modal-box .form-row {
        display: flex;
        gap: 8px;
    }
    .mobile-custom-modal-box .form-row .form-group {
        flex: 1;
    }
    .mobile-custom-modal-box .btn-custom-add.mobile-full-width {
        width: 100%;
        padding: 12px;
        font-size: 14px;
        margin-top: 8px;
        border-radius: 6px;
    }
}
</style>
</head>
<body>
<!-- CONFIRMATION MODAL FOR NAVIGATION -->
<div class="confirm-overlay" id="navConfirmModal">
  <div class="confirm-box">
    <h3>⚠️ Cart Contains Items</h3>
    <p>Your cart has <strong id="navCartCount">0</strong> item(s). Navigating away will <strong style="color:#ff4444;">VOID</strong> these items.<br><br>
    What would you like to do?</p>
    <div class="confirm-btns">
      <button class="confirm-btn stay" onclick="cancelNavigation()">↩ Stay & Complete Order</button>
      <button class="confirm-btn void" onclick="confirmNavigation()">✕ Void & Continue</button>
    </div>
  </div>
</div>
<!-- TOP BAR -->
<div class="top-bar">
  <button class="menu-btn" id="menuBtn" onclick="toggleSidebar()">☰</button>
  <div class="logo-block">
    <?php if (!empty($logoPath) && file_exists($logoPath)): ?>
        <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo" class="logo-img">
    <?php endif; ?>
    <div class="logo-text">
        <span class="brand"><?= htmlspecialchars($businessName) ?></span>
        <span class="sub"><?= htmlspecialchars($businessSubtitle) ?></span>
    </div>
</div>
  <span class="top-clock" id="currentTime"></span>
  <div style="font-size:10px; margin-left:45px;"><?= htmlspecialchars($businessAddress) ?></div>
  <div class="top-spacer"></div>
  <div class="top-icon-group">
    <div class="top-icon" title="Home" onclick="location.href='home.php'">
  <img src="image/icons/POS.png" alt="Home" style="width: 20px; height: 20px; object-fit:contain;">
</div>
    <div class="top-icon" title="Records"    onclick="location.href='manage/transaction.php'"><img src="image/icons/mail-attachment.png" alt="Records" style="width: 20px; height: 20px; object-fit:contain;"></div>
    <div class="top-icon" title="Profile"    onclick="location.href='profile/prof.php'"><img src="image/icons/man.png" alt="Profile" style="width: 25px; height: 25px; object-fit:contain;"></div>
    <!-- <div class="top-icon" title="Upload to Cloud" onclick="location.href='manage/upload.php'">
  <!--  <img src="image/icons/upload.png" alt="Upload" style="width: 20px; height: 20px; object-fit:contain;">
 <!-- </div>
   <!-- <div class="top-icon" title="Bread Left" onclick="location.href='manage/remain.php'"><img src="image/icons/inventory.png" alt="Bread Left" style="width: 25px; height: 25px; object-fit:contain;"></div> -->
    <div class="top-icon" title="Login"      onclick="openDashLogin()"><img src="image/icons/login.png" alt="Login" style="width: 25px; height: 25px; object-fit:contain;"></div>
    <div class="top-icon" title="Logout" onclick="openLogoutModal()"><img src="image/icons/power.png" alt="Logout" style="width: 20px; height: 20px; object-fit:contain;"></div>
  </div>
</div>

<!-- SIDEBAR -->
<div class="sidebar" id="sidebar">
  <a href="manage/transaction.php"><img src="image/icons/mail-attachment.png" alt="Records" style="width: 20px; height: 20px; object-fit:contain;"> &nbsp;Manage Records</a>
  <a href="profile/prof.php"><img src="image/icons/man.png" alt="Profile" style="width: 25px; height: 25px; object-fit:contain;"> &nbsp;Manage Profile</a>
  <!-- <a href="manage/upload.php">
  <img src="image/icons/upload.png" alt="Upload" style="width: 20px; height: 20px; object-fit:contain;"> &nbsp;Upload to Cloud
</a>
  <!-- <a href="manage/remain.php"><img src="image/icons/inventory.png" alt="Bread Left" style="width: 25px; height: 25px; object-fit:contain;"> &nbsp;Record Bread Left</a> -->
 <a href="#" onclick="event.preventDefault(); openLogoutModal();"><img src="image/icons/power.png" alt="Logout" style="width: 20px; height: 20px; object-fit:contain;"> &nbsp;Logout</a>
</div>
<!-- MAIN WRAP -->
<div class="main-wrap">
  <!-- ──── LEFT: Order Panel ──── -->
  <div class="order-panel">
    <div class="order-type">---Purchase Details---</div>
    <div class="order-items" id="orderList">
      <div class="order-empty">No items added yet.</div>
    </div>
    <div class="order-footer">
      <div class="total-row">
        <span class="total-label">Items</span>
        <span class="total-count" id="itemCount">0</span>
      </div>
      <div class="total-row">
        <span class="total-label" style="font-size:13px;font-weight:700;">Total</span>
        <span class="total-amount"><?= $currencySymbol ?><span id="totalAmount">0.00</span></span>
      </div>
      <div class="cash-row">
        <label>Cash <?= $currencySymbol ?></label>
        <input type="number" class="cash-input" id="amountPaid"
               placeholder="0.00" oninput="autoCalcChange()">
      </div>
      <div class="change-row" id="changeRow">—</div>
      <div class="pay-btns">
        <?php if ($enableCash == '1'): ?>
       <button class="pay-btn cash" onclick="openPayModal('Cash')">
    <span class="icon">💵</span><span>Cash</span>
    <span class="hint-key" style="margin-top:2px;">Enter</span>
  </button>
        <?php endif; ?>
        <?php if ($enableEwallet == '1'): ?>
        <button class="pay-btn wallet" onclick="openWalletModal()">
    <span class="icon">📱</span><span>E-Wallet</span>
    <span class="hint-key" style="margin-top:2px;">F3</span>
  </button>
        <?php endif; ?>
        <button class="pay-btn more" onclick="openSplitModal()" style="background: linear-gradient(180deg, #4a90e2, #357abd);">
  <span class="icon">🔀</span><span>Split</span>
  <span class="hint-key" style="margin-top:2px;">F4</span>
</button>
        <button class="pay-btn more" onclick="promptClearCart()">
  <span class="icon">✕</span><span>Clear</span>
  <span class="hint-key" style="margin-top:2px;">F2</span>
</button>
      </div>
    </div>
  </div>

  <!-- ──── RIGHT: Menu Panel ──── -->
  <div class="menu-panel">
    <div class="cat-tabs" id="catTabs">
      <button class="cat-tab active" onclick="filterByCategory('ALL',this)">All</button>
      <?php foreach ($categories as $cat): ?>
        <button class="cat-tab"
                onclick="filterByCategory('<?= htmlspecialchars($cat, ENT_QUOTES) ?>',this)">
          <?= htmlspecialchars($cat) ?>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="sub-bar">
    <input type="text" class="search-input" id="searchInput"
    placeholder="🔍  Search by name or code…"
    oninput="filterProducts()" autofocus>
    <!-- Mobile Only: Add Custom Button -->
    <button class="mobile-add-custom-btn" onclick="openMobileCustomModal()">➕ Add Custom</button>
</div>
    <div class="menu-grid" id="menuGrid"></div>

   <!-- Custom product strip -->
<?php if ($enableCustomProduct == '1'): ?>
<div class="custom-strip">
    <div class="custom-strip-title"><?= htmlspecialchars($customProductLabel) ?></div>
    <div class="custom-row">
        <div style="display:flex;flex-direction:column;gap:2px;flex:2;min-width:100px;">
            <label style="font-size:9px;color:#fff;font-weight:600;text-transform:uppercase;letter-spacing:.8px;"><?= htmlspecialchars($customNameLabel) ?></label>
            <input type="text" class="custom-input ci-name" id="ciName"
                   placeholder="Enter product name…" oninput="onCustomNameInput()">
        </div>
        <?php if ($enableBreadType == '1'): ?>
        <div style="display:flex;flex-direction:column;gap:2px;flex:2;min-width:120px;">
            <label style="font-size:9px;color:#fff;font-weight:600;text-transform:uppercase;letter-spacing:.8px;"><?= htmlspecialchars($breadTypeLabel) ?></label>
            <select class="custom-input ci-type" id="ciType" onchange="ciPriceFromType()">
                <option value="" data-price="0">-- Select <?= htmlspecialchars($breadTypeLabel) ?> --</option>
                <?php foreach ($breads as $b): ?>
                    <option value="<?= htmlspecialchars($b['name']) ?>"
                            data-price="<?= htmlspecialchars($b['price']) ?>">
                        <?= htmlspecialchars($b['name']) ?> (<?= $currencySymbol ?><?= number_format($b['price'],2) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div style="display:flex;flex-direction:column;gap:2px;flex:1;min-width:70px;">
            <label style="font-size:9px;color:#fff;font-weight:600;text-transform:uppercase;letter-spacing:.8px;"><?= htmlspecialchars($priceLabel) ?> (<?= $currencySymbol ?>)</label>
            <input type="number" class="custom-input ci-price" id="ciPrice" placeholder="0.00" min="0" step="0.01">
        </div>
        <div style="display:flex;flex-direction:column;gap:2px;width:60px;">
            <label style="font-size:9px;color:#fff;font-weight:600;text-transform:uppercase;letter-spacing:.8px;"><?= htmlspecialchars($qtyLabel) ?></label>
            <input type="number" class="custom-input ci-qty" id="ciQty" placeholder="Qty" min="1" step="1" value="1">
        </div>
        <div style="display:flex;flex-direction:column;gap:2px;width:90px;">
            <label style="font-size:9px;color:#fff;font-weight:600;text-transform:uppercase;letter-spacing:.8px;"><?= htmlspecialchars($unitLabel) ?></label>
            <select class="custom-input ci-unit" id="ciUnit">
                <option value="pcs">Pieces</option>
                <option value="kg">Kilograms</option>
            </select>
        </div>
        <div style="display:flex;flex-direction:column;gap:2px;justify-content:flex-end;">
            <label style="font-size:9px;color:transparent;letter-spacing:.8px;">_</label>
            <button type="button" class="btn-custom-add" onclick="addCustomProduct()"><?= htmlspecialchars($addButtonLabel) ?></button>
        </div>
    </div>
</div>
<?php endif; ?>
    <div class="customer-bar">
      <span>Cashier: <span class="cashier-name" id="activeCashier"><?= $cashierName ?></span></span>
      <span><?= date('F j, Y') ?></span>
    </div>
  </div>
</div>

<!-- STATUS BAR -->
<div class="status-bar">
  <span>St4nger POS v1.0</span>
  <span>Terminal 1001</span>
  <span><?= date('F j, Y') ?></span>
  <span class="status-offline" id="connStatus">● OFFLINE</span>
  <span>Help <span class="hint-key">F1</span></span>
  <span>Pay: <span class="hint-key">Enter</span></span>
  <span>E-Wallet: <span class="hint-key">F3</span></span>
  <span>Split: <span class="hint-key">F4</span></span>  
  <span>Cancel: <span class="hint-key">F2</span></span>
  <span>Custom: <span class="hint-key">F8</span> focus · <span class="hint-key">F9</span> add</span>
  <span>Search Input: <span class="hint-key">F5</span></span>
  <span>Close: <span class="hint-key">ESC</span></span>
</div>

<!-- ══ HIDDEN RECEIPT (print only — mirrors reprint.php) ═════════════ -->
<div id="receipt" style="display:none;">
  <div class="receipt">
    <!-- Header -->
    <div class="center">
    <img src="image/logo.png" alt="Logo"
         style="display: block; margin: 0 auto 4px; max-width: 55%; max-height: 18mm; width: auto; height: auto;">
      <div class="brand"><?= htmlspecialchars($businessName) ?></div>
      <?php if (!empty($businessSubtitle)): ?>
        <div class="subtitle"><?= htmlspecialchars($businessSubtitle) ?></div>
      <?php endif; ?>
      <div class="meta">
        <?= htmlspecialchars($businessAddress) ?><br>
        <?= htmlspecialchars($businessPhone) ?>
      </div>
    </div>
    <hr>
    <!-- Transaction meta -->
    <div class="meta-row"><span>Date</span><span id="r-date"></span></div>
    <div class="meta-row"><span>Time</span><span id="r-time"></span></div>
    <div class="meta-row"><span>Cashier</span><span id="r-cashier"></span></div>
    <hr>
    <!-- Items -->
    <div id="r-items"></div>
    <hr>
    <!-- Totals -->
    <div class="totals">
      <div class="grand"><span>TOTAL</span><span><?= $currencySymbol ?><span id="r-total"></span></span></div>
      <div id="r-payment-line"></div>
      <div id="r-change-line" style="display:none;"><span>Change</span><span><?= $currencySymbol ?><span id="r-change"></span></span></div>
    </div>
    <hr>
    <!-- Footer -->
    <div class="footer">
      <?= htmlspecialchars($receiptFooter) ?>
    </div>
  </div>
</div>

<!-- ══ CASH PAYMENT MODAL ════════════════════════════════════════════ -->
<div class="modal-overlay" id="payModal">
  <div class="pay-modal">
    <div class="pay-modal-title">
      <span id="payModalTitle">PAYMENT</span>
      <button class="modal-x" onclick="closePayModal()">✕</button>
    </div>
    <div class="pay-modal-body">
  <div class="pm-summary" id="pmSummary"></div>
<div class="pm-row">
  <span class="pm-label">Cash <?= $currencySymbol ?></span>
  <input type="number" class="pm-input" id="pmCash" placeholder="Enter amount" oninput="pmCalcChange()">
</div>
  <div class="pm-change" id="pmChange">Change: <?= $currencySymbol ?>0.00</div>
  <div class="pm-btns">
    <button class="pm-btn cancel" onclick="closePayModal()">
  Cancel <span class="hint-key" style="margin-left:6px;">Esc</span>
</button>
    <button type="button" class="pm-btn proceed" onclick="processPayment()">
  ✓ Confirm Pay <span class="hint-key" style="margin-left:6px;">Enter</span>
</button>
  </div>
</div>
  </div>
</div>
<!-- ══ PAYMENT MODAL (HYBRID: Direct E-wallet / 2-Step Bank) ════════════════════════════════════════ -->
<div class="modal-overlay" id="walletModal">
  <div class="pay-modal" style="width: 600px; max-width: 95vw; max-height: 90vh;">
    <div class="pay-modal-title">
      <span id="walletModalTitle">SELECT PAYMENT METHOD</span>
      <button class="modal-x" onclick="closeWalletModal()">✕</button>
    </div>
    <div class="pay-modal-body" style="max-height: calc(90vh - 60px); overflow-y: auto; padding: 16px;">
      <div class="pm-summary" id="wmSummary"></div>
      
           <!-- Step 1: Payment Method (E-wallets direct, or Bank Transfer trigger) -->
      <div class="pm-row">
        <span class="pm-label">Payment Method</span>
        <select class="pm-input" id="wmProvider" onchange="handlePaymentSelection()" style="flex:1; font-weight:700;">
          <option value="">-- Select Payment Method --</option>
          <!-- Populated dynamically by JavaScript -->
        </select>
        <button type="button" id="btnShowQR" onclick="toggleQRCode()"
                style="padding:7px 12px;background:linear-gradient(180deg,#4a90e2,#357abd);
                       color:white;border:none;border-radius:4px;font-size:11px;
                       font-weight:600;cursor:pointer;white-space:nowrap;display:none;margin-left:6px;">
          📷 Show QR
        </button>
      </div>
      <!-- Step 2: Specific Bank (Hidden until "Bank Transfer" is chosen) -->
      <div class="pm-row" id="wmBankRow" style="display:none;">
        <span class="pm-label">Select Bank</span>
        <select class="pm-input" id="wmBankProvider" onchange="updateBankDetails()" style="flex:1; font-weight:700;">
          <option value="">-- Select Specific Bank --</option>
          <!-- Populated dynamically by JavaScript -->
        </select>
      </div>
      <!-- QR Card - HORIZONTAL LAYOUT -->
      <div id="qrContainer" style="display:none;margin:4px 0 12px;">
        <div id="qrCard" style="border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.2);width:100%;">
          <div style="display:flex;flex-direction:row;align-items:stretch;">
            <!-- Left: QR Code -->
            <div style="flex:0 0 auto;background:white;padding:16px;display:flex;flex-direction:column;align-items:center;justify-content:center;border-right:1px solid #eee;min-width:220px;">
              <div style="width:200px;height:200px;display:flex;align-items:center;justify-content:center;overflow:hidden;background:white;border-radius:10px;border:3px solid #eee;">
                <img id="qrImage" src="" alt="QR Code" style="width:100%;height:100%;object-fit:contain;display:none;">
                <div id="qrPlaceholder" style="text-align:center;padding:10px;">
                  <div style="font-size:46px;">📱</div>
                  <div style="font-size:10px;color:#aaa;margin-top:6px;line-height:1.5;">No QR configured<br>Upload in Settings</div>
                </div>
              </div>
              <div id="qrAmountLabel" style="margin-top:10px;font-size:20px;font-weight:900;color:#006600;"></div>
            </div>
            <!-- Right: Account Details -->
            <div style="flex:1;padding:16px 20px;background:#f8f8f8;display:flex;flex-direction:column;justify-content:center;min-width:160px;">
              <div style="font-size:11px;color:#888;text-transform:uppercase;letter-spacing:1px;font-weight:600;margin-bottom:4px;">📱 Scan to Pay</div>
              <div id="qrLogoText" style="font-size:22px;font-weight:900;color:#222;letter-spacing:0.5px;"></div>
              <div id="qrAccountName" style="font-size:15px;font-weight:700;color:#444;margin-top:4px;"></div>
              <div id="qrAccountNumber" style="font-size:14px;font-weight:600;color:#666;margin-top:3px;letter-spacing:0.5px;"></div>
              <div style="margin-top:8px;font-size:11px;color:#888;">Scan with <strong id="qrScanLabel" style="color:#222;">app</strong></div>
              <button type="button" onclick="toggleQRCode()" style="margin-top:10px;padding:5px 20px;background:linear-gradient(135deg,#666,#444);color:white;border:none;border-radius:4px;font-size:11px;font-weight:600;cursor:pointer;align-self:flex-start;transition:background 0.15s;">✕ Hide QR</button>
            </div>
          </div>
        </div>
      </div>

      <div class="pm-row">
        <span class="pm-label">Ref. No.</span>
        <input type="text" class="pm-input" id="wmRefNo" placeholder="Enter transaction reference" maxlength="50">
      </div>
      <div class="pm-row">
        <span class="pm-label">Amount <?= $currencySymbol ?></span>
        <input type="number" class="pm-input" id="wmAmount" placeholder="0.00" step="0.01" readonly>
      </div>
      <div class="pm-change" id="wmStatus">Awaiting confirmation</div>
      <div class="pm-btns">
        <button class="pm-btn cancel" onclick="closeWalletModal()">Cancel <span class="hint-key" style="margin-left:6px;">Esc</span></button>
        <button type="button" class="pm-btn proceed" onclick="processWalletPayment()">✓ Confirm <span class="hint-key" style="margin-left:6px;">Enter</span></button>
      </div>
      <div style="margin-top:10px;font-size:10px;color:#888;text-align:center;">
        💡 Ensure customer payment is completed before confirming.
      </div>
    </div>
  </div>
</div>
<!-- ══ SPLIT PAYMENT MODAL ════════════════════════════════════════════ -->
<div class="modal-overlay" id="splitModal">
  <div class="pay-modal" style="width: 550px; max-width: 95vw;">
    <div class="pay-modal-title" style="background: linear-gradient(180deg, #4a90e2, #357abd);">
      <span>🔀 SPLIT PAYMENT</span>
      <button class="modal-x" onclick="closeSplitModal()">✕</button>
    </div>
    <div class="pay-modal-body">
      <div class="pm-summary" id="splitSummary"></div>
      <!-- Step 1: Cash -->
      <div style="background:#f0f8ff; padding:12px; border-radius:6px; margin-bottom:12px; border:1px solid #cce5ff;">
        <div style="font-weight:700; font-size:12px; color:#0056b3; margin-bottom:8px;">💵 Step 1: Cash Payment</div>
        <div class="pm-row" style="margin-bottom:0;">
          <span class="pm-label">Amount</span>
          <input type="number" class="pm-input" id="splitCashAmount" placeholder="0.00" oninput="calcSplitRemaining()" style="font-weight:700; color:#0056b3;">
        </div>
      </div>
      <!-- Step 2: E-Wallet / Bank -->
      <div style="background:#fff8f0; padding:12px; border-radius:6px; margin-bottom:12px; border:1px solid #ffe5cc;">
        <div style="font-weight:700; font-size:12px; color:#cc5500; margin-bottom:8px;">📱 Step 2: E-Wallet / Bank (Remaining Balance)</div>
        <div class="pm-row" style="margin-bottom:4px;">
          <span class="pm-label">Method</span>
          <select class="pm-input" id="splitWalletProvider" onchange="handleSplitProviderChange()" style="font-weight:700; color:#cc5500;">
            <option value="">-- Select Provider --</option>
          </select>
          <button type="button" id="splitBtnShowQR" onclick="toggleSplitQR()"
                  style="padding:7px 12px;background:linear-gradient(180deg,#4a90e2,#357abd);
                         color:white;border:none;border-radius:4px;font-size:11px;
                         font-weight:600;cursor:pointer;white-space:nowrap;display:none;margin-left:6px;">
            📷 Show QR
          </button>
        </div>
        <div class="pm-row" id="splitRefRow" style="display:none; margin-bottom:4px;">
          <span class="pm-label">Ref. No.</span>
          <input type="text" class="pm-input" id="splitRefNo" placeholder="Transaction Reference" maxlength="50" oninput="validateSplitPayment()">
        </div>
        <!-- QR Card for Split Payment -->
        <div id="splitQrContainer" style="display:none; margin-top:8px;">
          <div style="border-radius:8px; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,0.1); width:100%; background:white;">
            <div style="display:flex; flex-direction:row; align-items:stretch;">
              <!-- Left: QR Code -->
              <div style="flex:0 0 auto; background:white; padding:12px; display:flex; flex-direction:column; align-items:center; justify-content:center; border-right:1px solid #eee; min-width:160px;">
                <div style="width:140px; height:140px; display:flex; align-items:center; justify-content:center; overflow:hidden; background:white; border-radius:6px; border:2px solid #eee;">
                  <img id="splitQrImage" src="" alt="QR Code" style="width:100%; height:100%; object-fit:contain; display:none;">
                  <div id="splitQrPlaceholder" style="text-align:center; padding:10px;">
                    <div style="font-size:32px;">📱</div>
                    <div style="font-size:9px; color:#aaa; margin-top:4px; line-height:1.4;">No QR configured</div>
                  </div>
                </div>
                <div id="splitQrAmountLabel" style="margin-top:8px; font-size:16px; font-weight:900; color:#006600;"></div>
              </div>
              <!-- Right: Account Details -->
              <div style="flex:1; padding:12px 16px; background:#f8f8f8; display:flex; flex-direction:column; justify-content:center; min-width:140px;">
                <div style="font-size:10px; color:#888; text-transform:uppercase; letter-spacing:1px; font-weight:600; margin-bottom:4px;">📱 Scan to Pay</div>
                <div id="splitQrLogoText" style="font-size:18px; font-weight:900; color:#222; letter-spacing:0.5px;"></div>
                <div id="splitQrAccountName" style="font-size:13px; font-weight:700; color:#444; margin-top:4px;"></div>
                <div id="splitQrAccountNumber" style="font-size:12px; font-weight:600; color:#666; margin-top:2px; letter-spacing:0.5px;"></div>
                <div style="margin-top:6px; font-size:10px; color:#888;">Scan with <strong id="splitQrScanLabel" style="color:#222;">app</strong></div>
                <button type="button" onclick="toggleSplitQR()" style="margin-top:8px; padding:4px 16px; background:linear-gradient(135deg,#666,#444); color:white; border:none; border-radius:4px; font-size:10px; font-weight:600; cursor:pointer; align-self:flex-start;">✕ Hide QR</button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <!-- Totals -->
      <div style="display:flex; justify-content:space-between; font-size:14px; font-weight:700; margin-bottom:12px; padding:10px; background:#2a2a2a; color:#fff; border-radius:6px;">
        <span>Total: <span id="splitTotalDisplay">0.00</span></span>
        <span style="color:#ffcc66;">Remaining: <span id="splitRemainingDisplay">0.00</span></span>
      </div>
      <div class="pm-btns">
        <button class="pm-btn cancel" onclick="closeSplitModal()">Cancel</button>
        <button type="button" class="pm-btn proceed" id="btnCompleteSplit" onclick="processSplitPayment()" disabled style="background: linear-gradient(180deg, #4a90e2, #357abd);">
          ✓ Complete Split Payment
        </button>
      </div>
    </div>
  </div>
</div>
<!-- ══ ERROR MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="errModal">
  <div class="err-modal">
    <div class="err-bar">
      <span>⚠️ NOTICE</span>
      <button class="modal-x" onclick="closeErr()">✕</button>
    </div>
    <div class="err-body">
      <div class="err-icon">✕</div>
      <span class="err-msg" id="errMsg">An error occurred.</span>
    </div>
    <div class="err-foot">
      <button class="ok-btn" onclick="closeErr()">OK</button>
    </div>
  </div>
</div>
<!-- ══ DASHBOARD LOGIN MODAL ══════════════════════════════════════════ -->
<div class="modal-overlay" id="dashModal">
  <div class="dash-modal">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
      <h2>🔑 Login</h2>
      <button onclick="closeDashLogin()" style="background:none;border:none;font-size:22px;cursor:pointer;color:#888;">✖</button>
    </div>
    <iframe id="dashIframe" src="" style="width:100%;height:600px;border:none;border-radius:6px;"></iframe>
  </div>
</div>
<!-- ══ HELP MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="helpModal">
  <div style="background:white;border-radius:10px;width:580px;max-width:95vw;max-height:85vh;overflow:hidden;box-shadow:0 16px 50px rgba(0,0,0,0.6);display:flex;flex-direction:column;">
    <div style="background:linear-gradient(180deg,#ff9900,#ff6600);padding:12px 16px;display:flex;justify-content:space-between;align-items:center;flex-shrink:0;">
      <span style="font-weight:800;font-size:15px;color:white;letter-spacing:1px;">📖 POS KEYBOARD SHORTCUTS & GUIDE</span>
      <button onclick="closeHelp()" style="background:#aa2200;color:white;border:none;border-radius:3px;width:24px;height:24px;font-size:14px;cursor:pointer;font-weight:700;">✕</button>
    </div>
    <div style="padding:18px;overflow-y:auto;color:#222;font-size:13px;">
      <div style="font-weight:800;font-size:12px;color:#ff6600;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;border-bottom:2px solid #ff6600;padding-bottom:4px;">⌨️ Keyboard Shortcuts</div>
      <table style="width:100%;border-collapse:collapse;margin-bottom:18px;">
        <thead><tr style="background:#f5f5f5;">
          <th style="padding:7px 10px;text-align:left;font-size:11px;color:#555;border-bottom:1px solid #ddd;">Key</th>
          <th style="padding:7px 10px;text-align:left;font-size:11px;color:#555;border-bottom:1px solid #ddd;">Action</th>
          <th style="padding:7px 10px;text-align:left;font-size:11px;color:#555;border-bottom:1px solid #ddd;">Description</th>
        </tr></thead>
        <tbody>
           <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">Esc</span></td><td style="padding:7px 10px;font-weight:600;">Close</td><td style="padding:7px 10px;color:#666;">Close modal</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">Enter</span></td><td style="padding:7px 10px;font-weight:600;">Cash Payment</td><td style="padding:7px 10px;color:#666;">Opens the cash payment modal</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;background:#fafafa;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F2</span></td><td style="padding:7px 10px;font-weight:600;">Clear / Cancel</td><td style="padding:7px 10px;color:#666;">Clears all items from the current order</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F3</span></td><td style="padding:7px 10px;font-weight:600;">E-Wallet Payment</td><td style="padding:7px 10px;color:#666;">Opens GCash / Maya / GrabPay payment modal</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F4</span></td><td style="padding:7px 10px;font-weight:600;">Split Payment</td><td style="padding:7px 10px;color:#666;">Opens the split payment modal</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;background:#fafafa;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F5</span></td><td style="padding:7px 10px;font-weight:600;">Focus Search</td><td style="padding:7px 10px;color:#666;">Jumps focus to the product search bar</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F8</span></td><td style="padding:7px 10px;font-weight:600;">Custom Product</td><td style="padding:7px 10px;color:#666;">Focuses the custom product name input</td></tr>
          <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F9</span></td><td style="padding:7px 10px;font-weight:600;">Add Custom Product</td><td style="padding:7px 10px;color:#666;">Adds the custom product currently filled in the strip</td></tr>
          <tr style="background:#fafafa;"><td style="padding:7px 10px;"><span style="background:#333;color:#1ffa02;font-family:monospace;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:700;">F1</span></td><td style="padding:7px 10px;font-weight:600;">Help</td><td style="padding:7px 10px;color:#666;">Opens this help guide</td></tr>
        </tbody>
      </table>
      <div style="font-weight:800;font-size:12px;color:#ff6600;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;border-bottom:2px solid #ff6600;padding-bottom:4px;">🛒 How to Process a Sale</div>
      <ol style="padding-left:18px;line-height:2;color:#444;margin-bottom:18px;">
        <li>Click a product from the menu grid to add it to the order panel.</li>
        <li>Adjust quantity directly in the order panel by editing the qty field.</li>
        <li>Enter the cash amount or press <strong>Enter</strong> to open payment.</li>
        <li>Confirm the payment — a receipt will print automatically.</li>
      </ol>
      <div style="font-weight:800;font-size:12px;color:#ff6600;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;border-bottom:2px solid #ff6600;padding-bottom:4px;">📱 E-Wallet Payment</div>
      <ul style="padding-left:18px;line-height:2;color:#444;margin-bottom:8px;">
        <li>Press <strong>F3</strong> or click <strong>E-Wallet</strong> to open the modal.</li>
        <li>Select the provider (GCash, Maya, GrabPay, etc.).</li>
        <li>Click <strong>Show QR</strong> and let the customer scan.</li>
        <li>Enter the <strong>Reference No.</strong> from the customer's receipt.</li>
        <li>Click <strong>Confirm</strong> to finalize.</li>
      </ul>
    </div>
    <div style="background:#f5f5f5;border-top:1px solid #ddd;padding:10px 16px;display:flex;justify-content:space-between;align-items:center;flex-shrink:0;font-size:11px;color:#888;">
      <span><?= htmlspecialchars($businessName) ?> POS v1.0</span>
      <button onclick="closeHelp()" style="background:linear-gradient(180deg,#ff9900,#cc6600);color:white;border:none;border-radius:4px;padding:6px 20px;font-size:12px;font-weight:700;cursor:pointer;">Close</button>
    </div>
  </div>
</div>
<!-- LOGOUT CONFIRMATION MODAL -->
<div class="logout-modal-overlay" id="logoutModal">
  <div class="logout-modal" id="logoutModalBox">
    <div class="lm-icon">🚪</div>
    <h3>Confirm Logout</h3>
    <p>Are you sure you want to logout from <strong><?= htmlspecialchars($businessName) ?></strong>?<br>
    You will need to login again to access the POS system.</p>
    <div class="lm-btns">
      <button class="lm-btn cancel" onclick="closeLogoutModal()">✕ Cancel</button>
      <button class="lm-btn confirm" onclick="confirmLogout()">🚪 Logout</button>
    </div>
  </div>
</div>
<!-- SUCCESS MODAL -->
<div class="success-modal-overlay" id="successModal">
  <div class="success-modal" id="successModalBox">
    <div class="sm-icon">✓</div>
    <h3 id="smTitle">Payment Successful!</h3>
    <p class="sm-subtitle" id="smSubtitle">Transaction completed successfully</p>
    <div class="sm-details">
      <div class="sm-row">
        <span class="sm-label">Transaction #</span>
        <span class="sm-value" id="smTxnId">—</span>
      </div>
      <div class="sm-row">
        <span class="sm-label">Payment Method</span>
        <span class="sm-value" id="smMethod">—</span>
      </div>
      <div class="sm-row">
        <span class="sm-label">Cashier</span>
        <span class="sm-value" id="smCashier">—</span>
      </div>
      <div class="sm-row" id="smRefRow" style="display:none;">
        <span class="sm-label">Reference No.</span>
        <span class="sm-value" id="smRef">—</span>
      </div>
      <div class="sm-row">
        <span class="sm-label">Total</span>
        <span class="sm-value green" id="smTotal">—</span>
      </div>
      <div class="sm-row" id="smPaidRow">
        <span class="sm-label">Paid</span>
        <span class="sm-value" id="smPaid">—</span>
      </div>
      <div class="sm-row" id="smChangeRow">
        <span class="sm-label">Change</span>
        <span class="sm-value" id="smChange">—</span>
      </div>
    </div>
    <button class="sm-btn" onclick="closeSuccessModal()">
  ✓ Done <span style="font-size:10px;opacity:0.7;margin-left:6px;">(Enter)</span>
</button>
  </div>
</div>
<!-- CLEAR CART CONFIRMATION MODAL -->
<div class="confirm-overlay" id="clearCartModal">
  <div class="confirm-box">
    <h3>⚠️ Clear Cart?</h3>
    <p>You are about to remove <strong id="clearCartCount">0</strong> item(s) from the current order.<br><br>
    This action <strong style="color:#ff4444;">cannot be undone</strong>. Continue?</p>
    <div class="confirm-btns">
      <button class="confirm-btn stay" onclick="cancelClearCart()">↩ Keep Items</button>
      <button class="confirm-btn void" onclick="confirmClearCart()">✕ Yes, Clear Cart</button>
    </div>
  </div>
</div>
<!-- ══ MOBILE CUSTOM PRODUCT MODAL ════════════════════════════════════════ -->
<div class="modal-overlay" id="mobileCustomModal" onclick="if(event.target===this)closeMobileCustomModal()">
    <div class="mobile-custom-modal-box">
        <div class="modal-title-bar">
            <span>➕ Add Custom Product</span>
            <button class="modal-x" onclick="closeMobileCustomModal()">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>Custom Name</label>
                <input type="text" class="form-input" id="m_ciName" placeholder="Enter product name…">
            </div>
            <?php if ($enableBreadType == '1'): ?>
            <div class="form-group">
                <label>Bread Type</label>
                <select class="form-input" id="m_ciType" onchange="m_ciPriceFromType()">
                    <option value="" data-price="0">-- Select Bread Type --</option>
                    <?php foreach ($breads as $b): ?>
                    <option value="<?= htmlspecialchars($b['name']) ?>" data-price="<?= htmlspecialchars($b['price']) ?>">
                        <?= htmlspecialchars($b['name']) ?> (<?= $currencySymbol ?><?= number_format($b['price'],2) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Price (<?= $currencySymbol ?>)</label>
                    <input type="number" class="form-input" id="m_ciPrice" placeholder="0.00" min="0" step="0.01">
                </div>
                <div class="form-group">
                    <label>Qty</label>
                    <input type="number" class="form-input" id="m_ciQty" placeholder="1" min="1" step="1" value="1">
                </div>
                <div class="form-group">
                    <label>Unit</label>
                    <select class="form-input" id="m_ciUnit">
                        <option value="pcs">Pieces</option>
                        <option value="kg">Kilograms</option>
                    </select>
                </div>
            </div>
            
            <button type="button" class="btn-custom-add mobile-full-width" onclick="addMobileCustomProduct()">Add to Cart 🛒</button>
        </div.>
    </div>
</div>
<!-- ══════════════════════════════════════════════════════════════════
     JAVASCRIPT
══════════════════════════════════════════════════════════════════════ -->
<script>
/* ── PHP constants passed to JS ───────────────────────────────────── */
const currencySymbol   = '<?= addslashes($currencySymbol) ?>';
const autoPrintReceipt = <?= $autoPrintReceipt ? 'true' : 'false' ?>;

/* ── Product data ─────────────────────────────────────────────────── */
const products = <?= json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

/* ── Cache ────────────────────────────────────────────────────────── */
const Cache = (() => {
  const _store = {
    products: null, categories: null, breads: null, productMap: null,
    transactions: [], lastPing: null, lastPingAt: 0
  };
  return {
    initProducts(arr) {
      _store.products = arr; _store.productMap = {};
      arr.forEach(p => { _store.productMap[p.id] = p; });
    },
    getProducts()              { return _store.products; },
    getProductById(id)         { return _store.productMap?.[id] ?? null; },
    updateProductStock(id, field, value) {
      const p = _store.productMap?.[id]; if (p) p[field] = value;
    },
    initCategories(arr)        { _store.categories = arr; },
    initBreads(arr)            { _store.breads = arr; },
    getBreads()                { return _store.breads; },
    pushTransaction(txn) {
      _store.transactions.unshift(txn);
      if (_store.transactions.length > 20) _store.transactions.pop();
    },
    setConnStatus(online) { _store.lastPing = online; _store.lastPingAt = Date.now(); },
    getConnStatus()  { return _store.lastPing; },
    getConnAge()     { return Date.now() - _store.lastPingAt; }
  };
})();

Cache.initProducts(products);
Cache.initCategories((() => {
  const cats = [];
  products.forEach(p => { const c = (p.category||'General').trim(); if(c && !cats.includes(c)) cats.push(c); });
  return cats;
})());

/* ── Clock ────────────────────────────────────────────────────────── */
function updateClock() {
  document.getElementById('currentTime').textContent =
    new Date().toLocaleString('en-US',{timeZone:'Asia/Manila',weekday:'short',year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true});
}
setInterval(updateClock,1000); updateClock();

/* ── Sidebar ──────────────────────────────────────────────────────── */
function toggleSidebar() {
  const sb = document.getElementById('sidebar');
  sb.style.display = sb.style.display==='flex' ? 'none' : 'flex';
  document.getElementById('menuBtn').textContent = sb.style.display==='flex' ? '✖' : '☰';
}

/* ── Modals ───────────────────────────────────────────────────────── */
function openDashLogin() {
  document.getElementById('dashIframe').src = 'login.php?redirect=dashboard.php&iframe=true';
  document.getElementById('dashModal').classList.add('show');
}
function closeDashLogin() {
  document.getElementById('dashModal').classList.remove('show');
  document.getElementById('dashIframe').src = '';
}
document.getElementById('dashModal').addEventListener('click',function(e){ if(e.target===this) closeDashLogin(); });
window.addEventListener('message',function(e){
  if(e.origin!==window.location.origin) return;
  if(e.data.action==='loginSuccess'){
    closeDashLogin();
    window.location.href = e.data.redirect+(e.data.redirect.includes('?')?'&':'?')+'loggedin=true';
  }
  if(e.data.action==='loginError'){
    Swal.fire({
      icon: 'error',
      title: 'Login Failed',
      text: e.data.message,
      confirmButtonColor: '#ff8800',
      background: '#1e2330',
      color: '#e8eaf0'
    });
  }
});

function showErr(msg) {
  // Close any open success modal
  if (document.getElementById('successModal').classList.contains('show')) {
    document.getElementById('successModal').classList.remove('show');
  }
  
  // Set error message
  document.getElementById('errMsg').textContent = msg;
  
  // Show error modal on top without closing payment modals
  document.getElementById('errModal').classList.add('show');
  
  // Reset processing flag when showing error
  isProcessingPayment = false;
}
function closeErr()   { document.getElementById('errModal').classList.remove('show'); }
function openHelp()   { document.getElementById('helpModal').classList.add('show'); }
function closeHelp()  { document.getElementById('helpModal').classList.remove('show'); }
document.getElementById('helpModal').addEventListener('click',function(e){ if(e.target===this) closeHelp(); });

/* ── State ────────────────────────────────────────────────────────── */
let checkout = [], currentCategory = 'ALL';
let isProcessingPayment = false;
/* ── Product grid ─────────────────────────────────────────────────── */
function renderGrid(list) {
    const grid  = document.getElementById('menuGrid');
    const items = list !== undefined ? list : getFiltered();
    grid.innerHTML = '';
    if (!items.length) { grid.innerHTML='<div class="no-items">No products found.</div>'; return; }
    items.forEach(p => {
        const out = (p.measurement_type==='kg'&&parseFloat(p.kg)<=0)||(p.measurement_type!=='kg'&&parseInt(p.pieces)<=0);
        const low = p.is_low_stock && !out;
        const isExpired = p.is_expired === true || p.is_expired === 1 || p.expired_count > 0;
        const qty = p.measurement_type==='kg' ? parseFloat(p.kg).toFixed(2)+' kg' : parseInt(p.pieces)+' pcs';
        const el  = document.createElement('div');
        
        // Add 'out' class if out of stock OR expired
        el.className = 'menu-item'+(out || isExpired ?' out':'')+(low?' low-s':'');
        el.innerHTML = `
            ${low?'<span class="low-badge">Low</span>':''}
            ${isExpired?'<span class="low-badge" style="background:#cc0000;">EXPIRED</span>':''}
            <div class="menu-item-img" style="background-image:url('${p.image_path}')" onerror="this.style.backgroundImage='url(image/sje.png)'"></div>
            <div class="menu-item-info">
                <div class="menu-item-name">${p.name}</div>
                <div class="menu-item-price">${currencySymbol}${parseFloat(p.price).toFixed(2)}</div>
                <div class="menu-item-qty ${out?'out-label':low?'low':''}">${isExpired?'EXPIRED':(out?'OUT OF STOCK':qty)}</div>
            </div>
            ${(out || isExpired)?'<div class="out-overlay"><span>'+(isExpired?'EXPIRED':'OUT')+'</span></div>':''}`;
            
        // ONLY allow adding to cart if it's NOT out of stock AND NOT expired
        if (!out && !isExpired) {
            el.onclick = () => addToCart(p);
        }
        grid.appendChild(el);
    });
}

function getFiltered() {
  const q = (document.getElementById('searchInput').value||'').trim().toLowerCase();
  return Cache.getProducts().filter(p => {
    const cm = currentCategory==='ALL' || (p.category||'').trim()===currentCategory;
    const nm = !q || p.name.toLowerCase().includes(q) || p.code.toLowerCase().includes(q) || (p.brand&&p.brand.toLowerCase().includes(q));
    return cm && nm;
  });
}

function filterByCategory(cat,btn) {
  currentCategory = cat;
  document.querySelectorAll('.cat-tab').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('searchInput').value = '';
  renderGrid();
}
function filterProducts() { renderGrid(); }

/* ── Cart ─────────────────────────────────────────────────────────── */
function addToCart(p) {
  const ex = checkout.find(i => i.id===p.id);
  if (ex) { ex.qty++; }
  else checkout.push({ id:p.id, name:p.name, price:parseFloat(p.price), qty:1, measurement_type:p.measurement_type, unit:p.measurement_type==='kg'?'kg':'pcs' });
  const src = Cache.getProductById(p.id);
  if (src) {
    if (src.measurement_type==='kg') Cache.updateProductStock(p.id,'kg',parseFloat((src.kg-1).toFixed(2)));
    else Cache.updateProductStock(p.id,'pieces',src.pieces-1);
  }
  renderOrderPanel(); renderGrid();
}

function renderOrderPanel() {
  const ol = document.getElementById('orderList');
  if (!checkout.length) {
    ol.innerHTML = '<div class="order-empty">No items added yet. 🛒</div>';
    document.getElementById('itemCount').textContent = '0';
    document.getElementById('totalAmount').textContent = '0.00';
    document.getElementById('changeRow').textContent = '—';
    document.getElementById('changeRow').className = 'change-row';
    return;
  }
  ol.innerHTML = '';
  checkout.forEach((item,idx) => {
    const row  = document.createElement('div');
    row.className = 'order-item';
    const isKg = item.measurement_type==='kg';
    row.innerHTML = `
      <input type="number" class="qty-input" value="${item.qty}" min="${isKg?'0.01':'1'}" step="${isKg?'0.01':'1'}"
             style="width:48px;padding:2px 4px;background:#fff9;border:1.5px solid #aaa;border-radius:4px;font-size:12px;font-weight:700;color:#111;text-align:center;"
             onclick="event.stopPropagation()" onchange="updateItemQty(${idx},this.value)" onkeydown="if(event.key==='Enter')this.blur();">
      <span class="name" title="${item.name}">${item.name}</span>
      <span style="font-size:10px;color:#888;flex-shrink:0;">${isKg?'kg':'pcs'}</span>
      <span class="price">${currencySymbol}${(item.price*item.qty).toFixed(2)}</span>
      <span class="del" onclick="removeItem(event,${idx})">✕</span>`;
    row.onclick = () => { document.querySelectorAll('.order-item').forEach(r=>r.classList.remove('selected')); row.classList.add('selected'); };
    ol.appendChild(row);
  });
  const total = checkout.reduce((s,i)=>s+i.price*i.qty,0);
  document.getElementById('itemCount').textContent = checkout.length;
  document.getElementById('totalAmount').textContent = total.toFixed(2);
  autoCalcChange();
}

function removeItem(e,idx) {
  e.stopPropagation();
  const item = checkout[idx], src = Cache.getProductById(item.id);
  if (src) {
    if (src.measurement_type==='kg') Cache.updateProductStock(item.id,'kg',parseFloat((src.kg+item.qty).toFixed(2)));
    else Cache.updateProductStock(item.id,'pieces',src.pieces+item.qty);
  }
  checkout.splice(idx,1); renderOrderPanel(); renderGrid();
}

function clearCheckout(isPaid = false) {
  if (!isPaid) {
    checkout.forEach(item => {
      const src = Cache.getProductById(item.id);
      if (src) {
        if (src.measurement_type==='kg') Cache.updateProductStock(item.id,'kg',parseFloat((src.kg+item.qty).toFixed(2)));
        else Cache.updateProductStock(item.id,'pieces',src.pieces+item.qty);
      }
    });
  }
  checkout = [];
  document.getElementById('amountPaid').value = '';
  // Make sure BOTH of these are here:
  renderOrderPanel(); 
  renderGrid();
  // Reset protection state
  warningDismissed = false;
  updateCartProtection(); 
}

function autoCalcChange() {
  const paid  = parseFloat(document.getElementById('amountPaid').value)||0;
  const total = checkout.reduce((s,i)=>s+i.price*i.qty,0);
  const row   = document.getElementById('changeRow');
  if (!paid) { row.textContent='—'; row.className='change-row'; return; }
  if (paid>=total) { row.textContent='Change: '+currencySymbol+(paid-total).toFixed(2); row.className='change-row'; }
  else             { row.textContent='Short: '+currencySymbol+(total-paid).toFixed(2);  row.className='change-row short'; }
}

function updateItemQty(idx,newVal) {
  const item   = checkout[idx];
  const isKg   = item.measurement_type==='kg';
  const parsed = isKg ? parseFloat(newVal) : parseInt(newVal);
  if (isNaN(parsed)||parsed<=0) { showErr('Quantity must be greater than zero.'); renderOrderPanel(); return; }
  const src = Cache.getProductById(item.id);
  if (src && !item.custom) {
    const diff = parsed-item.qty;
    if (isKg) {
      if (diff>0&&diff>src.kg) { showErr(`Only ${(src.kg+item.qty).toFixed(2)} kg available for "${item.name}".`); renderOrderPanel(); return; }
      Cache.updateProductStock(item.id,'kg',parseFloat((src.kg-diff).toFixed(2)));
    } else {
      if (diff>0&&diff>src.pieces) { showErr(`Only ${src.pieces+item.qty} pcs available for "${item.name}".`); renderOrderPanel(); return; }
      Cache.updateProductStock(item.id,'pieces',src.pieces-diff);
    }
  }
  item.qty = isKg ? parseFloat(parsed.toFixed(2)) : parsed;
  renderOrderPanel(); renderGrid();
}
// ── Handle Enter key in payment modals ───────────────────────────
document.addEventListener('keydown', function(e) {
  // Only handle Enter key
  if (e.key !== 'Enter') return;
  const payModal = document.getElementById('payModal');
  const walletModal = document.getElementById('walletModal');
  const activeElement = document.activeElement;
  // ── CASH PAYMENT MODAL ──
  if (payModal && payModal.classList.contains('show')) {
    e.preventDefault();
    e.stopPropagation();
    // If focus is on the cash input OR confirm button, process payment
    if (activeElement && (activeElement.id === 'pmCash' || 
        (activeElement.classList && activeElement.classList.contains('pm-btn') && 
         activeElement.classList.contains('proceed')))) {
      processPayment();
      return;
    }
  }
  // ── WALLET PAYMENT MODAL ──
  if (walletModal && walletModal.classList.contains('show')) {
    e.preventDefault();
    e.stopPropagation();
    // If focus is on reference number input, just blur it (don't submit)
    if (activeElement && activeElement.id === 'wmRefNo') {
      activeElement.blur();
      return;
    }
    // If focus is on confirm button OR if user presses Enter while in the modal
    if (activeElement && 
        ((activeElement.classList && activeElement.classList.contains('pm-btn') && 
          activeElement.classList.contains('proceed')) ||
         activeElement.closest('#walletModal'))) {
      processWalletPayment();
      return;
    }
  }
});
/* ── Cash payment modal ───────────────────────────────────────────── */
function openPayModal(method) {
  if (!checkout.length) return showErr('Please add items to the order first.🛒');
  const total = checkout.reduce((s,i)=>s+i.price*i.qty,0);
  document.getElementById('payModalTitle').textContent = (method||'CASH')+' PAYMENT';
  document.getElementById('pmSummary').innerHTML =
    checkout.map(i=>`<div class="pm-summary-row"><span>${i.qty}× ${i.name}</span><span>${currencySymbol}${(i.price*i.qty).toFixed(2)}</span></div>`).join('')+
    `<div class="pm-summary-row total"><span>TOTAL</span><span>${currencySymbol}${total.toFixed(2)}</span></div>`;
  document.getElementById('pmCash').value = '';
  document.getElementById('pmChange').textContent = 'Change: '+currencySymbol+'0.00';
  document.getElementById('pmChange').className = 'pm-change';
  document.getElementById('payModal').classList.add('show');
  
  // Focus and select the cash input
  setTimeout(()=>{
    const cashInput = document.getElementById('pmCash');
    cashInput.focus();
    cashInput.select();
  }, 100);
}
function closePayModal() { 
  document.getElementById('payModal').classList.remove('show');
  isProcessingPayment = false; // Reset flag when closing
}
function pmCalcChange() {
  const paid  = parseFloat(document.getElementById('pmCash').value)||0;
  const total = checkout.reduce((s,i)=>s+i.price*i.qty,0);
  const el    = document.getElementById('pmChange');
  if (paid>=total) { el.textContent='Change: '+currencySymbol+(paid-total).toFixed(2); el.className='pm-change'; }
  else             { el.textContent='Short by: '+currencySymbol+(total-paid).toFixed(2); el.className='pm-change short'; }
}

// ── E-wallet modal ─────────────────────────────────────────────────
function openWalletModal() {
   resetWalletModal();
  if (!checkout.length) return showErr('Please add items to the order first.');
  const total = checkout.reduce((s,i)=>s+i.price*i.qty,0);
  document.getElementById('wmSummary').innerHTML =
    checkout.map(i=>`<div class="pm-summary-row"><span>${i.qty}× ${i.name}</span><span>${currencySymbol}${(i.price*i.qty).toFixed(2)}</span></div>`).join('')+
    `<div class="pm-summary-row total"><span>TOTAL</span><span>${currencySymbol}${total.toFixed(2)}</span></div>`;
  document.getElementById('wmProvider').value = '';
  document.getElementById('wmRefNo').value    = '';
  document.getElementById('wmAmount').value   = total.toFixed(2);
  document.getElementById('wmStatus').textContent = 'Awaiting confirmation';
  document.getElementById('wmStatus').className   = 'pm-change';
  document.getElementById('qrContainer').style.display = 'none';
  document.getElementById('btnShowQR').style.display   = 'none';
  document.getElementById('btnShowQR').innerHTML       = '📷 Show QR';
  document.getElementById('walletModal').classList.add('show');
  setTimeout(()=>document.getElementById('wmProvider').focus(),100);
}

function closeWalletModal() {
  document.getElementById('walletModal').classList.remove('show');
  document.getElementById('qrContainer').style.display = 'none';
  document.getElementById('btnShowQR').innerHTML = '📷 Show QR';
  document.getElementById('btnShowQR').style.display = 'none';
  isProcessingPayment = false; // Reset flag when closing
}

// Prevent closing when clicking outside the modal
document.getElementById('walletModal').addEventListener('click', function(e) {
  // If clicking on the overlay background (not the modal content)
  if (e.target === this) {
    // Prevent default behavior and stop propagation
    e.preventDefault();
    e.stopPropagation();
    const modal = this.querySelector('.pay-modal');
    if (modal) {
      modal.style.transition = 'transform 0.1s ease, box-shadow 0.15s ease';
      modal.style.transform = 'scale(0.98)';
      modal.style.boxShadow = '0 0 0 2px #ff8800, 0 12px 40px rgba(0,0,0,0.6)';
      setTimeout(() => {
        modal.style.transform = 'scale(1)';
        modal.style.boxShadow = '0 12px 40px rgba(0,0,0,0.6)';
      }, 200);
    }
    return false;
  }
}, true); // Use capture phase to ensure it runs first
const providerColors = {
  GCash:   '#0070e0',
  Maya:    '#008f4c',
  GrabPay: '#00b14f',
  Other:   '#888888'
};

function updateWalletHints() {
  const provider = document.getElementById('wmProvider').value;
  const qrBtn    = document.getElementById('btnShowQR');
  const qrBox    = document.getElementById('qrContainer');
  const status   = document.getElementById('wmStatus');
  const hints    = { GCash:'Check GCash app for transaction status', Maya:'Verify in Maya app before confirming', GrabPay:'Ensure GrabPay shows "Success"', Other:'Keep proof of payment for verification' };
  status.textContent = hints[provider] || 'Awaiting confirmation';
  status.className   = 'pm-change';
  if (provider) {
    const color = providerColors[provider] || '#555555';
    qrBtn.style.display    = 'inline-flex';
    qrBtn.style.alignItems = 'center';
    qrBtn.style.gap        = '4px';
    qrBtn.style.background = `linear-gradient(180deg,${color}cc,${color})`;
    if (qrBox.style.display!=='none') buildQRCard();
  } else {
    qrBtn.style.display = 'none';
    qrBox.style.display = 'none';
  }
}

function buildQRCard() {
  const sel           = document.getElementById('wmProvider');
  const opt           = sel.options[sel.selectedIndex];
  const provider      = sel.value;
  const qrPath        = opt.dataset.qr            || '';
  const accountName   = opt.dataset.accountName   || '';
  const accountNumber = opt.dataset.accountNumber || '';
  const displayName   = opt.dataset.name          || provider;
  const total         = document.getElementById('wmAmount').value;
  const color         = providerColors[provider]   || '#555555';
  
  // Set the text elements (the header is hidden, we use the right panel instead)
  document.getElementById('qrLogoText').textContent        = displayName;
  document.getElementById('qrAccountName').textContent     = accountName;
  document.getElementById('qrAccountNumber').textContent   = accountNumber;
  document.getElementById('qrScanLabel').textContent       = displayName;
  document.getElementById('qrAmountLabel').textContent     = total ? currencySymbol+parseFloat(total).toFixed(2) : '';
  
  // Set QR image
  const imgEl = document.getElementById('qrImage');
  const phEl  = document.getElementById('qrPlaceholder');
  if (qrPath) {
    imgEl.src = qrPath; 
    imgEl.style.display='block'; 
    phEl.style.display='none';
    imgEl.onerror = function(){ 
      this.style.display='none'; 
      phEl.style.display='block'; 
    };
  } else { 
    imgEl.style.display='none'; 
    phEl.style.display='block'; 
  }
}
function toggleQRCode() {
  const qrBox = document.getElementById('qrContainer');
  const qrBtn = document.getElementById('btnShowQR');
  if (qrBox.style.display!=='none') { qrBox.style.display='none'; qrBtn.innerHTML='📷 Show QR'; return; }
  if (!document.getElementById('wmProvider').value) return;
  buildQRCard();
  qrBox.style.display = 'block';
  qrBtn.innerHTML     = '✕ Hide QR';
}

/* ══════════════════════════════════════════════════════════════════
   RECEIPT HELPER  — called by both processPayment & processWalletPayment
══════════════════════════════════════════════════════════════════ */
function _fillReceiptCommon(date, time, cashier, itemsData, total) {
  // Format the date from YYYY-MM-DD to "Month DD, YYYY"
  const dateObj = new Date(date + 'T00:00:00');
  const formattedDate = dateObj.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
  // Format the time from 24-hour to 12-hour with AM/PM
  const timeObj = new Date(`1970-01-01T${time}`);
  const formattedTime = timeObj.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
  document.getElementById('r-date').textContent    = formattedDate;
  document.getElementById('r-time').textContent    = formattedTime;
  document.getElementById('r-cashier').textContent = cashier;
  document.getElementById('r-total').textContent   = total.toFixed(2);
  document.getElementById('r-items').innerHTML = itemsData
    .map(i => `
      <div style="display:flex; justify-content:space-between; gap:4px; margin:2px 0;">
        <span>${i.name} <span style="font-weight:400;">x${i.qty}${i.unit === 'kg' ? 'kg' : ''}</span></span>
        <span>${currencySymbol}${i.total}</span>
      </div>
    `)
    .join('');
}
let isPrinting = false;
/* ─── Custom Print Function ─────────────────────────────────────── */
function printReceipt() {
  if (isPrinting) return;
  isPrinting = true;
  const paperWidth     = <?= (float)$receiptWidth ?>;
  const printableWidth = <?= (float)$receiptPrintable ?>;
  const fontSize       = <?= (float)$receiptFontSize ?>;
  const receiptElement = document.getElementById('receipt');
  const popupPxW = Math.round(paperWidth * 3.78);
  const printWindow = window.open('', '_blank', `width=${popupPxW},height=600`);
  if (!printWindow) {
    isPrinting = false;
    window.print();
    return;
  }
  printWindow.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <title>Receipt</title>
      <style>
        /* ── PRINT STYLES (Copied exactly from reprint.php) ── */
        @page { 
          size: ${paperWidth}mm auto; 
          margin: 0; 
        }
<<<<<<< HEAD
        
=======
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        html, body { 
          width: ${paperWidth}mm; 
          margin: 0; 
          padding: 0; 
          background: #fff; 
          font-family: Arial, Helvetica, sans-serif; 
        }
        
        body {
          font-size: ${fontSize}px;
          line-height: 1.35;
          color: #000;
        }

        /* The wrapper to stretch and center */
        #receipt-wrapper {
          width: 90%; /* Forces the right edge into the printable area */
          display: flex;
          justify-content: center;
        }

        #receipt-print {
          width: ${printableWidth}mm;
          max-width: ${printableWidth}mm;
          margin: 1mm 0 1mm 0; 
          padding: 0;
        }

        /* ── INNER STYLES (Matching reprint.php) ── */
        .center { text-align: center; }
        
        .brand { 
          font-size: ${fontSize + 3}px; 
<<<<<<< HEAD
          font-weight: 800; 
=======
          font-weight: 900; 
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
          text-align: center; 
          margin: 2px 0 0;
          line-height: 1.2;
        }
        
        .subtitle { 
          font-size: ${Math.max(8, fontSize - 1)}px; 
          font-weight: 700; 
          text-align: center; 
          text-transform: uppercase;
          letter-spacing: 1.2px;
          margin-top: 1px;
        }
<<<<<<< HEAD
        
=======
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        .meta { 
          font-size: ${Math.max(8, fontSize - 1)}px; 
          text-align: center; 
          margin-top: 4px; 
<<<<<<< HEAD
          font-weight: 680; /* BOLD ADDRESS & CONTACT */
          line-height: 1.4;
        }
        
=======
          font-weight: 700; /* BOLD ADDRESS & CONTACT */
          line-height: 1.4;
        }
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        .meta-row { 
          display: flex; 
          justify-content: space-between; 
          font-size: ${fontSize}px; 
<<<<<<< HEAD
          font-weight: 680;
          margin: 0;
        }
        
=======
          font-weight: 700;
          margin: 0;
        }
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        #r-items > div {
          display: flex;
          justify-content: space-between;
          gap: 4px;
          font-size: ${fontSize}px;
          margin: 2px 0;
          font-weight: 700; /* BOLD ITEMS & PRICES */
        }
<<<<<<< HEAD
        
        .totals { 
          font-size: ${fontSize}px; 
          font-weight: 6700; 
        }
        
=======
        .totals { 
          font-size: ${fontSize}px; 
          font-weight: 700; 
        }
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        .totals div { 
          display: flex; 
          justify-content: space-between; 
          margin: 1px 0; 
<<<<<<< HEAD
          font-weight: 670; 
        }
        
        .totals .grand { 
          font-weight: 700; 
=======
          font-weight: 700; 
        }
        .totals .grand { 
          font-weight: 900; 
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
          font-size: ${fontSize + 2}px; 
          margin-top: 2px; 
          padding-top: 2px;
          border-top: 1px dashed #000;
        }
<<<<<<< HEAD
        
=======
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        .footer { 
          font-size: ${Math.max(8, fontSize - 1)}px; 
          text-align: center; 
          margin-top: 4px; 
<<<<<<< HEAD
          font-weight: 680;
        }
        
=======
          font-weight: 700;
        }
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        hr { 
          border: none; 
          border-top: 1px dashed #000; 
          margin: 3px 0; 
        }
<<<<<<< HEAD
        
=======
>>>>>>> d8f4bd136766f83226264814f02f02b425298da1
        img { 
          max-width: 55%; 
          height: auto; 
          max-height: 18mm; 
          display: block; 
          margin: 0 auto 4px; 
        }
      </style>
    </head>
    <body>
      <div id="receipt-wrapper">
        <div id="receipt-print">${receiptElement.innerHTML}</div>
      </div>
    </body>
    </html>
  `);
  printWindow.document.close();
  printWindow.onload = function () {
    setTimeout(() => {
      printWindow.print();
      setTimeout(() => { printWindow.close(); isPrinting = false; }, 500);
    }, 100);
  };
}
/* ══════════════════════════════════════════════════════════════════
   CASH PAYMENT
══════════════════════════════════════════════════════════════════ */
async function processPayment() {
  if (isProcessingPayment) return; // Prevent double execution
  isProcessingPayment = true;
  
  const cashier = document.getElementById('activeCashier').textContent.trim();
  if (!cashier || cashier === 'Not logged in') {
    isProcessingPayment = false; // Reset flag
    return showErr('Please log in before processing payment.');
  }
  if (!checkout.length) {
    isProcessingPayment = false; // Reset flag
    return showErr('Cart is empty.');
  }

  const total = checkout.reduce((s, i) => s + i.price * i.qty, 0);
  const paid = parseFloat(document.getElementById('pmCash').value) || 0;
  if (paid < total) {
    isProcessingPayment = false; // Reset flag
    return showErr('Insufficient payment. Please enter the correct amount.');
  }

  const change = paid - total;
 const now = new Date();
// ── Manila-local date & time (NOT UTC) ──────────────────────────────
const _manilaDate = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Manila' }));
const _yy = _manilaDate.getFullYear();
const _mm = String(_manilaDate.getMonth() + 1).padStart(2, '0');
const _dd = String(_manilaDate.getDate()).padStart(2, '0');
const _hh = String(_manilaDate.getHours()).padStart(2, '0');
const _mi = String(_manilaDate.getMinutes()).padStart(2, '0');
const _ss = String(_manilaDate.getSeconds()).padStart(2, '0');
const date = `${_yy}-${_mm}-${_dd}`;   // "YYYY-MM-DD" Manila
const time = `${_hh}:${_mi}:${_ss}`;   // "HH:MM:SS"   Manila

  const itemsData = checkout.map(item => ({
    id: item.id,
    name: item.name,
    qty: item.qty,
    price: item.price,
    measurement_type: item.measurement_type,
    unit: item.unit,
    total: (item.price * item.qty).toFixed(2)
  }));

  try {
    const res = await fetch('record/transaction.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        items: itemsData,
        total: total.toFixed(2),
        paid: paid.toFixed(2),
        change: change.toFixed(2),
        cashier,
        payment_method: 'Cash',
        reference_no: ''
      })
    });
    const data = await res.json();
    if (!res.ok || data.status !== 'success') {
      throw new Error(data.message || 'Transaction failed.');
    }

    // Close payment modal first
    closePayModal();

    /* Fill receipt */
    _fillReceiptCommon(date, time, cashier, itemsData, total);
    document.getElementById('r-payment-line').innerHTML = `Cash: ${currencySymbol}${paid.toFixed(2)}`;
    document.getElementById('r-change-line').style.display = '';
    document.getElementById('r-change').textContent = change.toFixed(2);

    // Print receipt using custom function
    if (autoPrintReceipt) {
      await new Promise(r => setTimeout(r, 100));
      printReceipt();
    }

    // Clear cart and cache AFTER printing
    Cache.pushTransaction({
      id: data.transaction_id || Date.now(),
      date,
      time,
      cashier,
      items: itemsData,
      total: total.toFixed(2),
      paid: paid.toFixed(2),
      change: change.toFixed(2),
      method: 'Cash'
    });
    clearCheckout(true);

    // NOW show success modal AFTER printing is done
    await new Promise(r => setTimeout(r, 300)); // Delay for print window
    openSuccessModal({
      title: 'Payment Successful! 💵',
      subtitle: 'Cash payment completed successfully',
      txnId: data.transaction_id || 'N/A',
      method: '💵 Cash',
      cashier: cashier,
      total: total.toFixed(2),
      paid: paid.toFixed(2),
      change: change.toFixed(2)
    });
    
    // Reset flag after successful payment
    isProcessingPayment = false;
    
  } catch (err) {
    // Reset flag on error
    isProcessingPayment = false;
    showErr(err.message || 'Payment failed. Please try again.');
  }
}

/* ══════════════════════════════════════════════════════════════════
   E-WALLET / BANK PAYMENT (HYBRID LOGIC)
══════════════════════════════════════════════════════════════════ */
async function processWalletPayment() {
  if (isProcessingPayment) return;
  isProcessingPayment = true;
  
  const cashier = document.getElementById('activeCashier').textContent.trim();
  if (!cashier || cashier === 'Not logged in') {
    isProcessingPayment = false; // Reset flag
    return showErr('Please log in before processing payment.');
  }
  if (!checkout.length) {
    isProcessingPayment = false; // Reset flag
    return showErr('Cart is empty.');
  }

  // HYBRID LOGIC: Check if Bank Transfer was selected in the main dropdown
  const mainSel = document.getElementById('wmProvider');
  let provider = mainSel.value;
  let selectedOpt = mainSel.options[mainSel.selectedIndex];
  
  // If the user selected the "Bank Transfer" trigger, get the actual bank from the second dropdown
  if (provider === 'Bank Transfer') {
      const bankSel = document.getElementById('wmBankProvider');
      provider = bankSel.value;
      selectedOpt = bankSel.options[bankSel.selectedIndex];
  }

  // Get the category name (E-wallet or Bank Transfer) for receipts/modals
  const categoryName = selectedOpt.dataset.category || (mainSel.value === 'Bank Transfer' ? 'Bank Transfer' : 'E-wallet');
  const providerName = provider; // The actual provider name (e.g., "GCash", "BPI")
  
  const refNo = document.getElementById('wmRefNo').value.trim();
  const total = checkout.reduce((s, i) => s + i.price * i.qty, 0);

  if (!provider || provider === 'Bank Transfer') {
    isProcessingPayment = false; // Reset flag
    return showErr('Please select a specific payment provider.');
  }
  if (!refNo) {
    isProcessingPayment = false; // Reset flag
    return showErr('Please enter the transaction reference number.');
  }
  if (refNo.length < 5) {
    isProcessingPayment = false; // Reset flag
    return showErr('Reference number seems too short. Please verify.');
  }
const now = new Date();
// ── Manila-local date & time (NOT UTC) ──────────────────────────────
const _manilaDate = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Manila' }));
const _yy = _manilaDate.getFullYear();
const _mm = String(_manilaDate.getMonth() + 1).padStart(2, '0');
const _dd = String(_manilaDate.getDate()).padStart(2, '0');
const _hh = String(_manilaDate.getHours()).padStart(2, '0');
const _mi = String(_manilaDate.getMinutes()).padStart(2, '0');
const _ss = String(_manilaDate.getSeconds()).padStart(2, '0');
const date = `${_yy}-${_mm}-${_dd}`;   // "YYYY-MM-DD" Manila
const time = `${_hh}:${_mi}:${_ss}`;   // "HH:MM:SS"   Manila
  const itemsData = checkout.map(item => ({
    id: item.id,
    name: item.name,
    qty: item.qty,
    price: item.price,
    measurement_type: item.measurement_type,
    unit: item.unit,
    total: (item.price * item.qty).toFixed(2)
  }));

  try {
    const res = await fetch('record/transaction.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        items: itemsData,
        total: total.toFixed(2),
        paid: total.toFixed(2),
        change: '0.00',
        cashier,
        payment_method: 'wallet', // Kept as 'wallet' for backend compatibility
        wallet_provider: providerName,
        wallet_ref: refNo
      })
    });
    const data = await res.json();
    if (!res.ok || data.status !== 'success') {
      throw new Error(data.message || 'Transaction failed.');
    }

    // Close wallet modal first
    closeWalletModal();

    /* Fill receipt */
    _fillReceiptCommon(date, time, cashier, itemsData, total);
    // Shows e.g., "BPI (Bank Transfer): ₱500.00 <br> Ref: 12345"
    document.getElementById('r-payment-line').innerHTML =
      `${providerName} (${categoryName}): ${currencySymbol}${total.toFixed(2)}<br>Ref: ${refNo}`;
    document.getElementById('r-change-line').style.display = 'none';

    // Print receipt using custom function
    if (autoPrintReceipt) {
      await new Promise(r => setTimeout(r, 100));
      printReceipt();
    }

    // Clear cart and cache AFTER printing
    Cache.pushTransaction({
      id: data.transaction_id || Date.now(),
      date,
      time,
      cashier,
      items: itemsData,
      total: total.toFixed(2),
      paid: total.toFixed(2),
      change: '0.00',
      method: providerName,
      ref: refNo
    });
    clearCheckout(true);

    // Dynamic success modal content based on category
    const isBank = categoryName.toLowerCase().includes('bank');
    const successIcon = isBank ? '🏦' : '📱';
    const successType = isBank ? 'Bank Transfer' : 'E-wallet';

    // NOW show success modal AFTER printing is done
    await new Promise(r => setTimeout(r, 300)); // Delay for print window
    openSuccessModal({
      title: `${providerName} Payment Confirmed! ${successIcon}`,
      subtitle: `${successType} payment completed successfully`,
      txnId: data.transaction_id || 'N/A',
      method: `${providerName} ${successIcon}`,
      cashier: cashier,
      ref: refNo,
      total: total.toFixed(2)
    });
    
    // Reset flag after successful payment
    isProcessingPayment = false;
    
  } catch (err) {
    // Reset flag on error
    isProcessingPayment = false;
    showErr(err.message || 'Payment failed. Please try again.');
  }
}
/* ── Custom product ───────────────────────────────────────────────── */
function ciPriceFromType() {
  const sel = document.getElementById('ciType');
  if (!sel) return;
  const priceEl = document.getElementById('ciPrice');
  const unitEl = document.getElementById('ciUnit');
  const qtyEl = document.getElementById('ciQty');
  const nameEl = document.getElementById('ciName');
  const chosen = sel.value;
  if (chosen) {
    priceEl.value=sel.options[sel.selectedIndex].getAttribute('data-price')||'';
    priceEl.readOnly=true; priceEl.style.background='#2a2a2a'; priceEl.style.color='#888';
    unitEl.value='pcs'; unitEl.disabled=true; unitEl.style.opacity='0.5';
    qtyEl.step='1'; qtyEl.setAttribute('min','1');
    nameEl.disabled=true; nameEl.style.opacity='0.5'; nameEl.value='';
  } else {
    priceEl.readOnly=false; priceEl.style.background=''; priceEl.style.color='';
    unitEl.disabled=false; unitEl.style.opacity='';
    nameEl.disabled=false; nameEl.style.opacity='';
    qtyEl.step='1';
  }
}

function onCustomNameInput() {
  const nameEl = document.getElementById('ciName');
  if (!nameEl) return;
  const typeEl = document.getElementById('ciType'); // May be null if hidden
  const priceEl = document.getElementById('ciPrice');
  const unitEl = document.getElementById('ciUnit');
  
  if (nameEl.value.trim()) {
    if (typeEl) { // Only if Bread Type exists
      typeEl.value = '';
      typeEl.disabled = true;
      typeEl.style.opacity = '0.5';
    }
    priceEl.readOnly = false;
    priceEl.style.background = '';
    priceEl.style.color = '';
    unitEl.disabled = false;
    unitEl.style.opacity = '';
  } else {
    if (typeEl) { // Only if Bread Type exists
      typeEl.disabled = false;
      typeEl.style.opacity = '';
    }
  }
}

const ciUnitEl = document.getElementById('ciUnit');
if (ciUnitEl) {
  ciUnitEl.addEventListener('change', function() {
    const qtyEl = document.getElementById('ciQty');
    const typeEl = document.getElementById('ciType'); // May be null
    
    if (this.value === 'kg') {
      qtyEl.step = '0.01';
      qtyEl.setAttribute('min', '0.01');
      qtyEl.oninput = null;
      qtyEl.value = '';
      if (typeEl) { // Only if Bread Type exists
        typeEl.value = '';
        typeEl.disabled = true;
        typeEl.style.opacity = '0.5';
      }
      const priceEl = document.getElementById('ciPrice');
      priceEl.readOnly = false;
      priceEl.style.background = '';
      priceEl.style.color = '';
    } else {
      qtyEl.step = '1';
      qtyEl.setAttribute('min', '1');
      qtyEl.value = '1';
      qtyEl.oninput = function() { this.value = this.value.replace(/[^0-9]/g, ''); };
      const nameEl = document.getElementById('ciName');
      if (!nameEl.value.trim() && typeEl) { // Only if Bread Type exists
        typeEl.disabled = false;
        typeEl.style.opacity = '';
      }
    }
  });
}

function addCustomProduct() {
  const nameEl = document.getElementById('ciName');
  const typeEl = document.getElementById('ciType'); // May be null if hidden
  const priceEl = document.getElementById('ciPrice');
  const qtyEl = document.getElementById('ciQty');
  const unitEl = document.getElementById('ciUnit');
  
  if (!nameEl || !priceEl || !qtyEl || !unitEl) return;
  
  const name = nameEl.value.trim();
  const type = typeEl ? typeEl.value : ''; // Handle null typeEl
  const price = parseFloat(priceEl.value);
  const unit = unitEl.value;
  const qty = (unit === 'kg') ? parseFloat(qtyEl.value) : parseInt(qtyEl.value);
  
  if (!name && !type) return showErr('Please enter a custom product name or select a bread type.');
  if (isNaN(price) || price <= 0) return showErr('Please enter a valid price greater than zero.');
  if (isNaN(qty) || qty <= 0) return showErr('Please enter a valid quantity greater than zero.');
  
  const label = name ? (type ? `${name} (${type})` : name) : type;
  
  checkout.push({ 
    id: 'custom-' + Date.now(), 
    name: label, 
    price: price, 
    qty: qty, 
    measurement_type: unit, 
    unit: unit, 
    custom: true 
  });
  
  // Reset form
  nameEl.value = '';
  nameEl.disabled = false;
  nameEl.style.opacity = '';
  if (typeEl) {
    typeEl.value = '';
    typeEl.disabled = false;
    typeEl.style.opacity = '';
  }
  priceEl.value = '';
  priceEl.readOnly = false;
  priceEl.style.background = '';
  priceEl.style.color = '';
  qtyEl.value = '1';
  qtyEl.step = '1';
  qtyEl.oninput = function() { this.value = this.value.replace(/[^0-9]/g, ''); };
  unitEl.value = 'pcs';
  unitEl.disabled = false;
  unitEl.style.opacity = '';
  
  renderOrderPanel();
}

/* ── Connectivity ─────────────────────────────────────────────────── */
function checkConn() {
  const el = document.getElementById('connStatus');
  if (Cache.getConnAge()<10000&&Cache.getConnStatus()!==null) {
    el.textContent=Cache.getConnStatus()?'● ONLINE':'● OFFLINE';
    el.className  =Cache.getConnStatus()?'status-online':'status-offline'; return;
  }
  el.textContent='● CHECKING'; el.className=''; el.style.color='#ffcc66';
  fetch('record/ping.php',{cache:'no-store'})
    .then(async r=>{
      const data=await r.json().catch(()=>({}));
      const online=r.ok&&data.status==='ok';
      Cache.setConnStatus(online);
      el.textContent=online?'● ONLINE':'● OFFLINE';
      el.className  =online?'status-online':'status-offline';
      el.style.color='';
      if (online&&data.time) el.title=`Last ping: ${data.time}`;
    })
    .catch(()=>{ Cache.setConnStatus(false); el.textContent='● OFFLINE'; el.className='status-offline'; el.style.color=''; });
}
setInterval(checkConn,15000); checkConn();

/* ── Keyboard shortcuts ───────────────────────────────────────────── */
document.addEventListener('keydown',function(e){
  const typing = ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName);
  
  /* ── ESC: close whichever modal is open (priority order: top-most first) ── */
  if (e.key === 'Escape') {
    e.preventDefault();
    if (document.getElementById('mobileCustomModal').classList.contains('show')) { closeMobileCustomModal(); return; }
    if (document.getElementById('clearCartModal').classList.contains('show')) { cancelClearCart();   return; }
    if (document.getElementById('helpModal').classList.contains('show'))   { closeHelp();        return; }
    if (document.getElementById('payModal').classList.contains('show')) { closePayModal(); return; }
    if (document.getElementById('errModal').classList.contains('show'))    { closeErr();          return; }
    if (document.getElementById('walletModal').classList.contains('show')) { closeWalletModal();  return; }
    if (document.getElementById('dashModal').classList.contains('show'))   { closeDashLogin();    return; }
    if (document.getElementById('splitModal').classList.contains('show')) { closeSplitModal(); return; }
    return;
  }
  
  if ((e.key === 'Enter' || e.keyCode === 13) && document.getElementById('clearCartModal').classList.contains('show')) {
    e.preventDefault();
    e.stopPropagation();
    confirmClearCart();
    return;
  }
  
  // ── GLOBAL SHORTCUTS (Work even if typing in an input field) ──
  if (e.key==='F1'||e.keyCode===112){ e.preventDefault(); openHelp(); return; }
  if (e.key==='F2'||e.keyCode===113){ e.preventDefault(); promptClearCart(); return; } // FIX: Moved above typing check
  if (e.key==='F3'||e.keyCode===114){ e.preventDefault(); openWalletModal(); return; } // FIX: Moved above typing check
  if (e.key==='F4'||e.keyCode===115){ e.preventDefault(); openSplitModal(); return; }  // FIX: Moved above typing check
  if (e.key==='F5'||e.keyCode===116){ e.preventDefault(); const s=document.getElementById('searchInput'); s.focus(); s.select(); return; }
  
  // F8 & F9: Context-aware (Opens desktop strip OR mobile modal)
  if (e.key==='F8'||e.keyCode===119){
    e.preventDefault();
    const ciName = document.getElementById('ciName');
    const mCiName = document.getElementById('m_ciName');
    if (ciName && window.getComputedStyle(ciName.closest('.custom-strip')).display !== 'none') {
      ciName.focus();
    } else if (mCiName) {
      openMobileCustomModal(); // Fallback for mobile
    }
    return;
  }
  
  if (e.key === 'F9' || e.keyCode === 121) {
    e.preventDefault();
    const ciName = document.getElementById('ciName');
    const mCiName = document.getElementById('m_ciName');
    if (ciName && window.getComputedStyle(ciName.closest('.custom-strip')).display !== 'none') {
      addCustomProduct();
    } else if (mCiName && document.getElementById('mobileCustomModal').classList.contains('show')) {
      addMobileCustomProduct(); // Fallback for mobile
    }
    return;
  }
  // ── TYPING-RESTRICTED SHORTCUTS (Only work if NOT focused on an input) ──
  if (typing) return; 
  
  if (e.key==='Enter'||e.keyCode===13){ e.preventDefault(); openPayModal('Cash'); return; }
});
document.getElementById('searchInput').addEventListener('keypress',function(e){
  if (e.key==='Enter') {
    const q=this.value.trim().toLowerCase();
    const p=Cache.getProducts().find(x=>x.code.toLowerCase()===q||x.name.toLowerCase()===q);
    if (p){ addToCart(p); this.value=''; renderGrid(); }
  }
});
/* ── CART PROTECTION SYSTEM ──────────────────────────────────────── */
let pendingNavigation = null;
let warningDismissed = false;

function hasCartItems() {
  return checkout.length > 0;
}

function updateCartProtection() {
  const hasItems = hasCartItems();
  const topIcons = document.querySelectorAll('.top-icon');
  const sidebarLinks = document.querySelectorAll('.sidebar a');
  const menuBtn = document.getElementById('menuBtn');
  
  // Toggle disabled state on navigation elements
  topIcons.forEach(icon => {
  if (hasItems) {
    icon.classList.add('disabled');
    // Save original only once
    if (!icon.dataset.originalTitle) {
      icon.dataset.originalTitle = icon.title || '';
    }
    icon.title = 'Complete or void your order first';
  } else {
    icon.classList.remove('disabled');
    if (icon.dataset.originalTitle !== undefined) {
      icon.title = icon.dataset.originalTitle;
    }
  }
});
  
  sidebarLinks.forEach(link => {
    if (hasItems) {
      link.classList.add('disabled');
      link.setAttribute('data-original-href', link.getAttribute('href'));
      link.removeAttribute('href');
    } else {
      link.classList.remove('disabled');
      const origHref = link.getAttribute('data-original-href');
      if (origHref) link.setAttribute('href', origHref);
    }
  });
  
  if (menuBtn) {
    if (hasItems) {
      menuBtn.classList.add('disabled');
      menuBtn.title = 'Complete or void your order first';
    } else {
      menuBtn.classList.remove('disabled');
      menuBtn.title = '';
    }
  }
  
  // Show/hide warning badge
  const badge = document.getElementById('cartWarning');
  if (badge) {
    if (hasItems && !warningDismissed) {
      badge.style.display = 'block';
      // Auto-hide after 10 seconds
      clearTimeout(window._warningTimer);
      window._warningTimer = setTimeout(() => {
        badge.style.display = 'none';
        warningDismissed = true;
      }, 10000);
    } else if (!hasItems) {
      badge.style.display = 'none';
      warningDismissed = false;
    }
  }
  
  // Update status bar hint
  const connStatus = document.getElementById('connStatus');
  if (connStatus && hasItems) {
    if (!document.getElementById('cartStatusHint')) {
      const hint = document.createElement('span');
      hint.id = 'cartStatusHint';
      hint.style.color = '#ff8800';
      hint.style.fontWeight = '700';
      hint.innerHTML = '⚠️ Cart Active — Complete or Void First';
      connStatus.parentNode.insertBefore(hint, connStatus.nextSibling);
    }
  } else {
    const hint = document.getElementById('cartStatusHint');
    if (hint) hint.remove();
  }
}

function dismissWarning() {
  warningDismissed = true;
  const badge = document.getElementById('cartWarning');
  if (badge) badge.style.display = 'none';
  clearTimeout(window._warningTimer);
}

// Handle clicks on disabled elements
document.addEventListener('click', function(e) {
  // Check if clicked element or its parent is a disabled nav element
  let target = e.target;
  while (target) {
    if (target.classList.contains('disabled') && 
        (target.classList.contains('top-icon') || 
         target.classList.contains('menu-btn') ||
         target.tagName === 'A')) {
      e.preventDefault();
      e.stopPropagation();
      if (hasCartItems()) {
        showNavConfirmation(target);
      }
      return;
    }
    target = target.parentElement;
  }
});

function showNavConfirmation(clickedElement) {
  const modal = document.getElementById('navConfirmModal');
  document.getElementById('navCartCount').textContent = checkout.length;
  
  // Store the intended navigation
  if (clickedElement.tagName === 'A') {
    pendingNavigation = clickedElement.getAttribute('data-original-href') || 
                       clickedElement.getAttribute('href');
  } else {
    const onclick = clickedElement.getAttribute('onclick');
    pendingNavigation = onclick;
  }
  
  modal.classList.add('show');
}

function cancelNavigation() {
  document.getElementById('navConfirmModal').classList.remove('show');
  pendingNavigation = null;
  // Re-show warning if it was dismissed
  warningDismissed = false;
  updateCartProtection();
}

function confirmNavigation() {
  document.getElementById('navConfirmModal').classList.remove('show');
  
  // Void the cart
  clearCheckout();
  
  // Execute the pending navigation after a brief delay
  setTimeout(() => {
    if (pendingNavigation) {
      if (pendingNavigation.includes('location.href') || 
          pendingNavigation.includes('onclick')) {
        // Execute the onclick function
        const func = new Function(pendingNavigation);
        func();
      } else if (pendingNavigation.startsWith('http') || 
                 pendingNavigation.startsWith('/') || 
                 pendingNavigation.includes('.php')) {
        window.location.href = pendingNavigation;
      }
    }
    pendingNavigation = null;
  }, 100);
}

// Intercept sidebar link clicks
document.getElementById('sidebar').addEventListener('click', function(e) {
  const link = e.target.closest('a');
  if (link && hasCartItems() && link.classList.contains('disabled')) {
    e.preventDefault();
    showNavConfirmation(link);
  }
});

// Intercept browser navigation attempts
window.addEventListener('beforeunload', function(e) {
  if (hasCartItems()) {
    e.preventDefault();
    e.returnValue = 'You have items in your cart. Are you sure you want to leave?';
    return e.returnValue;
  }
});

// Override the existing renderOrderPanel to include protection updates
const originalRenderOrderPanel = renderOrderPanel;
renderOrderPanel = function() {
  originalRenderOrderPanel();
  updateCartProtection();
};

// Initialize on load
document.addEventListener('DOMContentLoaded', function() {
  const ciTypeEl = document.getElementById('ciType');
  if (ciTypeEl) {
    Cache.initBreads((() => {
      const opts = ciTypeEl.options ?? [];
      const arr = [];
      for(let i=1; i<opts.length; i++) {
        arr.push({ 
          name: opts[i].value, 
          price: parseFloat(opts[i].getAttribute('data-price')) || 0 
        });
      }
      return arr;
    })());
    ciPriceFromType();
  } else {
    Cache.initBreads([]);
  }
  
  renderGrid();
  renderOrderPanel();
});
/* ─── Logout Modal ─────────────────────────────────────────────── */
function openLogoutModal() {
  document.getElementById('logoutModal').classList.add('show');
}

function closeLogoutModal() {
  document.getElementById('logoutModal').classList.remove('show');
  // Reset position
  const modalBox = document.getElementById('logoutModalBox');
  if (modalBox) {
    modalBox.style.position = '';
    modalBox.style.left = '';
    modalBox.style.top = '';
    modalBox.style.margin = '';
  }
}

function confirmLogout() {
  window.location.href = 'logout.php';
}

// Close logout modal when clicking outside
document.getElementById('logoutModal').addEventListener('click', function(e) {
  if (e.target === this) {
    closeLogoutModal();
  }
});

// Close logout modal with Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape' && document.getElementById('logoutModal').classList.contains('show')) {
    closeLogoutModal();
  }
});

// Drag functionality for logout modal
(function() {
  const modalBox = document.getElementById('logoutModalBox');
  
  if (!modalBox) return;
  
  let isDragging = false;
  let startX, startY, initialX, initialY;
  
  modalBox.addEventListener('mousedown', function(e) {
    // Don't initiate drag if clicking on a button
    if (e.target.closest('button')) return;
    
    isDragging = true;
    
    const rect = modalBox.getBoundingClientRect();
    startX = e.clientX;
    startY = e.clientY;
    initialX = rect.left;
    initialY = rect.top;
    
    if (!modalBox.style.position || modalBox.style.position === 'relative') {
      modalBox.style.position = 'fixed';
      modalBox.style.left = initialX + 'px';
      modalBox.style.top = initialY + 'px';
      modalBox.style.margin = '0';
    }
    
    modalBox.style.cursor = 'grabbing';
    e.preventDefault();
  });
  
  document.addEventListener('mousemove', function(e) {
    if (!isDragging) return;
    
    const deltaX = e.clientX - startX;
    const deltaY = e.clientY - startY;
    
    modalBox.style.left = (initialX + deltaX) + 'px';
    modalBox.style.top = (initialY + deltaY) + 'px';
  });
  
  document.addEventListener('mouseup', function() {
    if (isDragging) {
      isDragging = false;
      modalBox.style.cursor = 'grab';
    }
  });
})();
/* ── Init ─────────────────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded',function(){
  // Only initialize breads and custom product if the elements exist
  const ciTypeEl = document.getElementById('ciType');
  if (ciTypeEl) {
    Cache.initBreads((() => {
      const opts = ciTypeEl.options ?? [];
      const arr = [];
      for(let i=1;i<opts.length;i++) arr.push({ name:opts[i].value, price:parseFloat(opts[i].getAttribute('data-price'))||0 });
      return arr;
    })());
    ciPriceFromType();
  } else {
    Cache.initBreads([]);
  }
  
  renderGrid();
  renderOrderPanel();
});
/* ─── Success Modal ─────────────────────────────────────────────── */
function openSuccessModal(data) {
   if (document.getElementById('errModal').classList.contains('show')) {
    document.getElementById('errModal').classList.remove('show');
  }
  document.getElementById('smTitle').textContent = data.title || 'Payment Successful!';
  document.getElementById('smSubtitle').textContent = data.subtitle || 'Transaction completed successfully';
  document.getElementById('smTxnId').textContent = '#' + (data.txnId || '—');
  document.getElementById('smMethod').textContent = data.method || '—';
  document.getElementById('smCashier').textContent = data.cashier || '—';
  document.getElementById('smTotal').textContent = currencySymbol + (data.total || '0.00');
  
  // Show/hide reference row
  if (data.ref) {
    document.getElementById('smRefRow').style.display = 'flex';
    document.getElementById('smRef').textContent = data.ref;
  } else {
    document.getElementById('smRefRow').style.display = 'none';
  }
  
  // Show/hide paid/change rows
  if (data.paid !== undefined) {
    document.getElementById('smPaidRow').style.display = 'flex';
    document.getElementById('smPaid').textContent = currencySymbol + data.paid;
  } else {
    document.getElementById('smPaidRow').style.display = 'none';
  }
  
  if (data.change !== undefined && data.change > 0) {
    document.getElementById('smChangeRow').style.display = 'flex';
    document.getElementById('smChange').textContent = currencySymbol + data.change;
  } else {
    document.getElementById('smChangeRow').style.display = 'none';
  }
  
  document.getElementById('successModal').classList.add('show');
  
  // Focus the Done button so Enter key works immediately
  setTimeout(() => {
    const doneBtn = document.querySelector('.success-modal .sm-btn');
    if (doneBtn) doneBtn.focus();
  }, 100);
}

function closeSuccessModal() {
  document.getElementById('successModal').classList.remove('show');
  // Reset position
  const modalBox = document.getElementById('successModalBox');
  if (modalBox) {
    modalBox.style.position = '';
    modalBox.style.left = '';
    modalBox.style.top = '';
    modalBox.style.margin = '';
  }
  // REFRESH THE PAGE TO GET THE CORRECT STOCK
  location.reload(); 
}

// Enter key to close success modal
document.addEventListener('keydown', function(e) {
  if (e.key === 'Enter' && document.getElementById('successModal').classList.contains('show')) {
    e.preventDefault();
    closeSuccessModal();
  }
});

// Drag functionality for success modal
(function() {
  const modalBox = document.getElementById('successModalBox');
  if (!modalBox) return;
  let isDragging = false, startX, startY, initialX, initialY;
  
  modalBox.addEventListener('mousedown', function(e) {
    if (e.target.closest('button')) return;
    isDragging = true;
    const rect = modalBox.getBoundingClientRect();
    startX = e.clientX; startY = e.clientY;
    initialX = rect.left; initialY = rect.top;
    modalBox.style.position = 'fixed';
    modalBox.style.left = initialX + 'px';
    modalBox.style.top = initialY + 'px';
    modalBox.style.margin = '0';
    modalBox.style.cursor = 'grabbing';
    e.preventDefault();
  });
  
  document.addEventListener('mousemove', function(e) {
    if (!isDragging) return;
    modalBox.style.left = (initialX + e.clientX - startX) + 'px';
    modalBox.style.top = (initialY + e.clientY - startY) + 'px';
  });
  
  document.addEventListener('mouseup', function() {
    isDragging = false;
    modalBox.style.cursor = 'grab';
  });
})();
/* ── CLEAR CART CONFIRMATION ─────────────────────────────────────── */
function promptClearCart() {
  if (!checkout.length) {
    // Nothing to clear — no need for a confirmation
    return;
  }
  document.getElementById('clearCartCount').textContent = checkout.length;
  document.getElementById('clearCartModal').classList.add('show');
}

function cancelClearCart() {
  document.getElementById('clearCartModal').classList.remove('show');
}

function confirmClearCart() {
  document.getElementById('clearCartModal').classList.remove('show');
  clearCheckout();          // this already triggers updateCartProtection()
  // Optional: give focus back to the search bar for the next sale
  setTimeout(() => {
    const s = document.getElementById('searchInput');
    if (s) s.focus();
  }, 100);
}
</script>
<script>
// Pass active payment methods from PHP to JS (This is the exact same data that worked in your 2-step version)
const allPaymentMethods = <?= json_encode(array_filter($paymentMethods, fn($pm) => $pm['is_active'] == 1)) ?>;

// 1. Populate the hybrid dropdowns dynamically based on exact DB data
function populateHybridPayments() {
    const mainSelect = document.getElementById('wmProvider');
    const bankSelect = document.getElementById('wmBankProvider');
    
    // Keep the default first option
    mainSelect.innerHTML = '<option value="">-- Select Payment Method --</option>';
    bankSelect.innerHTML = '<option value="">-- Select Specific Bank --</option>';
    
    let hasBank = false;
    
    allPaymentMethods.forEach(pm => {
        const nameLower = pm.name.toLowerCase();
        
        // If the name contains "bank", add it to the hidden 2nd dropdown
        if (nameLower.includes('bank')) {
            hasBank = true;
            const opt = document.createElement('option');
            opt.value = pm.provider;
            opt.dataset.type = 'bank';
            opt.dataset.category = pm.name;
            opt.dataset.qr = pm.qr_code_path || '';
            opt.dataset.accountName = pm.account_name || '';
            opt.dataset.accountNumber = pm.account_number || '';
            opt.textContent = pm.provider;
            bankSelect.appendChild(opt);
        } 
        // Otherwise, add it directly to the main dropdown (E-wallets, etc.)
        else {
            const opt = document.createElement('option');
            opt.value = pm.provider;
            opt.dataset.type = 'ewallet';
            opt.dataset.category = pm.name;
            opt.dataset.qr = pm.qr_code_path || '';
            opt.dataset.accountName = pm.account_name || '';
            opt.dataset.accountNumber = pm.account_number || '';
            // Append the category name in parentheses so the cashier knows (e.g., "GCash (E-wallet)")
            opt.textContent = pm.provider + (pm.name ? ` (${pm.name})` : '');
            mainSelect.appendChild(opt);
        }
    });
    
    // Add the "Bank Transfer" trigger at the end of the main dropdown if banks exist
    if (hasBank) {
        const triggerOpt = document.createElement('option');
        triggerOpt.value = 'Bank Transfer';
        triggerOpt.dataset.type = 'bank_trigger';
        triggerOpt.textContent = '🏦 Bank Transfer';
        mainSelect.appendChild(triggerOpt);
    }
}

// 2. Handle selection in the main dropdown
function handlePaymentSelection() {
    const provSelect = document.getElementById('wmProvider');
    const selectedOption = provSelect.options[provSelect.selectedIndex];
    const bankRow = document.getElementById('wmBankRow');
    const bankSelect = document.getElementById('wmBankProvider');
    
    // Reset state
    hideQRCode();
    document.getElementById('wmRefNo').value = '';
    
    if (selectedOption.dataset.type === 'bank_trigger') {
        // Show the bank dropdown
        bankRow.style.display = 'flex';
        bankSelect.value = ''; // Reset bank selection
        document.getElementById('walletModalTitle').textContent = 'BANK TRANSFER PAYMENT';
    } else if (selectedOption.dataset.type === 'ewallet') {
        // Hide bank dropdown, show E-wallet details directly
        bankRow.style.display = 'none';
        document.getElementById('walletModalTitle').textContent = 'E-WALLET PAYMENT';
        showPaymentDetails(selectedOption);
    } else {
        // Reset
        bankRow.style.display = 'none';
        document.getElementById('walletModalTitle').textContent = 'SELECT PAYMENT METHOD';
    }
}

// 3. Handle selection in the specific bank dropdown
function updateBankDetails() {
    const bankSelect = document.getElementById('wmBankProvider');
    const selectedOption = bankSelect.options[bankSelect.selectedIndex];
    
    if (bankSelect.value) {
        showPaymentDetails(selectedOption);
    } else {
        hideQRCode();
    }
}
// Shared function to display QR and account details
function showPaymentDetails(option) {
    const qrPath = option.dataset.qr || '';
    const category = option.dataset.category || '';
    const provider = option.value;
    const accName = option.dataset.accountName || '';
    const accNumber = option.dataset.accountNumber || '';
    const total = document.getElementById('wmAmount').value;
    
    // Dynamic labeling
    const isBank = category.toLowerCase().includes('bank');
    document.getElementById('qrScanLabel').textContent = isBank ? 'banking app' : 'e-wallet app';
    
    // Prepare QR data
    document.getElementById('qrImage').src = qrPath ? qrPath : '';
    document.getElementById('qrPlaceholder').style.display = qrPath ? 'none' : 'block';
    document.getElementById('qrImage').style.display = qrPath ? 'block' : 'none';
    
    document.getElementById('qrLogoText').textContent = provider;
    document.getElementById('qrAccountName').textContent = accName ? 'Account: ' + accName : '';
    document.getElementById('qrAccountNumber').textContent = accNumber ? accNumber : '';
    document.getElementById('qrAmountLabel').textContent = total ? '<?= $currencySymbol ?>' + parseFloat(total).toFixed(2) : '';
    
    // Auto-show QR if it exists, and set button to "Hide QR"
    if (qrPath) {
        const btn = document.getElementById('btnShowQR');
        btn.style.display = 'inline-block';
        btn.innerHTML = '✕ Hide QR'; // <-- Changed text
        document.getElementById('qrContainer').style.display = 'block';
    } else {
        const btn = document.getElementById('btnShowQR');
        btn.style.display = 'none';
        btn.innerHTML = '📷 Show QR'; // <-- Reset text
        document.getElementById('qrContainer').style.display = 'none';
    }
}

function hideQRCode() {
    document.getElementById('qrContainer').style.display = 'none';
    const btn = document.getElementById('btnShowQR');
    btn.style.display = 'none';
    btn.innerHTML = '📷 Show QR'; // <-- Reset text for next time
}

function toggleQRCode() {
    const container = document.getElementById('qrContainer');
    const btn = document.getElementById('btnShowQR');
    
    // Toggle visibility and button text
    if (container.style.display === 'none' || container.style.display === '') {
        container.style.display = 'block';
        btn.innerHTML = '✕ Hide QR';
    } else {
        container.style.display = 'none';
        btn.innerHTML = '📷 Show QR';
    }
}
// 5. Helper: Resets the modal every time it is opened
function resetWalletModal() {
    document.getElementById('wmProvider').value = '';
    document.getElementById('wmBankProvider').value = '';
    document.getElementById('wmBankRow').style.display = 'none';
    document.getElementById('walletModalTitle').textContent = 'SELECT PAYMENT METHOD';
    document.getElementById('wmRefNo').value = '';
    hideQRCode();
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', populateHybridPayments);
</script>
<script>
/* ─── SPLIT PAYMENT LOGIC ─────────────────────────────────────────── */
let splitTotal = 0;

function openSplitModal() {
  if (!checkout.length) return showErr('Please add items to the order first.');
  
  splitTotal = checkout.reduce((s, i) => s + i.price * i.qty, 0);
  
  // Populate summary
  document.getElementById('splitSummary').innerHTML = 
    checkout.map(i => `<div class="pm-summary-row"><span>${i.qty}× ${i.name}</span><span>${currencySymbol}${(i.price*i.qty).toFixed(2)}</span></div>`).join('') +
    `<div class="pm-summary-row total"><span>TOTAL</span><span>${currencySymbol}${splitTotal.toFixed(2)}</span></div>`;
  
  document.getElementById('splitTotalDisplay').textContent = currencySymbol + splitTotal.toFixed(2);
  
  // Populate provider dropdown
  const provSelect = document.getElementById('splitWalletProvider');
  provSelect.innerHTML = '<option value="">-- Select Provider --</option>';
  allPaymentMethods.forEach(pm => {
    const opt = document.createElement('option');
    opt.value = pm.provider;
    opt.textContent = pm.provider + (pm.name ? ` (${pm.name})` : '');
    provSelect.appendChild(opt);
  });
  
  // Reset inputs
  document.getElementById('splitCashAmount').value = '';
  document.getElementById('splitWalletProvider').value = '';
  document.getElementById('splitRefNo').value = '';
  document.getElementById('splitRefRow').style.display = 'none';
  hideSplitQR(); // Reset QR state
  document.getElementById('btnCompleteSplit').disabled = true;
  
  calcSplitRemaining();
  document.getElementById('splitModal').classList.add('show');
  setTimeout(() => document.getElementById('splitCashAmount').focus(), 100);
}

function closeSplitModal() {
  document.getElementById('splitModal').classList.remove('show');
  hideSplitQR();
  isProcessingPayment = false;
}

function handleSplitProviderChange() {
  const provider = document.getElementById('splitWalletProvider').value;
  const refRow = document.getElementById('splitRefRow');
  
  if (provider) {
    refRow.style.display = 'flex';
    showSplitQR(provider);
  } else {
    refRow.style.display = 'none';
    hideSplitQR();
  }
  validateSplitPayment();
}

function showSplitQR(providerName) {
  const pm = allPaymentMethods.find(p => p.provider === providerName);
  if (!pm) return;
  
  const qrPath = pm.qr_code_path || '';
  const accName = pm.account_name || '';
  const accNumber = pm.account_number || '';
  const category = pm.name || '';
  
  const cashAmt = parseFloat(document.getElementById('splitCashAmount').value) || 0;
  const remaining = Math.max(0, splitTotal - cashAmt);
  
  const isBank = category.toLowerCase().includes('bank');
  document.getElementById('splitQrScanLabel').textContent = isBank ? 'banking app' : 'e-wallet app';
  
  document.getElementById('splitQrImage').src = qrPath ? qrPath : '';
  document.getElementById('splitQrPlaceholder').style.display = qrPath ? 'none' : 'block';
  document.getElementById('splitQrImage').style.display = qrPath ? 'block' : 'none';
  
  document.getElementById('splitQrLogoText').textContent = providerName;
  document.getElementById('splitQrAccountName').textContent = accName ? 'Account: ' + accName : '';
  document.getElementById('splitQrAccountNumber').textContent = accNumber ? accNumber : '';
  document.getElementById('splitQrAmountLabel').textContent = remaining > 0 ? currencySymbol + remaining.toFixed(2) : '';
  
  if (qrPath) {
    document.getElementById('splitBtnShowQR').style.display = 'inline-block';
    document.getElementById('splitBtnShowQR').innerHTML = '✕ Hide QR';
    document.getElementById('splitQrContainer').style.display = 'block';
  } else {
    document.getElementById('splitBtnShowQR').style.display = 'none';
    document.getElementById('splitQrContainer').style.display = 'none';
  }
}

function hideSplitQR() {
  document.getElementById('splitQrContainer').style.display = 'none';
  const btn = document.getElementById('splitBtnShowQR');
  btn.style.display = 'none';
  btn.innerHTML = '📷 Show QR';
}

function toggleSplitQR() {
  const container = document.getElementById('splitQrContainer');
  const btn = document.getElementById('splitBtnShowQR');
  
  if (container.style.display === 'none' || container.style.display === '') {
    container.style.display = 'block';
    btn.innerHTML = '✕ Hide QR';
  } else {
    container.style.display = 'none';
    btn.innerHTML = '📷 Show QR';
  }
}

function calcSplitRemaining() {
  const cashAmt = parseFloat(document.getElementById('splitCashAmount').value) || 0;
  const remaining = Math.max(0, splitTotal - cashAmt);
  
  document.getElementById('splitRemainingDisplay').textContent = currencySymbol + remaining.toFixed(2);
  
  // Update QR amount label dynamically if visible
  const qrAmountLabel = document.getElementById('splitQrAmountLabel');
  if (qrAmountLabel && document.getElementById('splitQrContainer').style.display !== 'none') {
    qrAmountLabel.textContent = remaining > 0 ? currencySymbol + remaining.toFixed(2) : '';
  }
  
  // Color code the remaining balance
  const remDisplay = document.getElementById('splitRemainingDisplay');
  remDisplay.style.color = remaining === 0 ? '#4dff88' : '#ffcc66';
  
  validateSplitPayment();
}

function validateSplitPayment() {
  const cashAmt = parseFloat(document.getElementById('splitCashAmount').value) || 0;
  const remaining = splitTotal - cashAmt;
  const provider = document.getElementById('splitWalletProvider').value;
  const refNo = document.getElementById('splitRefNo').value.trim();
  const btn = document.getElementById('btnCompleteSplit');
  
  // Valid if: Cash > 0, Remaining > 0, Provider selected, and Ref No is valid (min 5 chars)
  if (cashAmt > 0 && remaining > 0 && provider && refNo.length >= 5) {
    btn.disabled = false;
  } else {
    btn.disabled = true;
  }
}
async function processSplitPayment() {
  if (isProcessingPayment) return;
  isProcessingPayment = true;
  
  const cashier = document.getElementById('activeCashier').textContent.trim();
  if (!cashier || cashier === 'Not logged in') {
    isProcessingPayment = false;
    return showErr('Please log in before processing payment.');
  }

  const cashAmt = parseFloat(document.getElementById('splitCashAmount').value) || 0;
  const remaining = splitTotal - cashAmt;
  const provider = document.getElementById('splitWalletProvider').value;
  const refNo = document.getElementById('splitRefNo').value.trim();

  if (cashAmt <= 0) return showErr('Cash amount must be greater than 0.');
  if (remaining <= 0) return showErr('Remaining amount must be greater than 0. Use normal Cash payment instead.');
  if (!provider) return showErr('Please select an E-wallet/Bank provider.');
  if (refNo.length < 5) return showErr('Reference number seems too short. Please verify.');

 const now = new Date();
// ── Manila-local date & time (NOT UTC) ──────────────────────────────
const _manilaDate = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Manila' }));
const _yy = _manilaDate.getFullYear();
const _mm = String(_manilaDate.getMonth() + 1).padStart(2, '0');
const _dd = String(_manilaDate.getDate()).padStart(2, '0');
const _hh = String(_manilaDate.getHours()).padStart(2, '0');
const _mi = String(_manilaDate.getMinutes()).padStart(2, '0');
const _ss = String(_manilaDate.getSeconds()).padStart(2, '0');
const date = `${_yy}-${_mm}-${_dd}`;   // "YYYY-MM-DD" Manila
const time = `${_hh}:${_mi}:${_ss}`;   // "HH:MM:SS"   Manila

  const itemsData = checkout.map(item => ({
    id: item.id, name: item.name, qty: item.qty, price: item.price,
    measurement_type: item.measurement_type, unit: item.unit,
    total: (item.price * item.qty).toFixed(2)
  }));

  try {
    const res = await fetch('record/transaction.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        items: itemsData,
        total: splitTotal.toFixed(2),
        paid: splitTotal.toFixed(2),
        change: '0.00',
        cashier,
        payment_method: 'Split',
        
        // Standard fields
        wallet_provider: provider,
        wallet_ref: refNo,
        
        // NEW: Structured split payment fields for the database columns
        split_cash_amount: cashAmt.toFixed(2),
        split_wallet_amount: remaining.toFixed(2),
        split_wallet_provider: provider
      })
    });
    
    const data = await res.json();
    if (!res.ok || data.status !== 'success') {
      throw new Error(data.message || 'Transaction failed.');
    }

    closeSplitModal();

    // Fill Receipt with Split Breakdown
    _fillReceiptCommon(date, time, cashier, itemsData, splitTotal);
    document.getElementById('r-payment-line').innerHTML = 
      `💵 Cash: ${currencySymbol}${cashAmt.toFixed(2)}<br>` +
      `📱 ${provider}: ${currencySymbol}${remaining.toFixed(2)}<br>` +
      `🔖 Ref: ${refNo}`;
    document.getElementById('r-change-line').style.display = 'none';

    if (autoPrintReceipt) {
      await new Promise(r => setTimeout(r, 100));
      printReceipt();
    }

    Cache.pushTransaction({
      id: data.transaction_id || Date.now(),
      date, time, cashier, items: itemsData,
      total: splitTotal.toFixed(2), paid: splitTotal.toFixed(2),
      change: '0.00', method: 'Split', ref: refNo
    });
    
    clearCheckout(true);

    await new Promise(r => setTimeout(r, 300));
    openSuccessModal({
      title: 'Split Payment Confirmed! 🔀',
      subtitle: 'Transaction completed successfully',
      txnId: data.transaction_id || 'N/A',
      method: 'Split Payment',
      cashier: cashier,
      ref: refNo,
      total: splitTotal.toFixed(2)
    });
    
    isProcessingPayment = false;
  } catch (err) {
    isProcessingPayment = false;
    showErr(err.message || 'Payment failed. Please try again.');
  }
}
/* ── Mobile Custom Product Modal Logic ─────────────────────────────── */
function openMobileCustomModal() {
    document.getElementById('mobileCustomModal').classList.add('show');
    setTimeout(() => document.getElementById('m_ciName').focus(), 100);
}

function closeMobileCustomModal() {
    document.getElementById('mobileCustomModal').classList.remove('show');
}

function m_ciPriceFromType() {
    const sel = document.getElementById('m_ciType');
    if (!sel) return;
    const priceEl = document.getElementById('m_ciPrice');
    const unitEl = document.getElementById('m_ciUnit');
    const nameEl = document.getElementById('m_ciName');
    const qtyEl = document.getElementById('m_ciQty');
    const chosen = sel.value;
    
    if (chosen) {
        priceEl.value = sel.options[sel.selectedIndex].getAttribute('data-price') || '';
        priceEl.readOnly = true; priceEl.style.background = '#2a2a2a'; priceEl.style.color = '#888';
        unitEl.value = 'pcs'; unitEl.disabled = true; unitEl.style.opacity = '0.5';
        qtyEl.step = '1'; qtyEl.setAttribute('min', '1');
        nameEl.disabled = true; nameEl.style.opacity = '0.5'; nameEl.value = '';
    } else {
        priceEl.readOnly = false; priceEl.style.background = ''; priceEl.style.color = '';
        unitEl.disabled = false; unitEl.style.opacity = '';
        nameEl.disabled = false; nameEl.style.opacity = '';
        qtyEl.step = '1';
    }
}

function addMobileCustomProduct() {
    const nameEl = document.getElementById('m_ciName');
    const typeEl = document.getElementById('m_ciType');
    const priceEl = document.getElementById('m_ciPrice');
    const qtyEl = document.getElementById('m_ciQty');
    const unitEl = document.getElementById('m_ciUnit');

    const name = nameEl.value.trim();
    const type = typeEl ? typeEl.value : '';
    const price = parseFloat(priceEl.value);
    const unit = unitEl.value;
    const qty = (unit === 'kg') ? parseFloat(qtyEl.value) : parseInt(qtyEl.value);

    if (!name && !type) return showErr('Please enter a custom product name or select a bread type.');
    if (isNaN(price) || price <= 0) return showErr('Please enter a valid price greater than zero.');
    if (isNaN(qty) || qty <= 0) return showErr('Please enter a valid quantity greater than zero.');

    const label = name ? (type ? `${name} (${type})` : name) : type;
    checkout.push({
        id: 'custom-' + Date.now(),
        name: label,
        price: price,
        qty: qty,
        measurement_type: unit,
        unit: unit,
        custom: true
    });

    // Reset form
    nameEl.value = ''; nameEl.disabled = false; nameEl.style.opacity = '';
    if (typeEl) { typeEl.value = ''; typeEl.disabled = false; typeEl.style.opacity = ''; }
    priceEl.value = ''; priceEl.readOnly = false; priceEl.style.background = ''; priceEl.style.color = '';
    qtyEl.value = '1'; qtyEl.step = '1';
    unitEl.value = 'pcs'; unitEl.disabled = false; unitEl.style.opacity = '';

    renderOrderPanel();
    renderGrid();
    closeMobileCustomModal();
}
</script>
</body>
</html>