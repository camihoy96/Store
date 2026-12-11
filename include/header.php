<?php
// include/header.php
session_start();

if (!isset($_SESSION['loggedin'])) { header("Location: index.php"); exit; }

require_once __DIR__ . '/../dbconn.php';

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
// ─── FETCH PAYMENT METHODS ─────────────────────────────────────────────────────
$paymentMethods = [];
$result = $conn->query("SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY display_order ASC");
while ($row = $result->fetch_assoc()) {
    $paymentMethods[] = $row;
}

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

<link rel="stylesheet" href="<?= $assetPath ?>css/bootstrap-icons.css">
<script src="<?= $assetPath ?>js/chart.js"></script>
<script src="<?= $assetPath ?>js/sweetalert2.all.min.js"></script>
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
.top-icon svg { width: 16px; height: 16px; fill: currentColor; }
.top-icon:hover { background: linear-gradient(180deg, #ff8800, #cc5500); color: white; border-color: #ff8800; }
.menu-btn {
  background: linear-gradient(180deg, #555, #3a3a3a);
  border: 1px solid #666; border-radius: 4px;
  color: white; cursor: pointer;
  width: 34px; height: 30px;
  display: flex; align-items: center; justify-content: center;
  transition: all 0.15s;
  padding: 0;
}
.menu-btn svg { width: 18px; height: 18px; fill: currentColor; }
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
  transition: all 0.15s;
}
.sidebar a svg { width: 16px; height: 16px; fill: currentColor; flex-shrink: 0; }
.sidebar a:hover { background: #ff8800; color: white; }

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
  cursor: grab;
  position: relative;
}

.confirm-box:active {
  cursor: grabbing;
}

.confirm-box h3 {
  color: #ff8800;
  margin-bottom: 12px;
  font-size: 16px;
  display: flex;
  align-items: center;
  gap: 8px;
  pointer-events: none;
}

.confirm-box h3 svg { width: 20px; height: 20px; fill: #ff8800; }

.confirm-box p {
  color: #ccc;
  font-size: 13px;
  margin-bottom: 20px;
  line-height: 1.5;
  pointer-events: none;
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
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
}

.confirm-btn svg { width: 14px; height: 14px; fill: currentColor; }

.confirm-btn:hover { filter: brightness(1.15); }

.confirm-btn.stay {
  background: linear-gradient(180deg, #ff9900, #cc6600);
}

.confirm-btn.void {
  background: linear-gradient(180deg, #cc0000, #990000);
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
  animation: logoutIn 0.3s ease;
  cursor: grab;
  position: relative;
}

.logout-modal:active {
  cursor: grabbing;
}

@keyframes logoutIn {
  from { opacity: 0; transform: scale(0.9); }
  to { opacity: 1; transform: scale(1); }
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
  pointer-events: none;
}

.logout-modal .lm-icon svg {
  width: 35px;
  height: 35px;
  fill: white;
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

.logout-modal .lm-btn svg {
  width: 16px;
  height: 16px;
  fill: currentColor;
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

/* ══ GENERIC DRAGGABLE MODAL STYLES ═══════════════════════════════ */
.draggable-modal {
  cursor: grab;
  position: relative;
}

.draggable-modal:active {
  cursor: grabbing;
}

.draggable-modal .drag-handle {
  cursor: grab;
}

.draggable-modal .drag-handle:active {
  cursor: grabbing;
}
.sidebar.show {
  display: flex !important;
}
/* ══════════════════════════════════════════════════════════════════════
   📱 MOBILE RESPONSIVE ARCHITECTURE (Max 768px)
   ══════════════════════════════════════════════════════════════════════ */
@media (max-width: 768px) {
    /* 1. Viewport Lock (Prevents black background bounce & address bar issues) */
    html, body {
        height: 100dvh !important;      /* Dynamic viewport height */
        max-height: 100dvh !important;
        overflow: hidden !important;
    }

    /* 2. Top Bar Adjustments */
    .top-bar {
        height: 48px !important;
        padding: 0 6px !important;
        gap: 4px !important;
    }

    /* 3. Logo Block Scaling */
    .logo-block {
        padding: 2px 8px !important;
        min-height: 32px !important;
    }
    .logo-block .logo-img {
        height: 36px !important;
        max-width: 80px !important;
    }
    .logo-block .brand {
        font-size: 11px !important;
    }
    .logo-block .sub {
        display: none !important; /* Hide subtitle to save horizontal space */
    }

    /* 4. Clock & Address */
    .top-clock {
        font-size: 10px !important;
        margin-left: 8px !important;
    }
    /* Hide the long business address on mobile to prevent layout breakage */
    .top-bar > div[style*="margin-left:45px"] {
        display: none !important;
    }

    /* 5. Top Icon Group */
    .top-icon-group {
        gap: 6px !important;
    }
    .top-icon, .menu-btn {
        width: 32px !important;
        height: 32px !important;
    }
    .top-icon img {
        width: 18px !important;
        height: 18px !important;
    }

    /* 6. Sidebar (Mobile Slide-out Overlay) */
    .sidebar {
        width: 85vw !important;
        max-width: 280px !important;
        left: -100% !important; /* Hidden by default */
        transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
        z-index: 9000 !important;
        box-shadow: 5px 0 20px rgba(0,0,0,0.7) !important;
    }
    .sidebar.show {
        left: 0 !important; /* Slide in */
    }
    .sidebar a {
        padding: 14px 16px !important;
        font-size: 14px !important;
    }

    /* 7. Modals (Confirm Navigation & Logout) */
    .confirm-box, .logout-modal {
        width: 95vw !important;
        max-width: 95vw !important;
        padding: 20px 16px !important;
        margin: 10px !important;
    }
    .confirm-box h3, .logout-modal h3 {
        font-size: 16px !important;
    }
    .confirm-box p, .logout-modal p {
        font-size: 12px !important;
        line-height: 1.4 !important;
    }
    .confirm-btns, .logout-modal .lm-btns {
        flex-direction: column !important;
        gap: 8px !important;
    }
    .confirm-btn, .logout-modal .lm-btn {
        width: 100% !important;
        padding: 12px !important;
        font-size: 14px !important;
    }

    /* 8. Cart Warning Badge */
    .cart-warning-badge {
        top: 55px !important;
        right: 10px !important;
        left: 10px !important;
        width: auto !important;
        max-width: none !important;
        font-size: 11px !important;
        padding: 10px 12px !important;
        text-align: center;
    }
}

/* ══════════════════════════════════════════════════════════════════════
   📱 EXTRA SMALL MOBILE (Max 480px)
   ══════════════════════════════════════════════════════════════════════ */
@media (max-width: 480px) {
    .top-bar { height: 44px !important; }
    .logo-block .brand { font-size: 10px !important; }
    .top-clock { display: none !important; } /* Hide clock on very small screens */
    
    /* Make icons slightly larger for easier tapping on small screens */
    .top-icon, .menu-btn {
        width: 36px !important;
        height: 36px !important;
    }
}
</style>
<style>
:root {
  --bg: <?= htmlspecialchars($themeBgColor) ?>;
  --card: <?= htmlspecialchars($themeCardColor) ?>;
  --card2: <?= htmlspecialchars($themeCardColor) ?>;
  --orange: <?= htmlspecialchars($themeAccentColor) ?>;
  --orange-dk: <?= htmlspecialchars($themeAccentColor) ?>;
  --orange-lt: <?= htmlspecialchars($themeAccentColor) ?>;
  --logo-pill-bg: <?= htmlspecialchars($logoPillBgColor) ?>;
  --logo-pill-text: <?= htmlspecialchars($logoPillTextColor) ?>;
}
</style>
</head>
<body>
<!-- CONFIRMATION MODAL FOR NAVIGATION -->
<div class="confirm-overlay" id="navConfirmModal">
  <div class="confirm-box draggable-modal" id="navConfirmBox">
    <h3>
      <svg viewBox="0 0 24 24"><path d="M12 2L1 21h22L12 2zm0 6l7.53 12H4.47L12 8zm-1 3v4h2v-4h-2zm0 6v2h2v-2h-2z"/></svg>
      Cart Contains Items
    </h3>
    <p>Your cart has <strong id="navCartCount">0</strong> item(s). Navigating away will <strong style="color:#ff4444;">VOID</strong> these items.<br><br>
    What would you like to do?</p>
    <div class="confirm-btns">
      <button class="confirm-btn stay" onclick="cancelNavigation()">
        <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
        Stay & Complete Order
      </button>
      <button class="confirm-btn void" onclick="confirmNavigation()">
        <svg viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
        Void & Continue
      </button>
    </div>
  </div>
</div>

<!-- LOGOUT CONFIRMATION MODAL -->
<div class="logout-modal-overlay" id="logoutModal">
  <div class="logout-modal draggable-modal" id="logoutModalBox">
    <div class="lm-icon">
      <svg viewBox="0 0 24 24"><path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/></svg>
    </div>
    <h3>Confirm Logout</h3>
    <p>Are you sure you want to logout from <strong><?= htmlspecialchars($businessName) ?></strong>?<br>
    You will need to login again to access the POS system.</p>
    <div class="lm-btns">
      <button class="lm-btn cancel" onclick="closeLogoutModal()">
        <svg viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
        Cancel
      </button>
      <button class="lm-btn confirm" onclick="confirmLogout()">
        <svg viewBox="0 0 24 24"><path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/></svg>
        Logout
      </button>
    </div>
  </div>
</div>

<!-- TOP BAR -->
<div class="top-bar">
  <button class="menu-btn" id="menuBtn" onclick="toggleSidebar()">
    <svg viewBox="0 0 24 24"><path d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/></svg>
  </button>
  <div class="logo-block">
    <?php if (!empty($logoPath) && file_exists(__DIR__ . '/../' . $logoPath)): ?>
      <img src="../<?= htmlspecialchars($logoPath) ?>" alt="Logo" class="logo-img">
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
   <div class="top-icon" title="Home" onclick="location.href='../home.php'">
  <img src="../image/icons/POS.png" alt="Home" style="width: 20px; height: 20px; object-fit:contain;">
</div>
    <div class="top-icon" title="Records" onclick="location.href='../manage/transaction.php'">
      <img src="../image/icons/mail-attachment.png" alt="Records" style="width: 20px; height: 20px; object-fit:contain;">
    </div>
    <div class="top-icon" title="Profile" onclick="location.href='../profile/prof.php'">
      <img src="../image/icons/man.png" alt="Profile" style="width: 25px; height: 25px; object-fit:contain;">
    </div>
   <!-- <div class="top-icon" title="Upload to Cloud" onclick="location.href='../manage/upload.php'">
     <!-- <img src="../image/icons/upload.png" alt="Upload" style="width: 20px; height: 20px; object-fit:contain;">
 <!--   </div>
   <!-- <div class="top-icon" title="Bread Left" onclick="location.href='../manage/remain.php'">
      <img src="../image/icons/inventory.png" alt="Bread Left" style="width: 25px; height: 25px; object-fit:contain;">
    </div> -->
    <div class="top-icon" title="Logout" onclick="openLogoutModal()">
      <img src="../image/icons/power.png" alt="Logout" style="width: 20px; height: 20px; object-fit:contain;">
    </div>
  </div>
</div>

<!-- SIDEBAR -->
<div class="sidebar" id="sidebar">
  <a href="../home.php">
    <img src="../image/icons/POS.png" alt="Home" style="width: 20px; height: 20px; object-fit:contain;">
    Home
  </a>
  <a href="../manage/transaction.php">
    <img src="../image/icons/mail-attachment.png" alt="Records" style="width: 20px; height: 20px; object-fit:contain;">
    Manage Records
  </a>
  <a href="../profile/prof.php">
    <img src="../image/icons/man.png" alt="Profile" style="width: 25px; height: 25px; object-fit:contain;">
    Manage Profile
  </a>
 <!-- <a href="../manage/upload.php">
    <img src="../image/icons/upload.png" alt="Upload" style="width: 20px; height: 20px; object-fit:contain;">
    Upload to Cloud
  </a>
 <!-- <a href="../manage/remain.php">
    <img src="../image/icons/inventory.png" alt="Bread Left" style="width: 25px; height: 25px; object-fit:contain;">
    Record Bread Left
  </a> -->
  <a href="#" onclick="event.preventDefault(); openLogoutModal();">
    <img src="../image/icons/power.png" alt="Logout" style="width: 20px; height: 20px; object-fit:contain;">
    Logout
  </a>
</div>

<div class="cart-warning-badge" id="cartWarning" style="display:none;">
  <span class="close-warning" onclick="dismissWarning()">✕</span>
  ⚠️ Complete or void your current order before navigating away!
</div>

<script>
// ─── DRAG FUNCTIONALITY FOR MODALS ────────────────────────────────
function makeDraggable(modalElement, handleElement) {
  let isDragging = false;
  let startX, startY, initialX, initialY;
  
  const dragHandle = handleElement || modalElement;
  
  dragHandle.addEventListener('mousedown', function(e) {
    // Don't initiate drag if clicking on a button or input
    if (e.target.closest('button') || e.target.closest('input') || e.target.closest('select') || e.target.closest('textarea')) {
      return;
    }
    
    isDragging = true;
    
    // Get current position
    const rect = modalElement.getBoundingClientRect();
    startX = e.clientX;
    startY = e.clientY;
    initialX = rect.left;
    initialY = rect.top;
    
    // Set initial position if not already set
    if (!modalElement.style.position || modalElement.style.position === 'relative') {
      modalElement.style.position = 'fixed';
      modalElement.style.left = initialX + 'px';
      modalElement.style.top = initialY + 'px';
      modalElement.style.margin = '0';
    }
    
    dragHandle.style.cursor = 'grabbing';
    e.preventDefault();
  });
  
  document.addEventListener('mousemove', function(e) {
    if (!isDragging) return;
    
    const deltaX = e.clientX - startX;
    const deltaY = e.clientY - startY;
    
    modalElement.style.left = (initialX + deltaX) + 'px';
    modalElement.style.top = (initialY + deltaY) + 'px';
  });
  
  document.addEventListener('mouseup', function() {
    if (isDragging) {
      isDragging = false;
      dragHandle.style.cursor = 'grab';
    }
  });
}

// ─── Initialize drag for all modals ───────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
  // Make cart confirmation modal draggable
  const navConfirmBox = document.getElementById('navConfirmBox');
  if (navConfirmBox) {
    makeDraggable(navConfirmBox, navConfirmBox);
  }
  
  // Make logout modal draggable
  const logoutModalBox = document.getElementById('logoutModalBox');
  if (logoutModalBox) {
    makeDraggable(logoutModalBox, logoutModalBox);
  }
  
  // Make any other modals draggable
  document.querySelectorAll('.modal-box, .pay-modal, .err-modal').forEach(function(modal) {
    if (modal.id !== 'navConfirmBox' && modal.id !== 'logoutModalBox') {
      makeDraggable(modal, modal);
    }
  });
});

// ─── Logout modal functions ───────────────────────────────────────
function openLogoutModal() {
  document.getElementById('logoutModal').classList.add('show');
}

function closeLogoutModal() {
  document.getElementById('logoutModal').classList.remove('show');
  // Reset position when closing
  const modalBox = document.getElementById('logoutModalBox');
  if (modalBox) {
    modalBox.style.position = '';
    modalBox.style.left = '';
    modalBox.style.top = '';
    modalBox.style.margin = '';
  }
}
/* ─── CLOCK FUNCTION ─── */
function updateClock() {
  const now = new Date().toLocaleString('en-US', {
    timeZone: 'Asia/Manila',
    weekday: 'short',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: true
  });
  const clockEl = document.getElementById('currentTime');
  if (clockEl) clockEl.textContent = now;
}

// Update immediately on load, then every 1 second
updateClock();
setInterval(updateClock, 1000);
function confirmLogout() {
  window.location.href = '/../logout.php';
}
function toggleSidebar() {
  const sidebar = document.getElementById('sidebar');
  if (sidebar) {
    sidebar.classList.toggle('show');
  }
}
// Optional but recommended: Close sidebar when clicking outside of it
document.addEventListener('click', function(e) {
  const sidebar = document.getElementById('sidebar');
  const menuBtn = document.getElementById('menuBtn');
  if (sidebar && sidebar.classList.contains('show') && !sidebar.contains(e.target) && !menuBtn.contains(e.target)) {
    sidebar.classList.remove('show');
  }
});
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
</script>