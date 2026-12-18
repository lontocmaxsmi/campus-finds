<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$user = campus_require_page_role('student');
$csrfToken = campus_csrf_token();
require_once __DIR__ . DIRECTORY_SEPARATOR . 'student-shell.php';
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
<body class="dashboard-body">
  <div class="dashboard">
    <?php campus_student_sidebar('reports'); ?>
    <main class="dashboard-main">
      <?php campus_student_topbar(campus_public_user($user), $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Your activity</p>
            <h1>My reports &amp; claims</h1>
            <p class="dashboard-subtitle">View your submitted reports and track private ownership claims.</p>
          </div>
          <div class="dashboard-heading-actions">
            <a class="action-link" href="browse-items.php?type=found">⌕ Browse found items</a>
          </div>
        </div>
        <section class="portal-command-hero" aria-labelledby="portal-command-heading">
          <div>
            <p class="dashboard-eyebrow">Personal activity center</p>
            <h2 id="portal-command-heading">Keep every report easy to follow.</h2>
            <p>Review your item reports, ownership claims, Item/ID numbers, and the latest status updates in one place.</p>
          </div>
          <div class="portal-command-status">
            <span><i aria-hidden="true"></i> Account updates active</span>
            <small>Your reports stay private</small>
          </div>
        </section>
        <p class="inline-message" id="activity-message" role="status" aria-live="polite"></p>
        <div class="activity-columns">
          <section class="admin-panel activity-panel" aria-labelledby="my-reports-heading">
            <div class="admin-panel-heading">
              <div><h2 id="my-reports-heading">My item reports</h2><p>Your lost and found reports, including their current visibility status.</p></div>
              <span class="admin-count-pill" id="report-count">0 reports</span>
            </div>
            <div class="activity-list" id="my-report-list"></div>
            <nav class="admin-pagination" id="my-report-pagination" aria-label="My report pages" hidden></nav>
            <div class="admin-empty-state" id="reports-empty" hidden>
              <span aria-hidden="true">▤</span><strong>No reports yet</strong>
              <p>Reports you submit will appear here automatically.</p><a href="report-item.php">Report an item</a>
            </div>
          </section>
          <section class="admin-panel activity-panel" aria-labelledby="my-claims-heading">
            <div class="admin-panel-heading">
              <div><h2 id="my-claims-heading">My ownership claims</h2><p>Proof of ownership is private and reviewed by School Admin.</p></div>
              <span class="admin-count-pill" id="claim-count">0 claims</span>
            </div>
            <div class="claim-status-filters" role="group" aria-label="Filter your claims by status">
              <button type="button" class="active" data-claim-filter="all" aria-pressed="true">All <span data-filter-count>0</span></button>
              <button type="button" data-claim-filter="pending" aria-pressed="false">Waiting <span data-filter-count>0</span></button>
              <button type="button" data-claim-filter="processing" aria-pressed="false">Verified <span data-filter-count>0</span></button>
              <button type="button" data-claim-filter="approved" aria-pressed="false">Approved <span data-filter-count>0</span></button>
              <button type="button" data-claim-filter="ready_for_pickup" aria-pressed="false">Ready for Pickup <span data-filter-count>0</span></button>
              <button type="button" data-claim-filter="rejected" aria-pressed="false">Declined <span data-filter-count>0</span></button>
            </div>
            <div class="activity-list" id="my-claim-list"></div>
            <nav class="admin-pagination" id="my-claim-pagination" aria-label="My ownership claim pages" hidden></nav>
            <div class="admin-empty-state" id="claims-empty" hidden>
              <span aria-hidden="true">♧</span><strong>No claims yet</strong>
              <p>Browse found items and send a private claim if you recognize one.</p><a href="browse-items.php?type=found">Browse found items</a>
            </div>
          </section>
        </div>
        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>Claim evidence is visible only to authorized staff.</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const message = document.querySelector("#activity-message");
    const reportList = document.querySelector("#my-report-list");
    const reportPagination = document.querySelector("#my-report-pagination");
    const claimList = document.querySelector("#my-claim-list");
    const claimPagination = document.querySelector("#my-claim-pagination");
    const filterButtons = Array.from(document.querySelectorAll("[data-claim-filter]"));
    const reportPageSize = 5;
    const claimPageSize = 2;
    let reports = [];
    let reportPage = null;
    let claims = [];
    let claimPage = null;
    let activeFilter = "all";
    let loadingClaims = false;

    const submittedTracking = new URLSearchParams(window.location.search).get("tracking");
    if (submittedTracking) {
      message.textContent = `Report submitted successfully. Your Item/ID number is ${submittedTracking}.`;
    }

    const claimStatusLabels = {
      pending: "Waiting",
      processing: "Verified",
      approved: "Approved",
      ready_for_pickup: "Ready for Pickup",
      rejected: "Declined"
    };
    const claimStatusMessages = {
      pending: "Your claim is waiting for School Admin review.",
      processing: "School Admin verified your ownership proof. The claim is awaiting a decision.",
           ready_for_pickup: "Your item is ready for pickup. Contact School Admin to arrange collection.",
      rejected: "Your ownership claim was declined."
    };

    const claimSteps = [
      { key: "submitted", label: "Submitted" },
      { key: "unverified", label: "Unverified" },
      { key: "waiting", label: "Waiting" },
      { key: "verified", label: "Verified" },
      { key: "approved", label: "Approved" },
      { key: "ready_for_pickup", label: "Ready for Pickup" }
    ];

    function formatClaimTimestamp(value) {
      const timestamp = new Date(String(value).replace(" ", "T"));
      if (Number.isNaN(timestamp.getTime())) return value;
      return new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" }).format(timestamp);
    }

    function addReportCard(report) {
      const card = document.createElement("article");
      card.className = "activity-card claim-card";
      if (Number(report.has_image)) {
        const image = document.createElement("img");
        image.className = "activity-thumbnail";
        image.src = `api.php?action=image&id=${encodeURIComponent(report.id)}`;
        image.alt = report.title;
        image.loading = "lazy";
        card.append(image);
      }
      const content = document.createElement("div");
      content.className = "activity-card-content";
      const title = document.createElement("a");
      title.href = `item-details.php?id=${encodeURIComponent(report.id)}`;
      title.textContent = report.title;
      const subtitle = document.createElement("p");
      const itemDate = new Date(`${report.incident_date}T12:00:00`).toLocaleDateString();
      const itemTime = report.incident_time ? ` · ${String(report.incident_time).slice(0, 5)}` : "";
      subtitle.textContent = `${report.item_type === "found" ? "Found" : "Lost"} · ${report.location} · ${itemDate}${itemTime}`;
      const tracking = document.createElement("p");
      tracking.textContent = `Item/ID number: ${report.tracking_number || "Pending"}`;
      const submitted = document.createElement("p");
      submitted.textContent = `Submitted ${formatClaimTimestamp(report.created_at)}`;
      const footer = document.createElement("div");
      footer.className = "activity-card-footer";
      const badge = document.createElement("span");
      badge.className = `status-pill ${String(report.status).replaceAll("_", "-")}`;
      badge.textContent = report.status === "rejected" ? "Hidden by admin" : report.status.replaceAll("_", " ");
      const viewLink = document.createElement("a");
      viewLink.className = "profile-back-link";
      viewLink.href = title.href;
      viewLink.textContent = "View report";
      footer.append(badge);
      if (report.item_type === "found") {
        const claimBadge = document.createElement("span");
        const claimed = Number(report.is_claimed) === 1;
        claimBadge.className = "status-pill " + (claimed ? "claimed" : "unclaimed");
        claimBadge.textContent = claimed ? "Claimed" : "Unclaimed";
        footer.append(claimBadge);
      }
      footer.append(viewLink);
      content.append(title, subtitle, submitted, tracking, footer);
      card.append(content);
      reportList.append(card);
    }

    function renderReports() {
      const pageCount = Math.ceil(reports.length / reportPageSize);
      reportPage = Math.min(Math.max(reportPage || pageCount, 1), Math.max(pageCount, 1));
      const start = (pageCount - reportPage) * reportPageSize;
      reportList.replaceChildren();
      for (const report of reports.slice(start, start + reportPageSize)) {
        addReportCard(report);
      }

      renderPagination(reportPagination, pageCount, reportPage, (page) => {
        reportPage = page;
        renderReports();
      }, "My report pages", true);
    }

    function renderPagination(container, pageCount, currentPage, onPageChange, label, descending = false) {
      container.replaceChildren();
      container.hidden = pageCount <= 1;
      if (pageCount <= 1) return;

      const addPageButton = (buttonLabel, targetPage, ariaLabel) => {
        const button = document.createElement("button");
        button.type = "button";
        button.className = targetPage === currentPage ? "admin-page-button active" : "admin-page-button";
        button.textContent = buttonLabel;
        button.disabled = targetPage === currentPage;
        button.setAttribute("aria-label", ariaLabel);
        if (targetPage === currentPage) button.setAttribute("aria-current", "page");
        button.addEventListener("click", () => onPageChange(targetPage));
        container.append(button);
      };

      addPageButton("‹", Math.max(currentPage - 1, 1), "Previous, older page");
      const pageNumbers = Array.from({ length: pageCount }, (_, index) => index + 1);
      if (descending) pageNumbers.reverse();
      for (const pageNumber of pageNumbers) {
        addPageButton(String(pageNumber), pageNumber, `Page ${pageNumber}`);
      }
      addPageButton("›", Math.min(currentPage + 1, pageCount), "Next, newer page");
      container.setAttribute("aria-label", label);
    }

    function addClaimCard(claim) {
      const card = document.createElement("article");
      card.className = "activity-card claim-card";
      if (Number(claim.has_image) && claim.item_status !== "rejected") {
        const image = document.createElement("img");
        image.className = "activity-thumbnail";
        image.src = `api.php?action=image&id=${encodeURIComponent(claim.item_id)}`;
        image.alt = "";
        image.loading = "lazy";
        card.append(image);
      }
      const content = document.createElement("div");
      content.className = "activity-card-content";
      const title = document.createElement("a");
      title.href = `item-details.php?id=${encodeURIComponent(claim.item_id)}`;
      title.textContent = claim.title;
      const subtitle = document.createElement("p");
      subtitle.textContent = `Ownership claim · ${claim.location} · ${formatClaimTimestamp(claim.claimed_at)}`;
      if (Number(claim.has_evidence_image)) {
        const evidence = document.createElement("img");
        evidence.className = "activity-thumbnail claim-evidence-thumbnail";
        evidence.src = `api.php?action=claim-image&id=${encodeURIComponent(claim.claim_id)}`;
        evidence.alt = "Your private ownership evidence";
        evidence.loading = "lazy";
        content.append(evidence);
      }
      const statusDetail = document.createElement("p");
      statusDetail.textContent = claimStatusMessages[claim.claim_status] || "Your claim status is up to date.";
      const claimTracking = document.createElement("p");
      claimTracking.textContent = `Claim tracking number: ${claim.claim_tracking_number || "Pending"}`;
      const badge = document.createElement("span");
      badge.className = `status-pill ${claim.claim_status}`;
      badge.textContent = claimStatusLabels[claim.claim_status] || claim.claim_status.replaceAll("_", " ");
      badge.setAttribute("aria-label", `Claim status: ${badge.textContent}`);
      content.append(title, subtitle, statusDetail, claimTracking);
      const footer = document.createElement("div");
      footer.className = "activity-card-footer";
      const reportType = document.createElement("span");
      reportType.className = `status-pill ${claim.item_type}`;
      reportType.textContent = claim.item_type;
      footer.append(reportType, badge);
      content.append(footer);
      card.append(content);

      const progress = document.createElement("section");
      progress.className = "claim-progress";
      progress.setAttribute("aria-label", "Claim progress");
      const stepList = document.createElement("ol");
      stepList.className = "claim-steps";
      const isDeclined = claim.claim_status === "rejected";
      const hasVerifiedProof = Array.isArray(claim.history)
        && claim.history.some((event) => event.status === "verified");
      const visibleSteps = isDeclined
        ? [...claimSteps.slice(0, hasVerifiedProof ? 4 : 3), { key: "rejected", label: "Declined" }]
        : claimSteps;
      const currentIndex = isDeclined
        ? visibleSteps.length - 1
        : ({ pending: 2, processing: 3, approved: 4, ready_for_pickup: 5 }[claim.claim_status] ?? 2);
      for (const [index, stage] of visibleSteps.entries()) {
        const step = document.createElement("li");
        const isCurrent = index === currentIndex;
        const isComplete = index < currentIndex;
        step.className = `claim-step ${isComplete ? "is-complete" : ""} ${isCurrent ? "is-current" : ""} ${stage.key === "rejected" ? "is-declined" : ""}`.trim();
        if (isCurrent) step.setAttribute("aria-current", "step");
        const marker = document.createElement("span");
        marker.className = "claim-step-marker";
        marker.textContent = isComplete ? "✓" : stage.key === "rejected" ? "×" : String(index + 1);
        const label = document.createElement("span");
        label.textContent = stage.label;
        step.append(marker, label);
        stepList.append(step);
      }
      progress.append(stepList);
      card.append(progress);

      const timeline = document.createElement("section");
      timeline.className = "claim-timeline";
      const timelineHeading = document.createElement("h3");
      timelineHeading.textContent = "Timeline Updates";
      const timelineList = document.createElement("ol");
      timelineList.className = "claim-timeline-list";
      const events = Array.isArray(claim.history) && claim.history.length
        ? claim.history
        : [{ details: "Claim successfully submitted.", created_at: claim.claimed_at }];
      for (const event of events) {
        const entry = document.createElement("li");
        const dot = document.createElement("span");
        dot.className = "claim-timeline-dot";
        dot.setAttribute("aria-hidden", "true");
        const text = document.createElement("span");
        text.className = "claim-timeline-entry";
        const time = document.createElement("time");
        time.dateTime = String(event.created_at);
        time.textContent = formatClaimTimestamp(event.created_at);
        const details = document.createElement("span");
        details.textContent = event.details;
        text.append(time, details);
        entry.append(dot, text);
        timelineList.append(entry);
      }
      timeline.append(timelineHeading, timelineList);
      card.append(timeline);
      claimList.append(card);
    }

    function renderClaims() {
      const visibleClaims = activeFilter === "all" ? claims : claims.filter((claim) => claim.claim_status === activeFilter);
      const pageCount = Math.ceil(visibleClaims.length / claimPageSize);
      claimPage = Math.min(Math.max(claimPage || pageCount, 1), Math.max(pageCount, 1));
      const start = (pageCount - claimPage) * claimPageSize;
      claimList.replaceChildren();
      for (const claim of visibleClaims.slice(start, start + claimPageSize)) {
        addClaimCard(claim);
      }
      renderPagination(claimPagination, pageCount, claimPage, (page) => {
        claimPage = page;
        renderClaims();
      }, "My ownership claim pages", true);

      const emptyState = document.querySelector("#claims-empty");
      emptyState.hidden = visibleClaims.length > 0;
      const filterLabels = { processing: "verified", pending: "waiting", approved: "approved", ready_for_pickup: "ready for pickup", rejected: "declined" };
      emptyState.querySelector("strong").textContent = activeFilter === "all"
        ? "No claims yet"
        : `No ${filterLabels[activeFilter] || "matching"} claims yet`;
      emptyState.querySelector("p").textContent = activeFilter === "all"
        ? "Browse found items and send a private claim if you recognize one."
        : activeFilter === "processing"
          ? "Verified claims awaiting a decision from School Admin will appear here automatically."
          : `Your ${filterLabels[activeFilter] || "matching"} claims will appear here.`;
      emptyState.querySelector("a").hidden = claims.length !== 0 || activeFilter !== "all";
    }

    function updateClaimFilterCounts() {
      for (const button of filterButtons) {
        const filter = button.dataset.claimFilter;
        const count = filter === "all" ? claims.length : claims.filter((claim) => claim.claim_status === filter).length;
        button.querySelector("[data-filter-count]").textContent = count;
        button.setAttribute("aria-pressed", String(filter === activeFilter));
        button.classList.toggle("active", filter === activeFilter);
      }
    }

    for (const button of filterButtons) {
      button.addEventListener("click", () => {
        activeFilter = button.dataset.claimFilter;
        claimPage = null;
        loadActivity();
      });
    }

    async function loadActivity() {
      if (loadingClaims) return;
      loadingClaims = true;
      try {
        const response = await fetch("api.php?action=my-items", { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Unable to load your claims.");
        const previousReportPageCount = Math.ceil(reports.length / reportPageSize);
        const wasOnNewestReportPage = reportPage === null || previousReportPageCount === 0 || reportPage === previousReportPageCount;
        reports = Array.isArray(result.reports) ? result.reports : [];
        if (wasOnNewestReportPage) {
          reportPage = Math.ceil(reports.length / reportPageSize);
        }
        renderReports();
        document.querySelector("#report-count").textContent = `${reports.length} report${reports.length === 1 ? "" : "s"}`;
        document.querySelector("#reports-empty").hidden = reports.length > 0;
        const previousVisibleClaims = activeFilter === "all" ? claims : claims.filter((claim) => claim.claim_status === activeFilter);
        const previousClaimPageCount = Math.ceil(previousVisibleClaims.length / claimPageSize);
        const wasOnNewestClaimPage = claimPage === null || previousClaimPageCount === 0 || claimPage === previousClaimPageCount;
        claims = result.claims;
        if (wasOnNewestClaimPage) {
          const visibleClaims = activeFilter === "all" ? claims : claims.filter((claim) => claim.claim_status === activeFilter);
          claimPage = Math.ceil(visibleClaims.length / claimPageSize);
        }
        renderClaims();
        document.querySelector("#claim-count").textContent = `${claims.length} claim${claims.length === 1 ? "" : "s"}`;
        updateClaimFilterCounts();
        message.textContent = "";
      } catch (error) {
        console.error("Unable to load student activity.", error);
        message.textContent = error.message;
      } finally {
        loadingClaims = false;
      }
    }

    loadActivity();
    window.setInterval(loadActivity, 15000);
    document.addEventListener("visibilitychange", () => {
      if (document.visibilityState === "visible") loadActivity();
    });
    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
      if (!window.confirm("Are you sure you want to log out?")) return;
      const button = event.currentTarget;
      try {
        const response = await fetch("api.php?action=logout", { method: "POST", credentials: "same-origin", headers: { "X-CSRF-Token": button.dataset.csrf } });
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
