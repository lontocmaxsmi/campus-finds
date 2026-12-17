<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$currentUser = campus_require_page_role('admin');
$csrfToken = campus_csrf_token();
$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'admin-shell.php';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#153f30">
  <title>ONLINE-LOST-AND-FOUND-MANAGEMENT-FOR-THE-STUDENTS-OF-CAVITE-STATE-UNIVERSITY-CAVITE-CITY-CAMPUS</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body">
  <div class="dashboard">
    <?php campus_admin_navigation('overview'); ?>

    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken, true); ?>

      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow"><?= $isSuperAdmin ? 'Super Admin control center' : 'Campus administration' ?></p>
            <h1><?= $isSuperAdmin ? 'Access, activity, and accountability' : 'School Admin dashboard' ?></h1>
            <p class="dashboard-subtitle">A clearer view of administrator activity and the campus workflow that needs attention.</p>
          </div>
          <div class="dashboard-heading-actions admin-command-actions">
            <a class="action-link" href="admin-dashboard.php">Back to overview</a>
            <?php if ($isSuperAdmin): ?>
              <a class="action-link primary" href="admin-accounts.php">Manage accounts</a>
            <?php else: ?>
              <a class="action-link primary" href="admin-claims.php">Review claims</a>
            <?php endif; ?>
          </div>
        </div>

        <section class="admin-command-hero" aria-labelledby="admin-command-hero-heading">
          <div>
            <p class="dashboard-eyebrow"><?= $isSuperAdmin ? 'Governance snapshot' : 'Campus workflow snapshot' ?></p>
            <h2 id="admin-command-hero-heading"><?= $isSuperAdmin ? 'Keep every privileged action easy to review.' : 'Keep every campus report moving.' ?></h2>
            <p>Use the activity and report panels to confirm what happened, who handled it, and which item journey needs attention.</p>
          </div>
          <div class="admin-command-status">
            <span><i aria-hidden="true"></i> Monitoring active</span>
            <small>Live campus workflow</small>
          </div>
        </section>

        <?php if (filter_var($_GET['reported'] ?? null, FILTER_VALIDATE_INT)): ?>
          <p class="profile-notice" role="status">Your item report was submitted and is waiting for review.</p>
        <?php endif; ?>

        <p class="admin-data-error" id="admin-error" role="status" hidden></p>

        <section class="dashboard-stats admin-stats" aria-label="Campus usage summary">
          <article class="stat-card">
            <span class="stat-icon green" aria-hidden="true">▤</span>
            <div><p>Pending reports</p><strong id="pending-report-count">—</strong><small>Waiting for review</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon gold" aria-hidden="true">♧</span>
            <div><p>Ownership claims</p><strong id="claim-count">—</strong><small>Awaiting a decision</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon blue" aria-hidden="true">♙</span>
            <div><p>Student &amp; staff accounts</p><strong id="student-count">—</strong><small>Campus member accounts</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon green" aria-hidden="true">⌕</span>
            <div><p>Found reports</p><strong id="found-report-count">—</strong><small>Published for students</small></div>
          </article>
        </section>

        <section class="admin-panel" id="item-reviews" aria-labelledby="item-review-heading">
          <div class="admin-panel-heading">
            <div>
              <p class="admin-section-kicker">Lost-and-found pulse</p>
              <h2 id="item-review-heading">Track the item journey</h2>
              <p>Review the latest reports and keep each ticket moving through the campus workflow.</p>
            </div>
          </div>
          <p class="admin-count-pill" id="item-review-count" aria-live="polite">Loading…</p>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead><tr><th>Item report</th><th>Type</th><th>Reported by</th><th>Status</th></tr></thead>
              <tbody id="item-review-rows"></tbody>
            </table>
          </div>
          <nav class="admin-pagination" id="item-review-pagination" aria-label="Report pages"></nav>
          <div class="admin-empty-state" id="item-review-empty" hidden>
            <span aria-hidden="true">▤</span><strong>No reports to review</strong><p>New student reports will appear here.</p>
          </div>
        </section>

        <section class="admin-panel" id="smart-matches" aria-labelledby="smart-match-heading">
          <div class="admin-panel-heading">
            <div>
              <h2 id="smart-match-heading">Smart match suggestions</h2>
              <p>Local text and image matching ranks similar reports and shows who submitted the lost report. Staff must verify each match before contacting anyone.</p>
            </div>
          </div>
          <p class="admin-count-pill" id="smart-match-count" aria-live="polite">Loading…</p>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead><tr><th>Lost report / submitted by</th><th>Possible found report</th><th>Match score</th><th>Why it was suggested</th></tr></thead>
              <tbody id="smart-match-rows"></tbody>
            </table>
          </div>
          <div class="admin-empty-state" id="smart-match-empty" hidden>
            <span aria-hidden="true">⌕</span><strong>No possible matches yet</strong><p>More reports with descriptions, locations, and dates will help the matcher find suggestions.</p>
          </div>
          <p class="admin-ml-note"><strong>Important:</strong> These are suggestions only. Confirm the item and ownership evidence before taking action.</p>
        </section>

        <div class="admin-overview-grid">
          <section class="admin-overview-card" aria-labelledby="claims-overview-heading">
            <div class="admin-overview-heading">
              <div><h2 id="claims-overview-heading">Ownership claims</h2><p>Recent requests for found items</p></div>
              <span class="admin-count-pill" id="claim-review-count">Loading…</span>
            </div>
            <div class="admin-activity-list" id="claim-overview-list" aria-live="polite"></div>
          </section>
          <section class="admin-overview-card" aria-labelledby="accounts-overview-heading">
            <div class="admin-overview-heading">
              <div><h2 id="accounts-overview-heading">Student &amp; staff accounts</h2><p>Recently registered campus members</p></div>
            </div>
            <div class="admin-activity-list" id="account-overview-list" aria-live="polite"></div>
          </section>
          <section class="admin-overview-card" aria-labelledby="activity-overview-heading">
            <div class="admin-overview-heading">
              <div><h2 id="activity-overview-heading">Recent activity</h2><p>Latest item reports</p></div>
              <span class="admin-activity-icon" aria-hidden="true">◷</span>
            </div>
            <div class="admin-activity-list" id="activity-overview-list" aria-live="polite"></div>
          </section>
        </div>
        <p class="admin-privacy-note"><span aria-hidden="true">✓</span> <span><strong>Ownership evidence is confidential.</strong> Keep student details private. Verify evidence only before approving a claim.</span></p>

        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>Account access is managed through the server database.</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const csrfToken = <?= json_encode($csrfToken) ?>;
    const errorMessage = document.querySelector("#admin-error");
    let currentItems = [];

   function addCell(row, value) {
  const cell = document.createElement("td");
  cell.textContent = value || "—";
  row.append(cell);
  return cell;
}

// PASTE openItemPhotoManager() HERE

function renderItemReviews(items, page = 1) {
  // existing code
}

async function openItemPhotoManager(item) {
  const response = await fetch(
    `api.php?action=admin-item-images&itemId=${encodeURIComponent(item.id)}`,
    { credentials: "same-origin" }
  );

  const result = await response.json();

  if (!response.ok) {
    window.alert(result.error || "Unable to load report photos.");
    return;
  }

  const images = result.images || [];

  if (images.length === 0) {
    window.alert("This report has no uploaded photos.");
    return;
  }

  const panel = document.createElement("div");
  panel.className = "admin-photo-manager";

  const heading = document.createElement("h3");
  heading.textContent = `Photos: ${item.title}`;
  panel.append(heading);

  for (const photo of images) {
    const photoRow = document.createElement("div");
    photoRow.className = "admin-photo-row";

    const image = document.createElement("img");
    image.src = `api.php?action=image&imageId=${encodeURIComponent(photo.image_id)}`;
    image.alt = `Photo of ${item.title}`;
    image.loading = "lazy";

    const removeButton = document.createElement("button");
    removeButton.type = "button";
    removeButton.textContent = "Remove Photo";
    removeButton.className = "admin-page-button";

    removeButton.addEventListener("click", async () => {
      const confirmed = window.confirm(
        "Are you sure you want to remove this photo? This action cannot be undone."
      );

      if (!confirmed) return;

      removeButton.disabled = true;

      try {
        const deleteResponse = await fetch("api.php?action=delete-item-image", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": csrfToken
          },
          body: JSON.stringify({
            imageId: Number(photo.image_id)
          })
        });

        const deleteResult = await deleteResponse.json();

        if (!deleteResponse.ok) {
          throw new Error(deleteResult.error || "Unable to delete photo.");
        }

        photoRow.remove();

        if (panel.querySelectorAll(".admin-photo-row").length === 0) {
          const emptyMessage = document.createElement("p");
          emptyMessage.textContent = "No photos remaining for this report.";
          panel.append(emptyMessage);
        }

      } catch (error) {
        window.alert(error.message);
        removeButton.disabled = false;
      }
    });

    photoRow.append(image, removeButton);
    panel.append(photoRow);
  }

  const closeButton = document.createElement("button");
  closeButton.type = "button";
  closeButton.textContent = "Close";
  closeButton.className = "admin-page-button";

  closeButton.addEventListener("click", () => panel.remove());

  panel.append(closeButton);
  document.body.append(panel);
}

    function makeOverviewItem(primary, secondary, status, icon) {
      const row = document.createElement("div");
      row.className = "admin-activity-item";
      const mark = document.createElement("span");
      mark.className = "admin-activity-mark";
      mark.setAttribute("aria-hidden", "true");
      mark.textContent = icon;
      const copy = document.createElement("span");
      copy.className = "admin-activity-copy";
      const title = document.createElement("strong");
      title.textContent = primary || "Campus activity";
      const detail = document.createElement("small");
      detail.textContent = secondary || "No additional details";
      copy.append(title, detail);
      row.append(mark, copy);
      if (status) {
        const badge = document.createElement("span");
        badge.className = `status-pill ${status.replaceAll("_", "-")}`;
        badge.textContent = status.replaceAll("_", " ");
        row.append(badge);
      }
      return row;
    }

    function renderItemReviews(items, page = 1) {
      currentItems = items;
      const reviewRows = document.querySelector("#item-review-rows");
      reviewRows.replaceChildren();
      const pending = items.filter((item) => item.status === "pending");
      document.querySelector("#item-review-count").textContent = `${pending.length} pending`;
      document.querySelector("#item-review-empty").hidden = items.length > 0;
      const pageSize = 10;
      const pageCount = Math.ceil(items.length / pageSize);
      const activePage = Math.min(Math.max(page, 1), Math.max(pageCount, 1));
      const start = (pageCount - activePage) * pageSize;
      for (const item of items.slice(start, start + pageSize)) {
        const row = document.createElement("tr");
        const itemCell = addCell(row, "");
        const itemSummary = document.createElement("div");
        itemSummary.className = "admin-item-summary";
        const thumbnail = document.createElement("span");
        thumbnail.className = "admin-item-thumbnail";
        thumbnail.setAttribute("aria-hidden", "true");
        if (Number(item.has_image)) {
          const image = document.createElement("img");
          image.src = `api.php?action=image&id=${encodeURIComponent(item.id)}`;
          image.alt = "";
          image.loading = "lazy";
          thumbnail.append(image);
        } else {
          thumbnail.textContent = "▤";
        }
        const itemCopy = document.createElement("span");
        itemCopy.className = "admin-item-copy";
        const itemName = document.createElement("strong");
        itemName.textContent = item.title;
        const itemDescription = document.createElement("small");
        itemDescription.className = "table-secondary";
        itemDescription.textContent = `${item.category} · ${item.location} · ${item.incident_date}`;
        itemCopy.append(itemName, itemDescription);
        itemSummary.append(thumbnail, itemCopy);
      
        itemCell.append(itemSummary);

      const managePhotosButton = document.createElement("button");
      managePhotosButton.type = "button";
      managePhotosButton.className = "admin-page-button";
      managePhotosButton.textContent = "Manage Photos";

      managePhotosButton.addEventListener("click", () => {
        console.log("Manage Photos clicked. Report ID:", item.id);
        openItemPhotoManager(item);
      });

      itemCell.append(managePhotosButton);

      addCell(row, item.item_type);

        addCell(row, `${item.reporter_first_name} ${item.reporter_last_name}`);
        const statusCell = addCell(row, "");
        const status = document.createElement("span");
        status.className = `status-pill ${item.status.replaceAll("_", "-")}`;
        status.textContent = item.status.replaceAll("_", " ");
        statusCell.append(status);
        reviewRows.append(row);
      }
      const pagination = document.querySelector("#item-review-pagination");
      pagination.replaceChildren();
      pagination.hidden = pageCount <= 1;
      if (pageCount > 1) {
        const addPageButton = (label, targetPage, isCurrent = false, ariaLabel = "") => {
          const button = document.createElement("button");
          button.type = "button";
          button.className = isCurrent ? "admin-page-button active" : "admin-page-button";
          button.textContent = label;
          if (ariaLabel) button.setAttribute("aria-label", ariaLabel);
          if (isCurrent) button.setAttribute("aria-current", "page");
          button.disabled = targetPage === activePage;
          button.addEventListener("click", () => renderItemReviews(currentItems, targetPage));
          pagination.append(button);
        };
        addPageButton("‹", Math.min(activePage + 1, pageCount), false, "Previous page");
        for (let pageNumber = pageCount; pageNumber >= 1; pageNumber -= 1) {
          addPageButton(String(pageNumber), pageNumber, pageNumber === activePage, `Page ${pageNumber}`);
        }
        addPageButton("›", Math.max(activePage - 1, 1), false, "Next page");
      }
    }

    function renderClaims(claims) {
      const pendingClaims = claims.filter((claim) => claim.status === "pending");
      document.querySelector("#claim-count").textContent = pendingClaims.length;
      document.querySelector("#claim-review-count").textContent = `${pendingClaims.length} pending`;
      const list = document.querySelector("#claim-overview-list");
      list.replaceChildren();
      const recentClaims = claims.slice(0, 3);
      if (recentClaims.length === 0) {
        list.append(makeOverviewItem("No ownership claims yet", "New requests will appear here", "", "♧"));
        return;
      }
      for (const claim of recentClaims) {
        list.append(makeOverviewItem(
          claim.item_title,
          `${claim.first_name} ${claim.last_name}`,
          claim.status,
          "♧"
        ));
      }
    }

    function renderAccounts(users) {
      const list = document.querySelector("#account-overview-list");
      list.replaceChildren();
      const members = users.filter((user) => ["student", "staff"].includes(user.role)).slice(0, 3);
      if (members.length === 0) {
        list.append(makeOverviewItem("No student or staff accounts yet", "Registered campus members will appear here", "", "♙"));
        return;
      }
      for (const member of members) {
        const details = [member.role === "staff" ? "Staff" : "Student", member.student_number, member.program].filter(Boolean).join(" · ");
        list.append(makeOverviewItem(
          `${member.first_name} ${member.last_name}`,
          details || member.email,
          "",
          "♙"
        ));
      }
    }

    function renderRecentActivity(items) {
      const list = document.querySelector("#activity-overview-list");
      list.replaceChildren();
      const recentItems = [...items].sort((first, second) =>
        new Date(second.created_at).getTime() - new Date(first.created_at).getTime()
      ).slice(0, 3);
      if (recentItems.length === 0) {
        list.append(makeOverviewItem("No recent reports", "Student reports will appear here", "", "◷"));
        return;
      }
      for (const item of recentItems) {
        list.append(makeOverviewItem(
          item.title,
          `${item.item_type} report · ${item.location}`,
          item.status,
          "◷"
        ));
      }
    }

    function renderNotificationFeed(items, claims) {
      const list = document.querySelector("#admin-notification-list");
      const count = document.querySelector("#admin-notification-count");
      const allNotifications = [
        ...items.map((item) => ({
          type: "report",
          title: `${item.item_type} report submitted`,
          details: `${item.title} · ${item.location}`,
          createdAt: item.created_at,
          href: "admin-dashboard.php#item-reviews"
        })),
        ...claims.map((claim) => ({
          type: "claim",
          title: "Ownership claim submitted",
          details: `${claim.item_title} · ${claim.first_name} ${claim.last_name}`,
          createdAt: claim.created_at,
          href: "admin-claims.php"
        }))
      ].sort((first, second) =>
        new Date(second.createdAt).getTime() - new Date(first.createdAt).getTime()
      );
      const notifications = allNotifications.slice(0, 8);

      list.replaceChildren();
      count.textContent = allNotifications.length > notifications.length ? "8+" : String(notifications.length);
      count.setAttribute("aria-label", `${allNotifications.length} recent activities`);
      if (notifications.length === 0) {
        const empty = document.createElement("p");
        empty.className = "admin-notification-empty";
        empty.textContent = "No recent activity.";
        list.append(empty);
        return;
      }

      for (const notification of notifications) {
        const link = document.createElement("a");
        link.className = "admin-notification-item";
        link.href = notification.href;
        const icon = document.createElement("span");
        icon.className = `admin-notification-mark ${notification.type}`;
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = notification.type === "claim" ? "♧" : "▤";
        const copy = document.createElement("span");
        copy.className = "admin-notification-copy";
        const title = document.createElement("strong");
        title.textContent = notification.title;
        const details = document.createElement("small");
        details.textContent = notification.details;
        const time = document.createElement("small");
        time.textContent = new Date(notification.createdAt).toLocaleString();
        copy.append(title, details, time);
        link.append(icon, copy);
        list.append(link);
      }
    }

    function makeSmartMatchItem(item, typeLabel) {
      const wrapper = document.createElement("div");
      wrapper.className = "admin-smart-match-item";
      const link = document.createElement("a");
      link.className = "admin-smart-match-link";
      link.href = `item-details.php?id=${encodeURIComponent(item.id)}`;
      link.textContent = `${item.title || "Untitled report"} (${typeLabel})`;
      const details = document.createElement("small");
      const reportDetails = [item.category, item.location, item.incident_date].filter(Boolean).join(" · ");
      const reportedBy = typeLabel === "lost" && item.reporter_name
        ? `Reported by ${item.reporter_name}`
        : "";
      details.textContent = [reportedBy, reportDetails].filter(Boolean).join(" · ");
      wrapper.append(link, details);
      return wrapper;
    }

    function renderSmartMatches(matches) {
      const rows = document.querySelector("#smart-match-rows");
      const empty = document.querySelector("#smart-match-empty");
      const count = document.querySelector("#smart-match-count");
      rows.replaceChildren();
      count.textContent = `${matches.length} suggestion${matches.length === 1 ? "" : "s"}`;
      empty.hidden = matches.length > 0;
      for (const match of matches) {
        const row = document.createElement("tr");
        const lostCell = document.createElement("td");
        lostCell.append(makeSmartMatchItem(match.lost, "lost"));
        row.append(lostCell);
        const foundCell = document.createElement("td");
        foundCell.append(makeSmartMatchItem(match.found, "found"));
        row.append(foundCell);
        const scoreCell = document.createElement("td");
        const score = document.createElement("span");
        score.className = `smart-match-score ${match.confidence || "low"}`;
        score.textContent = `${match.score}% ${match.confidence || "low"}`;
        scoreCell.append(score);
        row.append(scoreCell);
        const reasonCell = document.createElement("td");
        reasonCell.textContent = Array.isArray(match.reasons) && match.reasons.length > 0
          ? match.reasons.join(" · ")
          : "Similar report details";
        row.append(reasonCell);
        rows.append(row);
      }
    }

    async function loadAdminData() {
      try {
        const [summaryResponse, itemResponse, claimResponse, smartMatchResponse] = await Promise.all([
          fetch("api.php?action=admin-summary", { credentials: "same-origin" }),
          fetch("api.php?action=admin-items", { credentials: "same-origin" }),
          fetch("api.php?action=admin-claims", { credentials: "same-origin" }),
          fetch("api.php?action=admin-smart-matches", { credentials: "same-origin" })
        ]);
        const [summary, itemResult, claimResult, smartMatchResult] = await Promise.all([
          summaryResponse.json(),
          itemResponse.json(),
          claimResponse.json(),
          smartMatchResponse.json()
        ]);
        if (!summaryResponse.ok) throw new Error(summary.error || "Could not load account data.");
        if (!itemResponse.ok) throw new Error(itemResult.error || "Could not load reports.");
        if (!claimResponse.ok) throw new Error(claimResult.error || "Could not load ownership claims.");
        if (!smartMatchResponse.ok) throw new Error(smartMatchResult.error || "Could not load smart match suggestions.");
        document.querySelector("#student-count").textContent = Number(summary.summary.student || 0) + Number(summary.summary.staff || 0);
        document.querySelector("#pending-report-count").textContent = summary.items.pending;
        document.querySelector("#found-report-count").textContent = summary.items.found;
        renderItemReviews(
        itemResult.items,
        Math.ceil(itemResult.items.length / 10) || 1
      );
        renderClaims(claimResult.claims);
        renderAccounts(summary.users);
        renderRecentActivity(itemResult.items);
        renderNotificationFeed(itemResult.items, claimResult.claims);
        renderSmartMatches(smartMatchResult.matches || []);
      } catch (error) {
        console.error("Unable to load Campus Finds admin data.", error);
        errorMessage.textContent = error.message;
        errorMessage.hidden = false;
        document.querySelector("#item-review-count").textContent = "Unavailable";
      }
    }

    loadAdminData();

    const notificationButton = document.querySelector("#admin-notification-toggle");
    const notificationPanel = document.querySelector("#admin-notification-panel");
    notificationButton.addEventListener("click", (event) => {
      event.stopPropagation();
      const isExpanded = notificationButton.getAttribute("aria-expanded") === "true";
      notificationButton.setAttribute("aria-expanded", String(!isExpanded));
      notificationPanel.hidden = isExpanded;
    });
    document.addEventListener("click", (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (!target || !target.closest(".admin-notifications")) {
        notificationButton.setAttribute("aria-expanded", "false");
        notificationPanel.hidden = true;
      }
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        notificationButton.setAttribute("aria-expanded", "false");
        notificationPanel.hidden = true;
      }
    });

    document.querySelector("[data-logout]").addEventListener("click", async () => {
      try {
        const response = await fetch("api.php?action=logout", {
          method: "POST",
          credentials: "same-origin",
          headers: { "X-CSRF-Token": csrfToken }
        });
        if (!response.ok) {
          throw new Error("Unable to end this session.");
        }
        window.location.href = "index.html";
      } catch (error) {
        console.error("Unable to log out of Campus Finds.", error);
        window.alert("Could not log out. Check your connection and try again.");
      }
    });
  </script>
</body>
</html>
