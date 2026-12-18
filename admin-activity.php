<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$currentUser = campus_require_page_role('super_admin');
$csrfToken = campus_csrf_token();
require_once __DIR__ . DIRECTORY_SEPARATOR . 'admin-shell.php';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#153f30">
  <title>Administrator activity · Campus Finds</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body">
  <div class="dashboard">
    <?php campus_admin_navigation('admin-activity'); ?>
    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Super Admin oversight</p>
            <h1>Administrator activity</h1>
            <p class="dashboard-subtitle">Review and filter actions recorded for School Admin and Super Admin accounts.</p>
          </div>
        </div>
        <p class="admin-data-error" id="activity-error" role="alert" hidden></p>
        <section class="admin-panel" aria-labelledby="activity-heading">
          <div class="admin-panel-heading">
            <div><h2 id="activity-heading">Audit log</h2><p>Login, logout, account management, item reviews, custody updates, and claim decisions.</p></div>
            <label class="field">
              <span>Show logs for</span>
              <select id="activity-filter">
                <option value="all">All administrators</option>
                <option value="admin">School Admin only</option>
                <option value="super_admin">Super Admin only</option>
              </select>
            </label>
          </div>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead><tr><th>Date and time</th><th>Administrator</th><th>Role</th><th>Action</th><th>Details</th><th>Account affected</th></tr></thead>
              <tbody id="activity-rows"></tbody>
            </table>
          </div>
          <div class="admin-empty-state" id="activity-empty" hidden><strong>No administrator activity found</strong><p>Activity will appear here as administrators use the system.</p></div>
          <nav class="admin-pagination" id="activity-pagination" aria-label="Administrator activity pages" hidden></nav>
          <span class="admin-count-pill" id="activity-count">Loading…</span>
        </section>
        <footer class="dashboard-footer"><span>Campus Finds · CvSU Cavite City Campus</span><span>Administrator activity records</span></footer>
      </div>
    </main>
  </div>
  <script>
    const activityRows = document.querySelector("#activity-rows");
    const activityError = document.querySelector("#activity-error");
    const activityFilter = document.querySelector("#activity-filter");
    const activityEmpty = document.querySelector("#activity-empty");
    const activityCount = document.querySelector("#activity-count");
    const activityPagination = document.querySelector("#activity-pagination");
    const activityPageSize = 10;
    let activityEntries = [];

    function renderActivityPage(page = 1) {
      activityRows.replaceChildren();
      activityPagination.replaceChildren();

      const pageCount = Math.ceil(activityEntries.length / activityPageSize);
      const activePage = Math.min(Math.max(page, 1), Math.max(pageCount, 1));
      const start = Math.max(0, (pageCount - activePage) * activityPageSize);

      for (const activity of activityEntries.slice(start, start + activityPageSize)) {
        const row = document.createElement("tr");
        const actor = [activity.actor_first_name, activity.actor_last_name].filter(Boolean).join(" ") || "Deleted account";
        const target = [activity.target_first_name, activity.target_last_name].filter(Boolean).join(" ");
        for (const value of [
          new Date(String(activity.created_at).replace(" ", "T")).toLocaleString(),
          actor,
          activity.actor_role === "super_admin" ? "Super Admin" : "School Admin",
          activity.event_type.replaceAll("_", " "),
          activity.details,
          target || "—"
        ]) {
          const cell = document.createElement("td");
          cell.textContent = value;
          row.append(cell);
        }
        activityRows.append(row);
      }

      activityPagination.hidden = pageCount <= 1;
      if (pageCount > 1) {
        const addPageButton = (label, targetPage, isCurrent = false, ariaLabel = "") => {
          const button = document.createElement("button");
          button.type = "button";
          button.className = isCurrent ? "admin-page-button active" : "admin-page-button";
          button.textContent = label;
          if (ariaLabel) button.setAttribute("aria-label", ariaLabel);
          if (isCurrent) button.setAttribute("aria-current", "page");
          button.disabled = targetPage === activePage;
          button.addEventListener("click", () => renderActivityPage(targetPage));
          activityPagination.append(button);
        };

        addPageButton("‹", Math.min(activePage + 1, pageCount), false, "Previous page");
        for (let pageNumber = pageCount; pageNumber >= 1; pageNumber -= 1) {
          addPageButton(String(pageNumber), pageNumber, pageNumber === activePage, `Page ${pageNumber}`);
        }
        addPageButton("›", Math.max(activePage - 1, 1), false, "Next page");
      }
    }

    async function loadActivity() {
      try {
        const response = await fetch(`api.php?action=admin-activity&role=${encodeURIComponent(activityFilter.value)}`, { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Could not load administrator activity.");
        activityEntries = result.activity;
        activityEmpty.hidden = activityEntries.length > 0;
        activityCount.textContent = `${activityEntries.length} record${activityEntries.length === 1 ? "" : "s"}`;
        renderActivityPage(Math.ceil(activityEntries.length / activityPageSize) || 1);
        activityError.hidden = true;
      } catch (error) {
        console.error("Unable to load administrator activity.", error);
        activityError.textContent = error.message || "Could not load administrator activity.";
        activityError.hidden = false;
        activityCount.textContent = "Unavailable";
        activityPagination.replaceChildren();
        activityPagination.hidden = true;
      }
    }

    activityFilter.addEventListener("change", loadActivity);
    loadActivity();
    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
      const button = event.currentTarget;
      try {
        const response = await fetch("api.php?action=logout", {
          method: "POST",
          credentials: "same-origin",
          headers: { "X-CSRF-Token": button.dataset.csrf }
        });
        if (!response.ok) throw new Error("Unable to end this session.");
        window.location.href = "index.html";
      } catch (error) {
        console.error("Unable to log out of Campus Finds.", error);
        window.alert("Could not log out. Check your connection and try again.");
      }
    });
  </script>
</body>
</html>
