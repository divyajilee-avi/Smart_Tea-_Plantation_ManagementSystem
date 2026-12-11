<?php
ob_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_check.php';
$pageTitle  = isset($pageTitle)  ? $pageTitle . ' | ' . APP_SHORT : APP_NAME;
$activePage = $activePage ?? '';
$role       = $currentUser['role'];

// Unread notifications count
$unreadNotif = 0;
try {
    $unreadNotif = (int)(dbOne("SELECT COUNT(*) AS c FROM notifications WHERE user_id=? AND is_read=0", [$currentUser['id']])['c'] ?? 0);
} catch(Exception $e){}

// Pending complaints for FactoryAdmin
$pendingComplaints = 0;
try {
    if ($role === 'FactoryAdmin' && currentFactoryId()) {
        $pendingComplaints = (int)(dbOne("SELECT COUNT(*) AS c FROM owner_complaints WHERE factory_id=? AND status IN ('submitted','under_investigation')", [currentFactoryId()])['c'] ?? 0);
    }
} catch(Exception $e){}

// Role badge config
$roleMeta = [
    'Admin'               => ['icon'=>'👑','badge'=>'danger',  'label'=>'System Admin'],
    'Owner'               => ['icon'=>'🏢','badge'=>'primary', 'label'=>'Tea Owner'],
    'FactoryAdmin'        => ['icon'=>'🏭','badge'=>'warning', 'label'=>'Factory Admin'],
    'AgriculturalOfficer' => ['icon'=>'🌱','badge'=>'success', 'label'=>'Agri Officer'],
];
$rm = $roleMeta[$role] ?? ['icon'=>'👤','badge'=>'secondary','label'=>$role];

// Active page helpers
function sbActive(string $page): string {
    global $activePage;
    return $activePage === $page ? 'active' : '';
}
function sbParentOpen(array $children): string {
    global $activePage;
    return in_array($activePage, $children) ? 'open' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/sidebar.css">
</head>
<body>

<div id="layout-wrapper">

<!-- ═══════════════════════════════════
     SIDEBAR
═══════════════════════════════════ -->
<nav id="sidebar">

  <!-- Brand -->
  <a href="<?= APP_URL ?>/pages/dashboard/index.php" class="sb-brand">
    <div class="sb-brand-icon">🍃</div>
    <div class="sb-brand-text">
      <div class="sb-brand-name"><?= APP_SHORT ?></div>
      <div class="sb-brand-sub">Multi-Factory System</div>
    </div>
  </a>

  <!-- Arrow Toggle (desktop only) -->
  <div id="sb-toggle"
       title="Minimize / Expand sidebar"
       onclick="(function(){var w=document.getElementById('layout-wrapper');w.classList.toggle('sb-mini');localStorage.setItem('sb-mini',w.classList.contains('sb-mini')?'1':'0');})()">
    <i class="bi bi-chevron-left"></i>
  </div>

  <!-- Nav -->
  <div class="sb-nav" style="flex:1;min-height:0;overflow-y:auto;overflow-x:hidden;">

    <!-- Dashboard -->
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/dashboard/index.php"
         class="sb-link <?= sbActive('dashboard') ?>"
         data-tip="Dashboard">
        <div class="sb-icon"><i class="bi bi-speedometer2"></i></div>
        <span class="sb-label">Dashboard</span>
      </a>
    </div>

    <!-- Plantations — all roles -->
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/plantation/index.php"
         class="sb-link <?= sbActive('plantation') ?>"
         data-tip="Plantations">
        <div class="sb-icon"><i class="bi bi-geo-alt-fill"></i></div>
        <span class="sb-label"><?= hasRole('Owner') ? 'My Plantations' : 'Plantations' ?></span>
      </a>
    </div>

    <!-- Factory Prices — Admin + Owner -->
    <?php if (hasRole('Admin','Owner')): ?>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/owner/prices.php"
         class="sb-link <?= sbActive('factory_prices') ?>"
         data-tip="Factory Prices">
        <div class="sb-icon"><i class="bi bi-tags"></i></div>
        <span class="sb-label">Factory Prices</span>
      </a>
    </div>
    <?php endif; ?>

    <!-- ── MY ACCOUNT (Owner) ── -->
    <?php if (hasRole('Owner','Admin')): ?>
    <div class="sb-section">My Account</div>

    <?php if (hasRole('Owner')): ?>
    <!-- My Factories (single link) -->
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/owner/my_factories.php"
         class="sb-link <?= sbActive('my_factories') ?>"
         data-tip="My Factories">
        <div class="sb-icon"><i class="bi bi-building"></i></div>
        <span class="sb-label">My Factories</span>
      </a>
    </div>
    <?php endif; ?>

    <!-- My Account dropdown -->
    <div class="sb-item <?= sbParentOpen(['plantation','my_deliveries','my_bills','my_payments','my_credits','factory_prices']) ?>">
      <div class="sb-link-row">
        <div class="sb-link-part <?= in_array($activePage,['plantation','my_deliveries','my_bills','my_payments','my_credits','factory_prices']) ? 'active' : '' ?>"
             data-tip="My Account">
          <div class="sb-icon"><i class="bi bi-person-circle"></i></div>
          <span class="sb-label">My Account</span>
        </div>
        <button type="button" class="sb-arrow-btn" data-toggle="dropdown" aria-label="Toggle My Account menu">
          <i class="bi bi-chevron-right sb-arrow"></i>
        </button>
      </div>
      <div class="sb-dropdown <?= sbParentOpen(['plantation','my_deliveries','my_bills','my_payments','my_credits','factory_prices']) ? 'open' : '' ?>">
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/plantation/index.php"
             class="sb-link <?= sbActive('plantation') ?>" data-tip="Plantations">
            <div class="sb-icon"><i class="bi bi-geo-alt"></i></div>
            <span class="sb-label">My Plantations</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/owner/deliveries.php"
             class="sb-link <?= sbActive('my_deliveries') ?>" data-tip="Deliveries">
            <div class="sb-icon"><i class="bi bi-truck"></i></div>
            <span class="sb-label">Delivery Records</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/owner/bills.php"
             class="sb-link <?= sbActive('my_bills') ?>" data-tip="Bills">
            <div class="sb-icon"><i class="bi bi-receipt"></i></div>
            <span class="sb-label">Monthly Bills</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/owner/payments.php"
             class="sb-link <?= sbActive('my_payments') ?>" data-tip="Payments">
            <div class="sb-icon"><i class="bi bi-cash-coin"></i></div>
            <span class="sb-label">Payments</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/owner/credits.php"
             class="sb-link <?= sbActive('my_credits') ?>" data-tip="Credits">
            <div class="sb-icon"><i class="bi bi-credit-card"></i></div>
            <span class="sb-label">Credit & Advances</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/owner/prices.php"
             class="sb-link <?= sbActive('factory_prices') ?>" data-tip="Prices">
            <div class="sb-icon"><i class="bi bi-tags"></i></div>
            <span class="sb-label">Factory Prices</span>
          </a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── FACTORY (FactoryAdmin / Admin) ── -->
    <?php if (hasRole('FactoryAdmin','Admin')): ?>
    <div class="sb-section">Factory</div>

    <?php if (hasRole('Admin')): ?>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/factory/index.php"
         class="sb-link <?= sbActive('factories') ?>" data-tip="Factories">
        <div class="sb-icon"><i class="bi bi-building-fill"></i></div>
        <span class="sb-label">All Factories</span>
      </a>
    </div>
    <?php endif; ?>

    <!-- Factory dropdown -->
    <?php $factoryPages = ['factory_owners','collections','billing','factory_payments','factory_fertilizer','factory_credits','tea_prices','factory_complaints','offers','factory_reports']; ?>
    <div class="sb-item <?= sbParentOpen($factoryPages) ?>">
      <div class="sb-link-row">
        <div class="sb-link-part <?= in_array($activePage,$factoryPages) ? 'active' : '' ?>"
             data-tip="Factory">
          <div class="sb-icon"><i class="bi bi-factory"></i></div>
          <span class="sb-label">Factory</span>
        </div>
        <button type="button" class="sb-arrow-btn" data-toggle="dropdown" aria-label="Toggle Factory menu">
          <i class="bi bi-chevron-right sb-arrow"></i>
        </button>
      </div>
      <div class="sb-dropdown <?= sbParentOpen($factoryPages) ? 'open' : '' ?>">
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/owners.php"
             class="sb-link <?= sbActive('factory_owners') ?>" data-tip="Owners">
            <div class="sb-icon"><i class="bi bi-people-fill"></i></div>
            <span class="sb-label">Registered Owners</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/collections.php"
             class="sb-link <?= sbActive('collections') ?>" data-tip="Collections">
            <div class="sb-icon"><i class="bi bi-basket-fill"></i></div>
            <span class="sb-label">Leaf Collections</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/billing.php"
             class="sb-link <?= sbActive('billing') ?>" data-tip="Billing">
            <div class="sb-icon"><i class="bi bi-file-earmark-text"></i></div>
            <span class="sb-label">Monthly Billing</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/payments.php"
             class="sb-link <?= sbActive('factory_payments') ?>" data-tip="Payments">
            <div class="sb-icon"><i class="bi bi-cash-stack"></i></div>
            <span class="sb-label">Payments</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/fertilizer.php"
             class="sb-link <?= sbActive('factory_fertilizer') ?>" data-tip="Fertilizer">
            <div class="sb-icon"><i class="bi bi-bag-fill"></i></div>
            <span class="sb-label">Fertilizer</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/credits.php"
             class="sb-link <?= sbActive('factory_credits') ?>" data-tip="Credits">
            <div class="sb-icon"><i class="bi bi-wallet2"></i></div>
            <span class="sb-label">Credit & Advances</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/prices.php"
             class="sb-link <?= sbActive('tea_prices') ?>" data-tip="Prices">
            <div class="sb-icon"><i class="bi bi-currency-exchange"></i></div>
            <span class="sb-label">Tea Prices</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/complaints.php"
             class="sb-link <?= sbActive('factory_complaints') ?>" data-tip="Complaints">
            <div class="sb-icon"><i class="bi bi-chat-left-dots"></i></div>
            <span class="sb-label">Complaints
              <?php if ($pendingComplaints > 0): ?>
              <span class="sb-badge ms-1"><?= $pendingComplaints ?></span>
              <?php endif; ?>
            </span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/offers.php"
             class="sb-link <?= sbActive('offers') ?>" data-tip="Offers">
            <div class="sb-icon"><i class="bi bi-gift"></i></div>
            <span class="sb-label">Offers & Rates</span>
          </a>
        </div>
        <div class="sb-item">
          <a href="<?= APP_URL ?>/pages/factory/reports.php"
             class="sb-link <?= sbActive('factory_reports') ?>" data-tip="Reports">
            <div class="sb-icon"><i class="bi bi-graph-up"></i></div>
            <span class="sb-label">Factory Reports</span>
          </a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── AGRICULTURAL ── -->
    <div class="sb-section">Agricultural</div>

    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/disease/index.php"
         class="sb-link <?= sbActive('disease') ?>" data-tip="Disease Reports">
        <div class="sb-icon"><i class="bi bi-bug"></i></div>
        <span class="sb-label">Disease Reports</span>
      </a>
    </div>

    <?php if (hasRole('Owner')): ?>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/owner/fertilizer.php"
         class="sb-link <?= sbActive('owner_fertilizer') ?>" data-tip="Fertilizer">
        <div class="sb-icon"><i class="bi bi-leaf"></i></div>
        <span class="sb-label">Fertilizer Requests</span>
      </a>
    </div>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/owner/complaints.php"
         class="sb-link <?= sbActive('my_complaints') ?>" data-tip="Complaints">
        <div class="sb-icon"><i class="bi bi-chat-square-text"></i></div>
        <span class="sb-label">My Complaints</span>
      </a>
    </div>
    <?php endif; ?>

    <!-- ── SYSTEM ── -->
    <div class="sb-section">System</div>

    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/notifications/index.php"
         class="sb-link <?= sbActive('notifications') ?>" data-tip="Notifications">
        <div class="sb-icon"><i class="bi bi-bell"></i></div>
        <span class="sb-label">Notifications</span>
        <?php if ($unreadNotif > 0): ?>
        <span class="sb-badge"><?= $unreadNotif ?></span>
        <?php endif; ?>
      </a>
    </div>

    <?php if (hasRole('Admin','FactoryAdmin')): ?>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/reports/index.php"
         class="sb-link <?= sbActive('reports') ?>" data-tip="Reports">
        <div class="sb-icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
        <span class="sb-label">Reports</span>
      </a>
    </div>
    <?php endif; ?>

    <?php if (hasRole('Admin')): ?>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/users/index.php"
         class="sb-link <?= sbActive('users') ?>" data-tip="Users">
        <div class="sb-icon"><i class="bi bi-people"></i></div>
        <span class="sb-label">Users</span>
      </a>
    </div>
    <div class="sb-item">
      <a href="<?= APP_URL ?>/pages/settings/index.php"
         class="sb-link <?= sbActive('settings') ?>" data-tip="Settings">
        <div class="sb-icon"><i class="bi bi-gear"></i></div>
        <span class="sb-label">Settings</span>
      </a>
    </div>
    <?php endif; ?>

  </div><!-- end sb-nav -->

  <!-- Footer / User -->
  <div class="sb-footer">
    <div class="sb-user">
      <div class="sb-avatar"><?= strtoupper(substr($currentUser['name'],0,1)) ?></div>
      <div class="sb-user-info">
        <div class="sb-user-name"><?= htmlspecialchars($currentUser['name']) ?></div>
        <div class="sb-user-role"><?= $rm['icon'] ?> <?= $rm['label'] ?></div>
      </div>
      <a href="<?= APP_URL ?>/pages/auth/logout.php" class="sb-signout" title="Sign Out">
        <i class="bi bi-box-arrow-right"></i>
      </a>
    </div>
  </div>

</nav>
<!-- ═══ END SIDEBAR ═══ -->

<!-- ═══════════════════════════════════
     PAGE CONTENT
═══════════════════════════════════ -->
<div id="content-wrapper">

  <!-- Top Bar -->
  <div id="topbar">
    <!-- Mobile toggle -->
    <button id="mobile-toggle" onclick="STPFMS.toggleMobile()">
      <i class="bi bi-list"></i>
    </button>

    <!-- Breadcrumb -->
    <div class="topbar-breadcrumb">
      <strong><?= htmlspecialchars(explode(' | ', $pageTitle)[0]) ?></strong>
    </div>

    <!-- Actions -->
    <div class="topbar-actions">

      <!-- Notifications -->
      <a href="<?= APP_URL ?>/pages/notifications/index.php" class="topbar-btn" title="Notifications">
        <i class="bi bi-bell"></i>
        <?php if ($unreadNotif > 0): ?>
        <span class="topbar-notif-dot"></span>
        <?php endif; ?>
      </a>

      <div class="topbar-divider"></div>

      <!-- Profile dropdown -->
      <div class="dropdown">
        <div class="topbar-profile dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside">
          <div class="topbar-avatar"><?= strtoupper(substr($currentUser['name'],0,1)) ?></div>
          <div class="d-none d-md-block">
            <div class="topbar-name"><?= htmlspecialchars($currentUser['name']) ?></div>
            <div class="topbar-role"><?= $rm['icon'] ?> <?= $rm['label'] ?></div>
          </div>
        </div>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-1" style="min-width:200px;">
          <li class="px-3 py-2 border-bottom">
            <div class="fw-semibold small"><?= htmlspecialchars($currentUser['name']) ?></div>
            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($currentUser['email']) ?></div>
          </li>
          <li>
            <a class="dropdown-item small" href="<?= APP_URL ?>/pages/users/profile.php">
              <i class="bi bi-person me-2 text-success"></i>My Profile
            </a>
          </li>
          <li>
            <a class="dropdown-item small" href="<?= APP_URL ?>/pages/settings/index.php">
              <i class="bi bi-gear me-2 text-secondary"></i>Settings
            </a>
          </li>
          <li><hr class="dropdown-divider my-1"></li>
          <li>
            <a class="dropdown-item small text-danger" href="<?= APP_URL ?>/pages/auth/logout.php">
              <i class="bi bi-box-arrow-right me-2"></i>Sign Out
            </a>
          </li>
        </ul>
      </div>
    </div>
  </div>

  <!-- Main Content -->
  <main id="main-content">
