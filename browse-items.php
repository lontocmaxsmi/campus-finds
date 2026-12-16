<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$user = campus_require_page_roles(['student', 'admin']);
$isAdmin = in_array($user['role'], ['admin', 'super_admin'], true);
$csrfToken = campus_csrf_token();
if ($isAdmin) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'admin-shell.php';
} else {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'student-shell.php';
}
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
<body class="dashboard-body<?= $isAdmin ? ' admin-dashboard-body admin-browse-body' : '' ?>">
  <div class="dashboard">
    <?php if ($isAdmin) { campus_admin_navigation('browse'); } else { campus_student_sidebar('browse', $csrfToken); } ?>
    <main class="dashboard-main">
      <?php if ($isAdmin) { campus_admin_topbar($user, $csrfToken); } else { campus_student_topbar(campus_public_user($user)); } ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow"><?= $isAdmin ? 'Lost and Found Administration' : 'Campus community' ?></p>
            <h1>Browse lost and found</h1>
            <p class="dashboard-subtitle"><?= $isAdmin ? 'Filter campus reports by type, category, location, and date.' : 'Search reports shared by the Cavite City Campus community.' ?></p>
          </div>
          <?php if (!$isAdmin): ?><a class="action-link" href="report-item.php">＋ Report an item</a><?php endif; ?>
        </div>

        <?php if ($isAdmin): ?>
          <section class="dashboard-stats admin-browse-stats" aria-label="Lost and found summary">
            <article class="stat-card">
              <span class="stat-icon green" aria-hidden="true">▤</span>
              <div><p>Total items</p><strong id="browse-total-count">—</strong><small>Reviewed campus reports</small></div>
            </article>
            <article class="stat-card">
              <span class="stat-icon blue" aria-hidden="true">⌕</span>
              <div><p>Unclaimed</p><strong id="browse-unclaimed-count">—</strong><small>Found items available</small></div>
            </article>
            <article class="stat-card">
              <span class="stat-icon gold" aria-hidden="true">♧</span>
              <div><p>Pending claims</p><strong id="browse-pending-count">—</strong><small>Waiting for review</small></div>
            </article>
            <article class="stat-card">
              <span class="stat-icon green" aria-hidden="true">✓</span>
              <div><p>Returned</p><strong id="browse-returned-count">—</strong><small>Resolved reports</small></div>
            </article>
          </section>
          <p class="inline-message error" id="admin-browse-summary-message" role="status" hidden></p>
        <?php endif; ?>

        <section class="browse-toolbar" aria-label="Filter reports">
          <form id="browse-filter" class="browse-filter<?= $isAdmin ? ' admin-browse-filter' : '' ?>">
            <?php if ($isAdmin): ?>
              <input id="browse-type" name="type" type="hidden" value="">
              <label class="sr-only" for="browse-sort">Sort reports</label>
              <select id="browse-sort" aria-label="Sort reports">
                <option value="newest">Sort by: Newest</option>
                <option value="oldest">Sort by: Oldest</option>
              </select>
              <label class="sr-only" for="browse-location">Filter by location</label>
              <select id="browse-location">
                <option value="">Location / Building</option>
              </select>
              <label class="sr-only" for="browse-date-range">Filter by date</label>
              <select id="browse-date-range">
                <option value="">Date range</option>
                <option value="today">Today</option>
                <option value="7">Last 7 days</option>
                <option value="30">Last 30 days</option>
                <option value="90">Last 90 days</option>
              </select>
            <?php else: ?>
              <label class="admin-search browse-search">
                <span aria-hidden="true">⌕</span>
                <span class="sr-only">Search reports</span>
                <input id="browse-query" name="q" type="search" placeholder="Search item, category, or location">
              </label>
              <label class="filter-label" for="browse-type">Report type</label>
              <select id="browse-type" name="type">
                <option value="">All reports</option>
                <option value="found">Found items</option>
                <option value="lost">Lost items</option>
              </select>
            <?php endif; ?>
            <?php if (!$isAdmin): ?><button class="filter-button" type="submit">Search</button><?php endif; ?>
          </form>
          <?php if ($isAdmin): ?>
            <div class="admin-browse-filter-row">
              <label class="sr-only" for="admin-browse-type-filter">Filter reports by type</label>
              <select class="admin-browse-dropdown" id="admin-browse-type-filter">
                <option value="">All items</option>
                <option value="found">Found</option>
                <option value="lost">Lost</option>
              </select>
              <label class="sr-only" for="admin-browse-category-filter">Filter reports by category</label>
              <select class="admin-browse-dropdown admin-browse-category-dropdown" id="admin-browse-category-filter">
                <option value="">All categories</option>
              </select>
              <div class="admin-browse-actions">
                <div class="admin-view-toggle" role="group" aria-label="Choose report layout">
                  <button class="active" type="button" data-browse-view="grid" aria-label="Grid view" aria-pressed="true">▦</button>
                  <button type="button" data-browse-view="list" aria-label="List view" aria-pressed="false">☷</button>
                </div>
                <button class="admin-export-link" id="browse-export" type="button">⇩ Export CSV</button>
              </div>
            </div>
          <?php endif; ?>
        </section>

        <?php if ($isAdmin): ?>
          <div class="admin-browse-results-heading">
            <h2>Reviewed reports</h2>
            <span id="browse-result-count" aria-live="polite">Loading…</span>
          </div>
        <?php endif; ?>
        <p class="inline-message" id="browse-message" role="status" aria-live="polite"></p>
        <div class="item-grid<?= $isAdmin ? ' admin-browse-grid' : '' ?>" id="item-grid" aria-live="polite"></div>
        <nav class="admin-pagination" id="browse-pagination" aria-label="Browse item pages"></nav>
        <div class="admin-empty-state" id="browse-empty" hidden>
          <span aria-hidden="true"><?= $isAdmin ? '☷' : '⌕' ?></span>
          <strong>No matching reports yet</strong>
          <p><?= $isAdmin ? 'Try different filters to find a campus item.' : 'Try a different search to find a campus item.' ?></p>
          <?php if ($isAdmin): ?><a href="report-item.php">Report an item</a><?php endif; ?>
        </div>
        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>New reports appear here automatically. School Admin can hide reports when needed.</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const isAdminBrowse = <?= $isAdmin ? 'true' : 'false' ?>;
    const csrfToken = document.querySelector("[data-logout]").dataset.csrf;
    const filterForm = document.querySelector("#browse-filter");
    const itemGrid = document.querySelector("#item-grid");
    const emptyState = document.querySelector("#browse-empty");
    const message = document.querySelector("#browse-message");
    const queryInput = document.querySelector("#browse-query");
    const params = new URLSearchParams(window.location.search);
    let adminBrowseItems = [];
    let activeCategory = "";
    if (queryInput) queryInput.value = params.get("q") || "";
    document.querySelector("#browse-type").value = params.get("type") || "";
    if (isAdminBrowse) document.querySelector("#admin-browse-type-filter").value = document.querySelector("#browse-type").value;

    function formatIncidentDate(date) {
      const parsed = new Date(`${date}T12:00:00`);
      return Number.isNaN(parsed.getTime()) ? date : parsed.toLocaleDateString(undefined, {
        year: "numeric",
        month: "short",
        day: "numeric"
      });
    }

    function formatIncidentTime(time) {
      if (!time) return "";
      const [hours, minutes] = String(time).split(":");
      const parsed = new Date(2000, 0, 1, Number(hours), Number(minutes));
      return Number.isNaN(parsed.getTime())
        ? String(time).slice(0, 5)
        : parsed.toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });
    }

    let browseCurrentPage = 1;
    const browsePageSize = 10;
    let currentBrowseItems = [];
    function renderItems(items, resetPage = true) {
    if (resetPage) {
      currentBrowseItems = items;
      browseCurrentPage = Math.ceil(items.length / browsePageSize) || 1;
    }

    const totalPages = Math.ceil(currentBrowseItems.length / browsePageSize);
    browseCurrentPage = Math.min(browseCurrentPage, Math.max(totalPages, 1));

    const startIndex = (totalPages - browseCurrentPage) * browsePageSize;
    const pageItems = currentBrowseItems.slice(startIndex, startIndex + browsePageSize);
      itemGrid.replaceChildren();
      itemGrid.classList.toggle("admin-list-view", isAdminBrowse && document.querySelector('[data-browse-view="list"]').classList.contains("active"));
      for (const item of pageItems) {
        const card = document.createElement("article");
        card.className = `item-card${isAdminBrowse ? " admin-browse-card" : ""}`;
        const hideFoundLocation = !isAdminBrowse && item.item_type === "found";
        const imageLink = document.createElement("a");
        imageLink.className = "item-card-image";
        imageLink.href = `item-details.php?id=${encodeURIComponent(item.id)}`;
        if (Number(item.has_image)) {
        const imageIds = String(item.image_ids || "")
          .split(",")
          .filter(Boolean);

        for (const imageId of imageIds) {
          const image = document.createElement("img");
          image.src = `api.php?action=image&imageId=${encodeURIComponent(imageId)}`;
          image.alt = item.title;
          image.loading = "lazy";
          imageLink.append(image);
        }
      }
        else {
          const placeholder = document.createElement("span");
          placeholder.className = "item-image-placeholder";
          placeholder.setAttribute("aria-hidden", "true");
          placeholder.textContent = item.item_type === "found" ? "▧" : "⌕";
          imageLink.append(placeholder);
        }
        if (isAdminBrowse) {
          const imageBadges = document.createElement("span");
          imageBadges.className = "admin-item-image-badges";
          const typeBadge = document.createElement("span");
          typeBadge.className = `status-pill ${item.item_type}`;
          typeBadge.textContent = item.item_type === "found" ? "Found" : "Lost";
          const categoryBadge = document.createElement("span");
          categoryBadge.className = "admin-item-category-badge";
          categoryBadge.textContent = item.category;
          imageBadges.append(typeBadge, categoryBadge);
          imageLink.append(imageBadges);
        }
        const content = document.createElement("div");
        content.className = "item-card-content";
        if (isAdminBrowse) {
          const claimStatus = document.createElement("span");
          const hasPendingClaims = Number(item.pending_claims) > 0;
          const claimStatusLabel = item.item_type === "lost"
            ? "Lost report"
            : hasPendingClaims
              ? `${item.pending_claims} claim${Number(item.pending_claims) === 1 ? "" : "s"} under review`
              : "Unclaimed";
          claimStatus.className = `admin-claim-indicator${hasPendingClaims ? " under-review" : ""}`;
          claimStatus.textContent = claimStatusLabel;
          content.append(claimStatus);
        } else {
          const type = document.createElement("span");
          type.className = `status-pill ${item.item_type}`;
          type.textContent = item.item_type === "found" ? "Found" : "Lost";
          const category = document.createElement("span");
          category.className = "item-category";
          category.textContent = item.category;
          content.append(type, category);
          if (item.item_type === "found") {
            const claimStatus = document.createElement("span");
            const claimed = Number(item.is_claimed) === 1;
            claimStatus.className = "status-pill " + (claimed ? "claimed" : "unclaimed");
            claimStatus.textContent = claimed ? "Claimed" : "Unclaimed";
            content.append(claimStatus);
          }
        }
        const title = document.createElement("h2");
        const titleLink = document.createElement("a");
        titleLink.href = imageLink.href;
        titleLink.textContent = item.title;
        title.append(titleLink);
        if (!hideFoundLocation) {
          const location = document.createElement("p");
          location.className = "item-card-location";
          location.textContent = `⌖ ${item.location}`;
          content.append(title, location);
        } else {
          content.append(title);
        }
        const date = document.createElement("p");
        date.className = "item-card-date";
        const incidentTime = formatIncidentTime(item.incident_time);
        date.textContent = `${item.item_type === "found" ? "Found" : "Lost"} on ${formatIncidentDate(item.incident_date)}${incidentTime ? ` · ${incidentTime}` : ""}`;
        const tracking = document.createElement("p");
        tracking.className = "item-card-date";
        tracking.textContent = `Tracking number: ${item.tracking_number || "Unavailable"}`;
        const footer = document.createElement("div");
        footer.className = "item-card-footer";
        const reporter = document.createElement("span");
        reporter.textContent = isAdminBrowse
          ? `Reported by ${item.reporter_first_name} ${item.reporter_last_name}`
          : `Reported by ${item.reporter_first_name}`;
        const details = document.createElement("a");
        details.href = imageLink.href;
        details.textContent = isAdminBrowse ? "View item" : "View details →";
        if (isAdminBrowse && Number(item.pending_claims) > 0) {
          const reviewClaims = document.createElement("a");
          reviewClaims.href = "admin-claims.php";
          reviewClaims.textContent = "Review claim";
          footer.append(reporter, details, reviewClaims);
        } else {
          footer.append(reporter, details);
        }
        if (isAdminBrowse) {
          const removeButton = document.createElement("button");
          removeButton.type = "button";
          removeButton.className = "admin-browse-remove-button";
          removeButton.textContent = "Remove";
          removeButton.addEventListener("click", async () => {
            const confirmed = window.confirm(
              `Remove "${item.title}" from public Lost & Found? The report, photos, claims, and history will be retained.`
            );
            if (!confirmed) return;

            removeButton.disabled = true;
            try {
              const response = await fetch("api.php?action=admin-item-status", {
                method: "POST",
                credentials: "same-origin",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
                body: JSON.stringify({ itemId: item.id, status: "rejected" })
              });
              const result = await response.json();
              if (!response.ok) throw new Error(result.error || "Could not remove the item.");

              adminBrowseItems = adminBrowseItems.filter(
                (candidate) => Number(candidate.id) !== Number(item.id)
              );
              applyAdminBrowseFilters();
              message.textContent = result.message || "Item removed from public Lost & Found.";
              await loadAdminBrowseSummary();
            } catch (error) {
              console.error("Unable to remove the item from public Lost & Found.", error);
              message.textContent = error.message || "Could not remove the item.";
              removeButton.disabled = false;
            }
          });
          footer.append(removeButton);
        }
        content.append(date, tracking, footer);
        card.append(imageLink, content);
        itemGrid.append(card);
      }
      emptyState.hidden = currentBrowseItems.length > 0;

if (isAdminBrowse) {
  const resultCount = document.querySelector("#browse-result-count");
  resultCount.textContent = `${currentBrowseItems.length} reviewed report${currentBrowseItems.length === 1 ? "" : "s"}`;
}

const pagination = document.querySelector("#browse-pagination");
pagination.replaceChildren();
pagination.hidden = totalPages <= 1;

if (totalPages > 1) {
  const addPageButton = (label, targetPage, isCurrent = false, ariaLabel = "") => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = isCurrent ? "admin-page-button active" : "admin-page-button";
    button.textContent = label;
    button.disabled = targetPage === browseCurrentPage;
    if (ariaLabel) button.setAttribute("aria-label", ariaLabel);
    if (isCurrent) button.setAttribute("aria-current", "page");
    button.addEventListener("click", () => {
      browseCurrentPage = targetPage;
      renderItems(currentBrowseItems, false);
    });
    pagination.append(button);
  };

    addPageButton("‹", Math.min(browseCurrentPage + 1, totalPages), false, "Previous page");

    for (let pageNumber = totalPages; pageNumber >= 1; pageNumber--) {
      addPageButton(String(pageNumber), pageNumber, pageNumber === browseCurrentPage, `Page ${pageNumber}`);
    }

    addPageButton("›", Math.max(browseCurrentPage - 1, 1), false, "Next page");
  }
    }

    function renderAdminCategoryFilters(items) {
      const categoryFilter = document.querySelector("#admin-browse-category-filter");
      const categories = [...new Set(items.map((item) => item.category).filter(Boolean))].sort((a, b) => a.localeCompare(b));
      if (activeCategory && !categories.includes(activeCategory)) activeCategory = "";
      categoryFilter.replaceChildren(new Option("All categories", ""));
      for (const category of categories) {
        categoryFilter.append(new Option(category === "ID / Cards" ? "IDs & Wallets" : category, category));
      }
      categoryFilter.value = activeCategory;
    }

    function updateAdminLocationOptions(items) {
      const locationSelect = document.querySelector("#browse-location");
      const currentLocation = locationSelect.value;
      const locations = [...new Set(items.map((item) => item.location).filter(Boolean))].sort((a, b) => a.localeCompare(b));
      locationSelect.replaceChildren(new Option("Location / Building", ""));
      for (const location of locations) {
        locationSelect.add(new Option(location, location));
      }
      if (locations.includes(currentLocation)) locationSelect.value = currentLocation;
    }

    function applyAdminBrowseFilters() {
      const location = document.querySelector("#browse-location").value;
      const dateRange = document.querySelector("#browse-date-range").value;
      const rangeDays = Number(dateRange);
      const cutoff = rangeDays ? new Date(Date.now() - rangeDays * 24 * 60 * 60 * 1000) : null;
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const sortOrder = document.querySelector("#browse-sort").value;
      const filtered = adminBrowseItems.filter((item) => {
        if (activeCategory && item.category !== activeCategory) return false;
        if (location && item.location !== location) return false;
        const incidentDate = new Date(`${item.incident_date}T00:00:00`);
        if (dateRange === "today" && incidentDate.getTime() !== today.getTime()) return false;
        if (cutoff && incidentDate < cutoff) return false;
        return true;
      });
      filtered.sort((first, second) => {
        const firstDate = new Date(first.created_at).getTime();
        const secondDate = new Date(second.created_at).getTime();
        return sortOrder === "oldest" ? firstDate - secondDate : secondDate - firstDate;
      });
      renderItems(filtered);
      message.textContent = "";
    }

    async function loadAdminBrowseSummary() {
      try {
        const response = await fetch("api.php?action=admin-browse-summary", { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Unable to load the report summary.");
        document.querySelector("#browse-total-count").textContent = result.summary.total_items;
        document.querySelector("#browse-unclaimed-count").textContent = result.summary.unclaimed_items;
        document.querySelector("#browse-pending-count").textContent = result.summary.pending_claims;
        document.querySelector("#browse-returned-count").textContent = result.summary.returned_items;
      } catch (error) {
        console.error("Unable to load the admin browse summary.", error);
        const summaryMessage = document.querySelector("#admin-browse-summary-message");
        summaryMessage.textContent = error.message || "Unable to load the report summary.";
        summaryMessage.hidden = false;
      }
    }

    async function loadItems(event) {
      if (event) event.preventDefault();
      const search = new URLSearchParams({
        q: queryInput ? queryInput.value.trim() : "",
        type: document.querySelector("#browse-type").value
      });
      history.replaceState(null, "", `browse-items.php?${search}`);
      message.textContent = "Loading campus reports…";
      emptyState.hidden = true;
      try {
        const response = await fetch(`api.php?action=browse&${search}`, { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Unable to load item reports.");
        if (isAdminBrowse) {
          adminBrowseItems = result.items;
          updateAdminLocationOptions(adminBrowseItems);
          renderAdminCategoryFilters(adminBrowseItems);
          applyAdminBrowseFilters();
        } else {
          renderItems(result.items);
          message.textContent = `${result.items.length} report${result.items.length === 1 ? "" : "s"}`;
        }
      } catch (error) {
        console.error("Unable to load lost-and-found reports.", error);
        message.textContent = error.message;
      }
    }

    filterForm.addEventListener("submit", loadItems);
    if (isAdminBrowse) {
      const typeFilter = document.querySelector("#admin-browse-type-filter");
      const categoryFilter = document.querySelector("#admin-browse-category-filter");
      typeFilter.addEventListener("change", () => {
        document.querySelector("#browse-type").value = typeFilter.value;
        activeCategory = "";
        loadItems();
      });
      categoryFilter.addEventListener("change", () => {
        activeCategory = categoryFilter.value;
        applyAdminBrowseFilters();
      });
      document.querySelector("#browse-sort").addEventListener("change", applyAdminBrowseFilters);
      document.querySelector("#browse-location").addEventListener("change", applyAdminBrowseFilters);
      document.querySelector("#browse-date-range").addEventListener("change", applyAdminBrowseFilters);
      for (const button of document.querySelectorAll("[data-browse-view]")) {
        button.addEventListener("click", () => {
          for (const viewButton of document.querySelectorAll("[data-browse-view]")) {
            const active = viewButton === button;
            viewButton.classList.toggle("active", active);
            viewButton.setAttribute("aria-pressed", String(active));
          }
          itemGrid.classList.toggle("admin-list-view", button.dataset.browseView === "list");
        });
      }
      document.querySelector("#browse-export").addEventListener("click", () => {
        const rows = [...itemGrid.querySelectorAll(".admin-browse-card")].map((card) => {
          const item = adminBrowseItems.find((candidate) => `item-details.php?id=${encodeURIComponent(candidate.id)}` === card.querySelector(".item-card-image").getAttribute("href"));
          if (!item) return null;
          return [
            item.id,
            item.title,
            item.item_type,
            item.category,
            item.location,
            item.incident_date,
            `${item.reporter_first_name} ${item.reporter_last_name}`,
            Number(item.pending_claims) > 0 ? "Under review" : "Unclaimed"
          ];
        }).filter(Boolean);
        const csvValue = (value) => `"${String(value ?? "").replaceAll('"', '""')}"`;
        const csv = [["ID", "Item", "Type", "Category", "Location", "Date", "Reported by", "Claim status"], ...rows]
          .map((row) => row.map(csvValue).join(","))
          .join("\r\n");
        const url = URL.createObjectURL(new Blob([`\uFEFF${csv}`], { type: "text/csv;charset=utf-8" }));
        const download = document.createElement("a");
        download.href = url;
        download.download = "campus-finds-reports.csv";
        download.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      });
      loadAdminBrowseSummary();
    }
    loadItems();
    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
      if (!isAdminBrowse && !window.confirm("Are you sure you want to log out?")) return;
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
