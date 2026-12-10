<?php
session_start();
require('../dbconn.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: ../access_denied.php"); exit();
}

// ═══════════════════════════════════════════════════════
// HANDLE ADD USER (REGISTRATION)
// ═══════════════════════════════════════════════════════
$regErrorMessages = [];
$regUsername = '';
$regFullname = '';
$regEmail    = '';
$regType     = 'cashier';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registration'])) {
    $regUsername     = trim($_POST['username'] ?? '');
    $regFullname     = trim($_POST['fullname'] ?? '');
    $regEmail        = trim($_POST['email'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $registrationKey = trim($_POST['registration_key'] ?? '');
    $regType         = $_POST['type'] ?? 'cashier';

    // Username validation
    if (empty($regUsername)) {
        $regErrorMessages[] = 'Username is required';
    } elseif (strlen($regUsername) < 4) {
        $regErrorMessages[] = 'Username must be at least 4 characters';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $regUsername)) {
        $regErrorMessages[] = 'Username can only contain letters, numbers, and underscores';
    }

    // Full name validation
    if (empty($regFullname)) {
        $regErrorMessages[] = 'Full name is required';
    } elseif (strlen($regFullname) < 2) {
        $regErrorMessages[] = 'Full name must be at least 2 characters';
    } elseif (strlen($regFullname) > 100) {
        $regErrorMessages[] = 'Full name cannot exceed 100 characters';
    }

    // Email validation
    if (empty($regEmail)) {
        $regErrorMessages[] = 'Email is required';
    } elseif (!filter_var($regEmail, FILTER_VALIDATE_EMAIL)) {
        $regErrorMessages[] = 'Invalid email format';
    } elseif (strlen($regEmail) > 100) {
        $regErrorMessages[] = 'Email cannot exceed 100 characters';
    }

    // Password validation
    if (empty($password)) {
        $regErrorMessages[] = 'Password is required';
    }
    if ($password !== $confirmPassword) {
        $regErrorMessages[] = 'Passwords do not match';
    }

    // Registration key validation
    if (empty($registrationKey)) {
        $regErrorMessages[] = 'Registration key is required';
    } else {
        $validRegistrationKey = null;
        $keyStmt = $conn->prepare("SELECT reg_key FROM registration_keys ORDER BY id DESC LIMIT 1");
        if ($keyStmt) {
            $keyStmt->execute();
            $keyRow = $keyStmt->get_result()->fetch_assoc();
            $keyStmt->close();
            if ($keyRow && isset($keyRow['reg_key'])) {
                $validRegistrationKey = trim($keyRow['reg_key']);
            }
        }
        if ($validRegistrationKey === null || $validRegistrationKey === '') {
            $regErrorMessages[] = 'Registration is temporarily disabled (no key configured).';
        } elseif (!hash_equals($validRegistrationKey, trim($registrationKey))) {
            $regErrorMessages[] = 'Invalid registration key';
        }
    }

    // User type validation
    $allowedTypes = ['cashier', 'staff', 'admin'];
    if (empty($regType) || !in_array($regType, $allowedTypes)) {
        $regErrorMessages[] = 'Invalid user type selected';
    }

    // Check for existing records
    if (empty($regErrorMessages)) {
        $checkStmt = $conn->prepare("SELECT id FROM new_user WHERE username = ?");
        $checkStmt->bind_param("s", $regUsername);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $regErrorMessages[] = 'Username already exists';
        }
        $checkStmt->close();

        $checkStmt2 = $conn->prepare("SELECT id FROM new_user WHERE email = ?");
        $checkStmt2->bind_param("s", $regEmail);
        $checkStmt2->execute();
        if ($checkStmt2->get_result()->num_rows > 0) {
            $regErrorMessages[] = 'Email already exists';
        }
        $checkStmt2->close();
    }

    // Insert new user
    if (empty($regErrorMessages)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = $conn->prepare("INSERT INTO new_user (username, fullname, email, type, password) VALUES (?, ?, ?, ?, ?)");
        $insertStmt->bind_param("sssss", $regUsername, $regFullname, $regEmail, $regType, $hashedPassword);
        if ($insertStmt->execute()) {
            $_SESSION['swal'] = ['type'=>'success','title'=>'Added!','text'=>'User registered successfully.'];
            header("Location: user.php");
            exit;
        } else {
            $regErrorMessages[] = 'Database error: Unable to create account.';
        }
        $insertStmt->close();
    }
}

// ═══════════════════════════════════════════════════════
// HANDLE EDIT
// ═══════════════════════════════════════════════════════
if (isset($_POST['edit_user'])) {
    $id       = intval($_POST['id']);
    $username = $conn->real_escape_string($_POST['username']);
    $fullname = $conn->real_escape_string($_POST['fullname']);
    $type     = $conn->real_escape_string($_POST['type']);
    $email    = $conn->real_escape_string($_POST['email']);

    if (!empty($_POST['password'])) {
        $pw   = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE new_user SET username=?,fullname=?,type=?,email=?,password=? WHERE id=?");
        $stmt->bind_param("sssssi",$username,$fullname,$type,$email,$pw,$id);
    } else {
        $stmt = $conn->prepare("UPDATE new_user SET username=?,fullname=?,type=?,email=? WHERE id=?");
        $stmt->bind_param("ssssi",$username,$fullname,$type,$email,$id);
    }
    $stmt->execute();
    $_SESSION['swal'] = ['type'=>'success','title'=>'Updated!','text'=>'User updated successfully.'];
    header("Location: user.php"); exit;
}

// ═══════════════════════════════════════════════════════
// HANDLE DELETE
// ═══════════════════════════════════════════════════════
if (isset($_GET['delete'])) {
    $id   = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM new_user WHERE id=?");
    $stmt->bind_param("i",$id); $stmt->execute();
    $_SESSION['swal'] = ['type'=>'success','title'=>'Deleted!','text'=>'User deleted successfully.'];
    header("Location: user.php"); exit;
}

$users = $conn->query("SELECT * FROM new_user ORDER BY created_at DESC");
$allUsers = $users->fetch_all(MYSQLI_ASSOC);

// Counts
$adminCount   = count(array_filter($allUsers, fn($u) => $u['type']==='admin'));
$cashierCount = count(array_filter($allUsers, fn($u) => $u['type']==='cashier'));
$staffCount   = count(array_filter($allUsers, fn($u) => $u['type']==='staff'));
$totalCount   = count($allUsers);

// Get system settings for header/footer
$systemSettings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $result->fetch_assoc()) {
    $systemSettings[$row['setting_key']] = $row['setting_value'];
}

$businessName = $systemSettings['business_name'] ?? 'Angel\'s Bakeshop';
$businessSubtitle = $systemSettings['business_subtitle'] ?? 'POS SYSTEM';
$businessAddress = $systemSettings['business_address'] ?? 'Upper Batinguel, Dumaguete City, Negros Oriental 6200';
$businessPhone = $systemSettings['business_phone'] ?? '0905 615 2262';
$currencySymbol = $systemSettings['currency_symbol'] ?? '₱';

// Set page title for header
$pageTitle = 'User Management';
$activePage = 'user';
?>

<style>
/* Keep only the page-specific styles that aren't in admin_header.css */
:root{
  --orange:#ff8800;--orange-dk:#cc5500;--orange-lt:#ffaa44;
  --green:#00c853;--red:#ff4444;--yellow:#ffcc00;--blue:#4488ff;
  --purple:#9966ff;
  --bg:#111318;--bg2:#161b27;--bg3:#1e2330;
  --card:#1e2330;--card2:#242b3a;
  --border:#2a3145;--border2:#323d55;
  --text:#e8eaf0;--text2:#9aa3bc;--text3:#5a6380;
}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;font-size:13px;background:var(--bg);color:var(--text);min-height:100vh;display:flex;flex-direction:column;}

/* MAIN - Adjusted for header/footer */
.main{margin-top:50px;padding:18px;flex:1;}
.page-hero{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px;}
.page-hero h2{font-size:18px;font-weight:800;color:var(--text);}
.page-hero p{font-size:11px;color:var(--text3);margin-top:2px;}

/* STAT TILES */
.stat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-bottom:16px;}
.stat-tile{background:var(--card2);border:1px solid var(--border);border-radius:8px;padding:12px 14px;transition:border-color .15s;cursor:pointer;}
.stat-tile:hover{border-color:var(--orange);}
.stat-tile.active-filter{border-color:var(--orange);background:rgba(255,136,0,.08);}
.st-icon{font-size:18px;margin-bottom:4px;}
.st-label{font-size:9px;color:var(--text3);text-transform:uppercase;letter-spacing:1px;margin-bottom:3px;}
.st-val{font-size:20px;font-weight:900;}
.st-val.orange{color:var(--orange-lt);}
.st-val.green {color:#4dff88;}
.st-val.blue  {color:#88bbff;}
.st-val.purple{color:#cc99ff;}
.st-val.yellow{color:var(--yellow);}

/* ACTION BAR */
.action-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.search-wrap{display:flex;gap:0;flex:1;min-width:200px;max-width:340px;}
.search-wrap input{flex:1;background:var(--card2);border:1.5px solid var(--border);border-right:none;color:var(--text);border-radius:7px 0 0 7px;padding:7px 11px;font-size:12px;}
.search-wrap input:focus{outline:none;border-color:var(--orange);}
.search-wrap input::placeholder{color:var(--text3);}
.search-wrap button{background:var(--orange);border:1.5px solid var(--orange);color:white;border-radius:0 7px 7px 0;padding:7px 11px;cursor:pointer;font-size:12px;}

/* FILTER TABS */
.filter-tabs{display:flex;gap:5px;flex-wrap:wrap;margin-bottom:12px;}
.filter-tab{padding:4px 12px;border-radius:20px;border:1.5px solid var(--border);background:var(--bg3);color:var(--text2);font-size:11px;font-weight:600;cursor:pointer;transition:all .15s;}
.filter-tab:hover{border-color:var(--border2);color:var(--text);}
.filter-tab.active{background:linear-gradient(135deg,var(--orange),var(--orange-dk));border-color:var(--orange);color:white;}

/* PANEL */
.panel{background:var(--card);border:1px solid var(--border);border-radius:10px;overflow:hidden;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:linear-gradient(90deg,var(--card2),var(--card));}
.panel-title{font-size:12px;font-weight:700;color:var(--text);display:flex;align-items:center;gap:7px;}
.pt-dot{width:7px;height:7px;border-radius:50%;background:var(--orange);box-shadow:0 0 5px var(--orange);}

/* TABLE */
.tbl-wrap{overflow-x:auto;}
.tbl-wrap::-webkit-scrollbar{height:3px;}
.tbl-wrap::-webkit-scrollbar-thumb{background:var(--border2);}
.data-tbl{width:100%;border-collapse:collapse;min-width:700px;}
.data-tbl thead tr{background:linear-gradient(90deg,var(--orange),var(--orange-dk));}
.data-tbl thead th{padding:9px 12px;font-size:10px;font-weight:700;color:rgba(255,255,255,.9);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap;border-right:1px solid rgba(255,255,255,.1);}
.data-tbl thead th:last-child{border-right:none;}
.data-tbl tbody tr{border-bottom:1px solid var(--border);transition:background .1s;}
.data-tbl tbody tr:hover{background:rgba(255,255,255,.025);}
.data-tbl tbody td{padding:9px 12px;font-size:11px;color:var(--text2);vertical-align:middle;}
.td-id{color:var(--text3);font-size:10px;font-family:monospace;}
.td-name{color:var(--text);font-weight:600;}
.td-user{color:var(--text2);}
.td-email{color:#88bbff;font-size:10px;}
.td-date{color:var(--text3);font-size:10px;}
.td-empty{text-align:center;color:var(--text3);padding:28px!important;}

/* Role badges */
.role-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:20px;font-size:10px;font-weight:700;letter-spacing:.3px;}
.rb-admin  {background:rgba(153,102,255,.15);color:#cc99ff;border:1px solid rgba(153,102,255,.2);}
.rb-cashier{background:rgba(255,136,0,.15);color:var(--orange-lt);border:1px solid rgba(255,136,0,.2);}
.rb-staff  {background:rgba(0,200,83,.15);color:#66dd88;border:1px solid rgba(0,200,83,.2);}
.rb-other  {background:rgba(154,163,188,.1);color:var(--text3);border:1px solid var(--border);}

/* Avatar */
.user-avatar{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--orange),var(--orange-dk));display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;color:white;flex-shrink:0;margin-right:7px;}
.user-cell{display:flex;align-items:center;}

/* Buttons */
.btn{padding:6px 14px;border:none;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:5px;text-decoration:none;transition:all .15s;white-space:nowrap;}
.btn:hover{filter:brightness(1.1);transform:translateY(-1px);}
.btn-orange{background:linear-gradient(135deg,var(--orange),var(--orange-dk));color:white;}
.btn-red   {background:linear-gradient(135deg,var(--red),#aa1111);color:white;}
.btn-dark  {background:var(--bg3);border:1px solid var(--border);color:var(--text2);}
.btn-dark:hover{background:var(--border2);filter:none;transform:none;}
.btn-blue  {background:linear-gradient(135deg,var(--blue),#1a4fa0);color:white;}
.btn-green {background:linear-gradient(135deg,var(--green),#007a2e);color:white;}
.btn-sm    {padding:3px 9px;font-size:10px;}

/* MODAL */
.modal-overlay{display:none;position:fixed;inset:0;z-index:9000;align-items:center;justify-content:center;}
.modal-overlay.show{display:flex;}
.modal-box{background:var(--card2);border:1px solid var(--border2);border-radius:12px;overflow:hidden;box-shadow:0 24px 70px rgba(0,0,0,.8);animation:mfade .2s ease;}
@keyframes mfade{from{opacity:0;transform:scale(.95) translateY(-8px);}to{opacity:1;transform:none;}}
.modal-title-bar{background:linear-gradient(135deg,var(--orange),var(--orange-dk));padding:12px 16px;display:flex;align-items:center;justify-content:space-between;}
.modal-title-bar span{font-weight:700;font-size:13px;color:white;}
.mclose{background:rgba(0,0,0,.2);color:white;border:none;border-radius:4px;width:26px;height:26px;font-size:14px;cursor:pointer;font-weight:700;display:flex;align-items:center;justify-content:center;}
.mclose:hover{background:rgba(0,0,0,.5);}
.modal-body{padding:18px 20px;overflow-y:auto;}
.modal-foot{padding:10px 20px;border-top:1px solid var(--border);display:flex;gap:8px;justify-content:flex-end;}

/* Edit & Signup modal */
.edit-modal-box{width:90%;max-width:480px;}
.mfg{display:flex;flex-direction:column;gap:4px;margin-bottom:12px;}
.mfg label{font-size:10px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;}
.mfg input,.mfg select{background:var(--bg3);border:1.5px solid var(--border);color:var(--text);border-radius:6px;padding:8px 11px;font-size:12px;width:100%;transition:border-color .15s;}
.mfg input:focus,.mfg select:focus{outline:none;border-color:var(--orange);background:rgba(255,136,0,.03);}
.mfg input::placeholder{color:var(--text3);}
.mfg select option{background:var(--card2);}

/* Password wrap */
.pw-wrap{position:relative;}
.pw-wrap input{padding-right:36px;}
.pw-toggle{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text3);cursor:pointer;font-size:14px;transition:color .15s;}
.pw-toggle:hover{color:var(--orange);}

/* ═══════════════════════════════════ RESPONSIVE USER MANAGEMENT (Mobile & Tablet) ══════════════════════════════════ */
@media (max-width: 768px) {
  .page-hero { flex-direction: column; align-items: flex-start; gap: 12px; }
  .page-hero h2 { font-size: 18px; }
  .page-hero .btn { width: 100%; justify-content: center; padding: 8px; }
  .stat-grid { grid-template-columns: repeat(2, 1fr); gap: 6px; margin-bottom: 12px; }
  .stat-tile { padding: 10px; }
  .st-icon { font-size: 16px; margin-bottom: 2px; }
  .st-label { font-size: 8px; }
  .st-val { font-size: 16px; }
  .action-bar { flex-direction: column; align-items: stretch; gap: 10px; margin-bottom: 12px; }
  .search-wrap { max-width: 100%; width: 100%; }
  .search-wrap input { padding: 8px 10px; font-size: 12px; }
  .search-wrap button { padding: 8px 10px; }
  .filter-tabs { display: flex; overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; padding-bottom: 4px; gap: 6px; }
  .filter-tabs::-webkit-scrollbar { display: none; }
  .filter-tab { flex-shrink: 0; padding: 6px 12px; font-size: 11px; }
  .data-tbl thead th, .data-tbl tbody td { padding: 6px 6px; font-size: 10px; }
  .user-avatar { width: 26px; height: 26px; font-size: 11px; margin-right: 6px; }
  .td-name { font-size: 11px; }
  .role-badge { padding: 2px 6px; font-size: 9px; }
  .btn-sm { padding: 3px 6px; font-size: 9px; }
  .modal-box { width: 95% !important; max-width: 95vw !important; }
  .edit-modal-box { max-width: 95vw !important; }
  .modal-body { padding: 14px !important; }
  .mfg { margin-bottom: 10px; }
  .mfg label { font-size: 9px; }
  .mfg input, .mfg select { padding: 8px 10px; font-size: 12px; }
  .modal-foot { padding: 10px 14px !important; gap: 6px !important; }
  .modal-foot .btn { flex: 1; justify-content: center; }
}

@media (max-width: 480px) {
  .data-tbl thead th, .data-tbl tbody td { padding: 4px 4px; font-size: 9px; }
  .stat-grid { gap: 4px; }
  .stat-tile { padding: 8px 6px; }
  .st-icon { font-size: 14px; }
  .st-label { font-size: 7px; letter-spacing: 0.5px; }
  .st-val { font-size: 14px; }
}

@media (max-width: 768px) {
  .swal2-popup { width: 85% !important; max-width: 320px !important; padding: 16px 12px !important; }
  .swal2-title { font-size: 14px !important; margin: 0 0 8px 0 !important; }
  .swal2-html-container, .swal2-content { font-size: 11px !important; margin: 0 0 12px 0 !important; padding: 0 4px !important; }
  .swal2-actions { margin-top: 8px !important; gap: 6px !important; }
  .swal2-confirm, .swal2-cancel { font-size: 11px !important; padding: 8px 12px !important; min-width: 0 !important; }
  .swal2-icon { width: 50px !important; height: 50px !important; margin: 0 auto 10px !important; }
  .swal2-icon.swal2-warning { border-width: 3px !important; }
}
</style>

<!-- Include Admin Header -->
<?php include('../include/admin_header.php'); ?>

<!-- MAIN CONTENT -->
<div class="main" id="mainContent">

  <div class="page-hero">
    <div>
      <h2>👥 User Management</h2>
      <p><?= $totalCount ?> users registered in the system</p>
    </div>
    <button class="btn btn-orange" onclick="openSignupModal()">➕ Add New User</button>
  </div>

  <!-- Stat tiles -->
  <div class="stat-grid">
    <div class="stat-tile" onclick="filterByRole('all',this)">
      <div class="st-icon">👥</div>
      <div class="st-label">All Users</div>
      <div class="st-val orange"><?= $totalCount ?></div>
    </div>
    <div class="stat-tile" onclick="filterByRole('admin',this)">
      <div class="st-icon">🛡</div>
      <div class="st-label">Admins</div>
      <div class="st-val purple"><?= $adminCount ?></div>
    </div>
    <div class="stat-tile" onclick="filterByRole('cashier',this)">
      <div class="st-icon">💳</div>
      <div class="st-label">Cashiers</div>
      <div class="st-val orange"><?= $cashierCount ?></div>
    </div>
    <div class="stat-tile" onclick="filterByRole('staff',this)">
      <div class="st-icon">👔</div>
      <div class="st-label">Staff</div>
      <div class="st-val green"><?= $staffCount ?></div>
    </div>
  </div>

  <!-- Action bar -->
  <div class="action-bar">
    <div class="search-wrap">
      <input type="text" id="searchInput" placeholder="🔍 Search users…" oninput="searchTable()">
      <button onclick="clearSearch()">✕</button>
    </div>

    <!-- Role filter tabs -->
    <div class="filter-tabs">
      <div class="filter-tab active" data-role="all"      onclick="filterByRole('all',null,this)">All</div>
      <div class="filter-tab"        data-role="admin"    onclick="filterByRole('admin',null,this)">🛡 Admin</div>
      <div class="filter-tab"        data-role="cashier"  onclick="filterByRole('cashier',null,this)">💳 Cashier</div>
      <div class="filter-tab"        data-role="staff"    onclick="filterByRole('staff',null,this)">👔 Staff</div>
    </div>
  </div>

  <!-- User table -->
  <div class="panel">
    <div class="panel-header">
      <div class="panel-title">
        <div class="pt-dot"></div>
        All Users
        <span id="shownCount" style="background:var(--bg3);color:var(--text3);border-radius:10px;padding:1px 8px;font-size:10px;"><?= $totalCount ?></span>
      </div>
      <span style="font-size:10px;color:var(--text3);"><?= date('F j, Y') ?></span>
    </div>
    <div style="padding:0;">
      <div class="tbl-wrap">
        <table class="data-tbl" id="userTable">
          <thead>
            <tr>
              <th>#</th>
              <th>User</th>
              <th>Email</th>
              <th>Role</th>
              <th>Created</th>
              <th style="text-align:center;">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($allUsers as $u):
            $initials = strtoupper(substr($u['fullname']??$u['username'],0,1));
            $roleBadge = match($u['type']) {
                'admin'   => ['rb-admin',  '🛡 Admin'],
                'cashier' => ['rb-cashier','💳 Cashier'],
                'staff'   => ['rb-staff',  '👔 Staff'],
                default   => ['rb-other',  $u['type']],
            };
          ?>
          <tr data-role="<?= htmlspecialchars($u['type']) ?>">
            <td class="td-id"><?= $u['id'] ?></td>
            <td>
              <div class="user-cell">
                <div class="user-avatar"><?= $initials ?></div>
                <div>
                  <div class="td-name"><?= htmlspecialchars($u['fullname']) ?></div>
                  <div style="color:var(--text3);font-size:10px;">@<?= htmlspecialchars($u['username']) ?></div>
                </div>
              </div>
            </td>
            <td class="td-email"><?= htmlspecialchars($u['email']) ?></td>
            <td><span class="role-badge <?= $roleBadge[0] ?>"><?= $roleBadge[1] ?></span></td>
            <td class="td-date"><?= date('M j, Y g:i A',strtotime($u['created_at'])) ?></td>
            <td style="text-align:center;white-space:nowrap;">
              <button class="btn btn-blue btn-sm edit-btn"
                      data-user='<?= htmlspecialchars(json_encode($u),ENT_QUOTES) ?>'>✏ Edit</button>
              <a class="btn btn-red btn-sm"
                 href="user.php?delete=<?= $u['id'] ?>"
                 onclick="return confirmDelete(event,this)">🗑</a>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if(empty($allUsers)): ?>
          <tr><td colspan="6" class="td-empty">No users found.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div><!-- end main -->

<!-- Include Admin Footer -->
<?php include('../include/admin_footer.php'); ?>

<!-- ═══════ ADD USER MODAL (Direct Form) ═══════ -->
<div class="modal-overlay" id="signupModal">
  <div class="modal-box edit-modal-box">
    <div class="modal-title-bar">
      <span>➕ Add New User</span>
      <button class="mclose" onclick="closeSignupModal()">✕</button>
    </div>
    <form method="POST" id="signupForm" novalidate autocomplete="off">
      <input type="hidden" name="registration" value="true">
      <div class="modal-body" style="max-height: 65vh; overflow-y: auto;">
        
        <?php if (!empty($regErrorMessages)): ?>
          <div style="background:rgba(255,68,68,.1);border:1px solid rgba(255,68,68,.3);border-radius:6px;padding:10px 12px;font-size:12px;color:#ff8888;margin-bottom:15px;">
            <strong>⚠ Registration failed:</strong>
            <ul style="margin:4px 0 0;padding-left:16px;">
              <?php foreach ($regErrorMessages as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <div class="mfg">
          <label>Username *</label>
          <input type="text" name="username" id="reg_username" required minlength="4" maxlength="30" pattern="[a-zA-Z0-9_]+" placeholder="Min. 4 chars, letters/numbers/_">
        </div>

        <div class="mfg">
          <label>Full Name *</label>
          <input type="text" name="fullname" id="reg_fullname" required minlength="2" maxlength="100" placeholder="Enter full name">
        </div>

        <div class="mfg">
          <label>Email *</label>
          <input type="email" name="email" id="reg_email" required maxlength="100" placeholder="Enter email">
        </div>

        <div class="mfg">
          <label>Role *</label>
          <select name="type" id="reg_type" required>
            <option value="">— Select Role —</option>
            <option value="cashier">💳 Cashier</option>
            <option value="staff">👔 Staff</option>
            <option value="admin">🛡 Admin</option>
          </select>
        </div>

        <div class="mfg">
          <label>Password *</label>
          <div class="pw-wrap">
            <input type="password" name="password" id="reg_password" required placeholder="Enter password">
            <button type="button" class="pw-toggle" onclick="togglePw('reg_password', this)">👁</button>
          </div>
        </div>

        <div class="mfg">
          <label>Confirm Password *</label>
          <div class="pw-wrap">
            <input type="password" name="confirm_password" id="reg_confirm_password" required placeholder="Repeat password">
            <button type="button" class="pw-toggle" onclick="togglePw('reg_confirm_password', this)">👁</button>
          </div>
          <div id="pwMatchMsg" style="font-size:10px; margin-top:4px; color:var(--text3);"></div>
        </div>

        <div class="mfg">
          <label>Registration Key *</label>
          <input type="password" name="registration_key" id="reg_key" required placeholder="Enter authorisation key">
        </div>

      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-dark" onclick="closeSignupModal()">Cancel</button>
        <button type="submit" class="btn btn-orange" id="signupSubmitBtn">➕ Create Account</button>
      </div>
    </form>
  </div>
</div>

<!-- ═══════ EDIT USER MODAL ═══════ -->
<div class="modal-overlay" id="editModal">
  <div class="modal-box edit-modal-box">
    <div class="modal-title-bar">
      <span>✏ Edit User</span>
      <button class="mclose" onclick="closeModal('editModal')">✕</button>
    </div>
    <form method="POST" id="editForm">
      <input type="hidden" name="edit_user" value="1">
      <input type="hidden" name="id" id="editId">
      <div class="modal-body" style="max-height:70vh;overflow-y:auto;">
        <div class="mfg">
          <label>Username *</label>
          <input type="text" name="username" id="editUsername" required placeholder="Username">
        </div>
        <div class="mfg">
          <label>Full Name *</label>
          <input type="text" name="fullname" id="editFullname" required placeholder="Full name">
        </div>
        <div class="mfg">
          <label>Email *</label>
          <input type="email" name="email" id="editEmail" required placeholder="email@example.com">
        </div>
        <div class="mfg">
          <label>Role *</label>
          <select name="type" id="editType" required>
            <option value="admin">🛡 Admin</option>
            <option value="cashier">💳 Cashier</option>
            <option value="staff">👔 Staff</option>
          </select>
        </div>
        <div class="mfg">
          <label>New Password <span style="color:var(--text3);font-weight:400;text-transform:none;">(leave blank to keep)</span></label>
          <div class="pw-wrap">
            <input type="password" name="password" id="editPassword" placeholder="••••••••">
            <button type="button" class="pw-toggle" onclick="togglePw('editPassword', this)">👁</button>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-dark" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-orange">💾 Update User</button>
      </div>
    </form>
  </div>
</div>
<script>
/* Session flash */
<?php if(isset($_SESSION['swal'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(() => {
        if (typeof showCustomAlert === 'function') {
            showCustomAlert('<?= addslashes($_SESSION['swal']['title']) ?>', '<?= addslashes($_SESSION['swal']['text']) ?>', '<?= $_SESSION['swal']['type'] ?>');
        }
    }, 100);
});
<?php unset($_SESSION['swal']); endif; ?>

/* Modal helpers */
function closeModal(id){document.getElementById(id).classList.remove('show');}

/* Modal helpers */
function closeModal(id){document.getElementById(id).classList.remove('show');}
document.querySelectorAll('.modal-overlay').forEach(m=>m.addEventListener('click',function(e){if(e.target===this)this.classList.remove('show');}));

/* Signup modal */
function openSignupModal(){
  document.getElementById('signupForm').reset();
  document.getElementById('pwMatchMsg').textContent = '';
  document.getElementById('signupModal').classList.add('show');
}
function closeSignupModal(){
  document.getElementById('signupModal').classList.remove('show');
}

/* Edit modal */
document.querySelectorAll('.edit-btn').forEach(btn=>{
  btn.addEventListener('click',function(){
    const u=JSON.parse(this.dataset.user);
    document.getElementById('editId').value=u.id;
    document.getElementById('editUsername').value=u.username;
    document.getElementById('editFullname').value=u.fullname;
    document.getElementById('editEmail').value=u.email;
    document.getElementById('editType').value=u.type;
    document.getElementById('editPassword').value='';
    document.getElementById('editModal').classList.add('show');
  });
});

/* Password toggle */
function togglePw(id, btn){
  const inp = document.getElementById(id);
  if(inp.type === 'password'){
    inp.type = 'text';
    btn.textContent = '🙈';
  } else {
    inp.type = 'password';
    btn.textContent = '👁';
  }
}

/* Password match check for signup */
const regPwField = document.getElementById('reg_password');
const regConfField = document.getElementById('reg_confirm_password');
const pwMatchMsg = document.getElementById('pwMatchMsg');

if (regConfField && regPwField && pwMatchMsg) {
  function checkPwMatch() {
    const pw = regPwField.value;
    const conf = regConfField.value;
    if (!conf) {
      pwMatchMsg.textContent = '';
      pwMatchMsg.style.color = 'var(--text3)';
    } else if (pw === conf) {
      pwMatchMsg.textContent = '✓ Passwords match';
      pwMatchMsg.style.color = '#4dff88';
    } else {
      pwMatchMsg.textContent = '✗ Passwords do not match';
      pwMatchMsg.style.color = '#ff8888';
    }
  }
  regConfField.addEventListener('input', checkPwMatch);
  regPwField.addEventListener('input', checkPwMatch);
}

/* Delete confirm */
function confirmDelete(e,el){
  e.preventDefault();
  const url = el.getAttribute('href');
  const row = el.closest('tr');
  const name = row.querySelector('.td-name')?.textContent || 'this user';
  
  showCustomConfirm(
    'Delete User?', 
    `Delete <strong style="color:#ffaa44;">${name}</strong>? This cannot be undone.`, 
    () => { window.location.href = url; },
    true // isHtml = true
  );
  return false;
}

/* Search */
function searchTable(){
  const q=document.getElementById('searchInput').value.toUpperCase();
  updateVisible(q, currentRole);
}
function clearSearch(){
  document.getElementById('searchInput').value='';
  updateVisible('', currentRole);
}

/* Role filter */
let currentRole='all';
function filterByRole(role, tile, tab){
  currentRole=role;
  // Update tiles
  document.querySelectorAll('.stat-tile').forEach(t=>t.classList.remove('active-filter'));
  if(tile) tile.classList.add('active-filter');
  // Update tabs
  document.querySelectorAll('.filter-tab').forEach(t=>t.classList.remove('active'));
  if(tab) tab.classList.add('active');
  else {
    // sync tab if called from tile
    document.querySelectorAll('.filter-tab').forEach(t=>{ if(t.dataset.role===role) t.classList.add('active'); });
  }
  updateVisible(document.getElementById('searchInput').value.toUpperCase(), role);
}

function updateVisible(q, role){
  let visible=0;
  document.querySelectorAll('#userTable tbody tr').forEach(row=>{
    const matchRole = role==='all' || row.dataset.role===role;
    const matchQ    = !q || row.innerText.toUpperCase().includes(q);
    const show      = matchRole && matchQ;
    row.style.display = show ? '' : 'none';
    if(show) visible++;
  });
  document.getElementById('shownCount').textContent=visible;
}
</script>
</body>
</html>