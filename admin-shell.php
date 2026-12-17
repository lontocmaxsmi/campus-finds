<?php
declare(strict_types=1);

function campus_admin_navigation(string $active): void
{
    $links = [
        'overview' => ['admin-dashboard.php', '▦', 'Overview'],
        'browse' => ['browse-items.php', '⌕', 'Lost & found'],
        'claims' => ['admin-claims.php', '♧', 'Ownership claims'],
        'history' => ['admin-history.php', '◷', 'Item history'],
        'accounts' => ['admin-accounts.php', '♙', 'Admin accounts'],
        'admin-activity' => ['admin-activity.php', '◷', 'Admin activity'],
        'monthly-report' => ['admin-monthly-report.php', '▤', 'Monthly & Weekly Reports'],
        'report' => ['report-item.php', '＋', 'Report an item'],
        'tracking' => ['track-item.php', '⌁', 'Track ticket'],
    ];
    $currentUser = campus_current_user();
    $isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';
    if (!$isSuperAdmin) {
        unset($links['accounts'], $links['admin-activity']);
    }
    ?>
    <aside class="dashboard-sidebar">
      <a class="brand" href="admin-dashboard.php" aria-label="Lost and Found administration overview">
        <img class="brand-logo" src="assets/cvsu-logo-transparent.png" alt="CvSU logo">
        <span class="brand-copy">
          <span class="brand-name">CvSU <span class="dashboard-campus-tag">Cavite City</span></span>
          <span class="brand-caption">Cavite State University<br>Cavite City Campus</span>
        </span>
      </a>
      <div class="dashboard-nav-group">
        <a class="dashboard-product" href="admin-dashboard.php">
          <strong class="dashboard-system-name">Campus Finds</strong>
          <span><?= $isSuperAdmin ? 'Super Admin Control Center' : 'School Administration' ?></span>
        </a>
        <div class="admin-workspace-card">
          <span class="admin-workspace-icon" aria-hidden="true">✦</span>
          <span>
            <strong><?= $isSuperAdmin ? 'Privileged workspace' : 'Admin workspace' ?></strong>
            <small><?= $isSuperAdmin ? 'Access, activity, and governance' : 'Reports, claims, and review' ?></small>
          </span>
        </div>
        <p class="dashboard-nav-label">Campus administration</p>
        <nav class="dashboard-nav" aria-label="Admin navigation">
          <?php foreach ($links as $key => [$url, $icon, $label]): ?>
            <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"<?= $active === $key ? ' class="active" aria-current="page"' : '' ?>>
              <span aria-hidden="true"><?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?></span>
              <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>
      <div class="dashboard-sidebar-bottom">
        <div class="dashboard-tip">
          <span aria-hidden="true">✧</span>
          <strong>Trusted access. Responsible care.</strong>
          <p>Student details and ownership evidence are private. Review them only when needed.</p>
        </div>
        <a class="dashboard-help" href="admin-claims.php">Review ownership claims</a>
      </div>
    </aside>
    <?php
}

function campus_admin_topbar(array $user, string $csrfToken, bool $showNotifications = false): void
{
    $name = trim($user['first_name'] . ' ' . $user['last_name']);
    $initial = function_exists('mb_substr') ? mb_substr($name, 0, 1, 'UTF-8') : substr($name, 0, 1);
    $initial = function_exists('mb_strtoupper') ? mb_strtoupper($initial, 'UTF-8') : strtoupper($initial);
    ?>
    <header class="dashboard-topbar">
      <span class="dashboard-campus-name"><span class="mini-seal" aria-hidden="true">Cv</span> Cavite City Campus <span class="portal-pill"><?= ($user['role'] ?? '') === 'super_admin' ? 'Super Admin' : 'School Admin' ?></span></span>
      <div class="dashboard-user">
        <?php if ($showNotifications): ?>
          <div class="admin-notifications">
            <button type="button" class="admin-notification-button" id="admin-notification-toggle" aria-label="Recent activity notifications" aria-expanded="false" aria-controls="admin-notification-panel">
              <span aria-hidden="true">♧</span>
              <span class="admin-notification-count" id="admin-notification-count">0</span>
            </button>
            <section class="admin-notification-panel" id="admin-notification-panel" aria-label="Recent activity" hidden>
              <div class="admin-notification-heading">
                <strong>Recent activity</strong>
                <span>Latest reports and claims</span>
              </div>
              <div class="admin-notification-list" id="admin-notification-list" aria-live="polite"></div>
            </section>
          </div>
        <?php endif; ?>
        <span class="user-avatar" aria-hidden="true"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span>
        <span class="user-name"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?><small>Cavite City Campus</small></span>
        <button type="button" class="logout-link" data-logout data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">Log out</button>
      </div>
    </header>
    <script>
      document.addEventListener("click", (event) => {
        const logoutButton = event.target instanceof Element
          ? event.target.closest("[data-logout]")
          : null;
        if (logoutButton && !window.confirm("Are you sure you want to log out?")) {
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      }, true);
    </script>
    <script src="chatbot.js" defer></script>
    <?php
}
?>
