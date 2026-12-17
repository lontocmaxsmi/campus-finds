<?php
declare(strict_types=1);

function campus_student_sidebar(string $active, string $csrfToken, string $role = ''): void
{
    if ($role === '') {
        $sessionUser = campus_current_user();
        $role = (string) ($sessionUser['role'] ?? 'student');
    }
    $isStaff = $role === 'staff';
    $links = [
        'overview' => ['student-overview.php', '▦', 'Overview'],
        'browse' => ['browse-items.php?type=found', '⌕', 'View found items'],
        'report' => ['report-item.php', '＋', 'Report Items'],
        'reports' => ['my-reports.php', '▤', 'My reports & claims'],
        'tracking' => ['track-item.php', '⌁', 'Track ticket'],
        'history' => ['student-history.php', '◷', 'My history'],
        'profile' => ['student-profile.php', '♙', 'My profile'],
    ];
    unset($links['history']);
    ?>
    <aside class="dashboard-sidebar">
      <a class="brand" href="student-overview.php" aria-label="Lost and Found overview">
        <img class="brand-logo" src="assets/cvsu-logo-transparent.png" alt="CvSU logo">
        <span class="brand-copy">
          <span class="brand-name">CvSU <span class="dashboard-campus-tag">Cavite City</span></span>
          <span class="brand-caption">Cavite State University<br>Cavite City Campus</span>
        </span>
      </a>
      <div class="dashboard-nav-group">
        <a class="dashboard-product" href="student-overview.php">
          <strong class="dashboard-system-name">Campus Finds</strong>
          <span>Student &amp; Staff Portal</span>
        </a>
        <div class="student-workspace-card">
          <span class="student-workspace-icon" aria-hidden="true">+</span>
          <span>
            <strong><?= $isStaff ? 'Staff workspace' : 'Student workspace' ?></strong>
            <small>Reports, tracking, and safe returns</small>
          </span>
        </div>
        <p class="dashboard-nav-label">Campus services</p>
        <nav class="dashboard-nav" aria-label="Student and staff navigation">
          <?php foreach ($links as $key => [$url, $icon, $label]): ?>
            <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"<?= $active === $key ? ' class="active" aria-current="page"' : '' ?>>
              <span aria-hidden="true"><?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?></span>
              <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
            </a>
          <?php endforeach; ?>
          <button type="button" class="logout-link" data-logout data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <span aria-hidden="true">↪</span>
            Log out
          </button>
        </nav>
      </div>
      <div class="dashboard-sidebar-bottom">
        <div class="dashboard-tip">
          <span aria-hidden="true">✧</span>
          <strong>Safe returns, every time.</strong>
          <p>Ownership details stay private and are only shared with authorized staff.</p>
        </div>
        <a class="dashboard-help" href="mailto:studentaffairs@cvsu.edu.ph">Help &amp; campus guidelines</a>
      </div>
    </aside>
    <?php
}

function campus_student_topbar(array $user): void
{
    $name = trim($user['firstName'] . ' ' . $user['lastName']);
    $initial = function_exists('mb_substr') ? mb_substr($name, 0, 1, 'UTF-8') : substr($name, 0, 1);
    $initial = function_exists('mb_strtoupper') ? mb_strtoupper($initial, 'UTF-8') : strtoupper($initial);
    $portalLabel = ($user['role'] ?? '') === 'staff' ? 'Staff account' : 'Student account';
    ?>
    <header class="dashboard-topbar student-dashboard-topbar">
      <span class="dashboard-campus-name"><span class="mini-seal" aria-hidden="true">Cv</span> Cavite City Campus <span class="portal-pill"><?= htmlspecialchars($portalLabel, ENT_QUOTES, 'UTF-8') ?></span></span>
      <div class="student-topbar-actions">
        <div class="student-notifications">
        <button type="button" class="student-notification-button" id="student-notification-toggle" aria-label="New lost and found reports" aria-expanded="false" aria-controls="student-notification-panel">
          <span aria-hidden="true">♧</span>
          <span class="student-notification-count" id="student-notification-count" hidden>0</span>
        </button>
        <section class="student-notification-panel" id="student-notification-panel" aria-label="New reports" hidden>
          <div class="student-notification-heading">
            <strong>New reports</strong>
            <span>Latest lost and found items</span>
          </div>
          <div class="student-notification-list" id="student-notification-list" aria-live="polite"></div>
          <a class="student-notification-view-all" href="browse-items.php">View all reports</a>
        </section>
        </div>
        <div class="dashboard-user">
        <a class="dashboard-profile-link" href="student-profile.php" aria-label="Open account profile">
          <span class="user-avatar" id="user-avatar" aria-hidden="true"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span>
          <span class="user-name"><span id="user-name"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span><small id="user-program"><?= htmlspecialchars($user['program'] ?: 'Cavite City Campus', ENT_QUOTES, 'UTF-8') ?></small></span>
        </a>
        </div>
      </div>
    </header>
    <script>
      (() => {
        const toggle = document.querySelector("#student-notification-toggle");
        const panel = document.querySelector("#student-notification-panel");
        const count = document.querySelector("#student-notification-count");
        const list = document.querySelector("#student-notification-list");
        if (!toggle || !panel || !count || !list) return;

        const formatDate = (value) => {
          const date = new Date(String(value).replace(" ", "T"));
          return Number.isNaN(date.getTime()) ? "New report" : date.toLocaleDateString(undefined, { month: "short", day: "numeric" });
        };
        const loadNotifications = async () => {
          try {
            const response = await fetch("api.php?action=student-notifications", { credentials: "same-origin" });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || "Unable to load notifications.");
            const items = Array.isArray(result.items) ? result.items : [];
            list.replaceChildren();
            if (!items.length) {
              const empty = document.createElement("p");
              empty.className = "student-notification-empty";
              empty.textContent = "No new lost or found reports yet.";
              list.append(empty);
            }
            for (const item of items) {
              const link = document.createElement("a");
              link.className = "student-notification-item";
              link.href = `item-details.php?id=${encodeURIComponent(item.id)}`;
              const badge = document.createElement("span");
              badge.className = `student-notification-type ${item.item_type}`;
              badge.textContent = item.item_type === "found" ? "Found" : "Lost";
              const details = document.createElement("span");
              const title = document.createElement("strong");
              title.textContent = item.title;
              const meta = document.createElement("small");
              meta.textContent = `${item.location} · ${formatDate(item.created_at)}`;
              details.append(title, meta);
              link.append(badge, details);
              list.append(link);
            }
            count.textContent = String(items.length);
            count.hidden = items.length === 0;
          } catch (error) {
            console.error("Unable to load student notifications.", error);
            list.replaceChildren();
          }
        };
        toggle.addEventListener("click", () => {
          const open = panel.hidden;
          panel.hidden = !open;
          toggle.setAttribute("aria-expanded", String(open));
          if (open) loadNotifications();
        });
        document.addEventListener("click", (event) => {
          if (!panel.hidden && !event.target.closest(".student-notifications")) {
            panel.hidden = true;
            toggle.setAttribute("aria-expanded", "false");
          }
        });
        loadNotifications();
      })();
    </script>
    <script src="chatbot.js" defer></script>
    <?php
}
?>
