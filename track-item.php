<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$user = campus_require_page_roles(['student', 'staff', 'admin']);
$isAdmin = in_array($user['role'], ['admin', 'super_admin'], true);
$csrfToken = campus_csrf_token();
$initialTracking = strtoupper(trim((string) ($_GET['tracking'] ?? '')));
if (!preg_match('/^(CF|CL)-\d{4}-\d{6,}$/', $initialTracking)) {
    $initialTracking = '';
}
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
  <title>Track your ticket · Campus Finds</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body<?= $isAdmin ? ' admin-dashboard-body' : '' ?>">
  <div class="dashboard">
    <?php if ($isAdmin) { campus_admin_navigation('tracking'); } else { campus_student_sidebar('tracking'); } ?>
    <main class="dashboard-main">
      <?php if ($isAdmin) { campus_admin_topbar($user, $csrfToken); } else { campus_student_topbar(campus_public_user($user), $csrfToken); } ?>
      <div class="dashboard-content tracking-page-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Ticket tracking</p>
            <h1>Find your ticket</h1>
            <p class="dashboard-subtitle">Enter your report or claim tracking number to see the current status and update history.</p>
          </div>
          <div class="dashboard-heading-actions">
            <a class="action-link" href="<?= $isAdmin ? 'admin-dashboard.php' : 'my-reports.php' ?>">← Back to activity</a>
          </div>
        </div>

        <section class="tracking-lookup-layout" aria-label="Ticket lookup">
          <div class="tracking-number-card">
            <div class="tracking-number-card-heading">
              <span class="tracking-number-card-icon" aria-hidden="true">#</span>
              <div>
                <p class="dashboard-eyebrow">Private ticket lookup</p>
                <h2>Item/ID number</h2>
                <p>Use the CF item number or CL claim ticket shown after submission.</p>
              </div>
            </div>
            <div class="tracking-private-badge"><span aria-hidden="true">●</span> Private to your account</div>
            <form id="tracking-form" class="tracking-number-form" novalidate>
              <label for="tracking-number-input">Enter tracking number</label>
              <input id="tracking-number-input" name="trackingNumber" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32" placeholder="CF-2026-000001" value="<?= htmlspecialchars($initialTracking, ENT_QUOTES, 'UTF-8') ?>" aria-describedby="tracking-input-hint" required>
              <button class="submit-button" type="submit"><span>Find ticket</span><span aria-hidden="true">→</span></button>
              <p class="tracking-input-hint" id="tracking-input-hint">Dashes are added automatically. Example: CL-2026-000001.</p>
            </form>
            <p class="tracking-message" id="tracking-message" role="status" aria-live="polite"></p>
          </div>

          <aside class="tracking-help-card" aria-labelledby="tracking-help-heading">
            <p class="dashboard-eyebrow">How it works</p>
            <h2 id="tracking-help-heading">One code, one live update.</h2>
            <ol>
              <li><strong>Submit a report or claim</strong><span>A tracking number is generated automatically.</span></li>
              <li><strong>Enter the code</strong><span>Use the complete CF or CL tracking number.</span></li>
              <li><strong>Check progress</strong><span>View the latest status and the complete history.</span></li>
            </ol>
          </aside>
        </section>

        <section class="tracking-result-card" id="tracking-result" aria-labelledby="tracking-result-heading" hidden>
          <div class="tracking-result-top">
            <div>
              <p class="dashboard-eyebrow">Ticket found</p>
              <h2 id="tracking-result-heading"></h2>
              <p class="tracking-result-number">Tracking number <strong id="tracking-result-number"></strong></p>
            </div>
            <div class="tracking-result-status">
              <span>Current status</span>
              <strong id="tracking-result-status"></strong>
              <p id="tracking-result-description"></p>
            </div>
          </div>
          <div class="tracking-result-meta" id="tracking-result-meta"></div>
          <div class="tracking-history">
            <div class="tracking-history-heading">
              <div>
                <p class="dashboard-eyebrow">Activity timeline</p>
                <h3>Status history</h3>
              </div>
              <span>Newest updates appear below.</span>
            </div>
            <ol id="tracking-timeline"></ol>
          </div>
        </section>

        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>Keep your Item/ID number for follow-up.</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const initialTracking = <?= json_encode($initialTracking, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const trackingPattern = /^(CF|CL)-\d{4}-\d{6,}$/;
    const form = document.querySelector("#tracking-form");
    const input = document.querySelector("#tracking-number-input");
    const message = document.querySelector("#tracking-message");
    const resultPanel = document.querySelector("#tracking-result");
    const timeline = document.querySelector("#tracking-timeline");
    const submitButton = form.querySelector("button[type='submit']");

    function formatTimestamp(value) {
      const date = new Date(String(value || "").replace(" ", "T"));
      return Number.isNaN(date.getTime())
        ? String(value || "")
        : new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" }).format(date);
    }

    function formatTrackingNumber(value) {
      const compact = String(value).toUpperCase().replace(/[^A-Z0-9]/g, "");
      const prefix = compact.slice(0, 2).replace(/[^A-Z]/g, "");
      const digits = compact.slice(2).replace(/\D/g, "");
      const year = digits.slice(0, 4);
      const serial = digits.slice(4);
      return `${prefix}${prefix.length === 2 ? "-" : ""}${year}${year.length === 4 ? "-" : ""}${serial}`;
    }

    function addMeta(label, value) {
      const item = document.createElement("div");
      item.className = "tracking-meta-item";
      const labelElement = document.createElement("span");
      labelElement.textContent = label;
      const valueElement = document.createElement("strong");
      valueElement.textContent = value || "—";
      item.append(labelElement, valueElement);
      return item;
    }

    function renderTicket(payload) {
      const item = payload.item || {};
      document.querySelector("#tracking-result-heading").textContent = `${item.item_type === "found" ? "Found" : "Lost"} item · ${item.title || "Untitled report"}`;
      document.querySelector("#tracking-result-number").textContent = item.tracking_number || "—";
      document.querySelector("#tracking-result-status").textContent = item.status_label || item.status || "Unknown";
      document.querySelector("#tracking-result-description").textContent = item.status_description || "The latest ticket status is shown here.";

      const meta = document.querySelector("#tracking-result-meta");
      meta.replaceChildren(
        addMeta("Item type", item.item_type === "found" ? "Found item" : "Lost item"),
        addMeta("Category", item.category),
        addMeta("Reported date", item.incident_date),
        addMeta("Submitted", formatTimestamp(item.created_at))
      );

      timeline.replaceChildren();
      const events = Array.isArray(payload.history) ? payload.history : [];
      if (!events.length) {
        const empty = document.createElement("li");
        empty.className = "tracking-timeline-empty";
        empty.textContent = "No status history is available yet.";
        timeline.append(empty);
      } else {
        for (const event of events) {
          const entry = document.createElement("li");
          entry.className = "tracking-timeline-entry";
          const marker = document.createElement("span");
          marker.className = "tracking-timeline-marker";
          marker.setAttribute("aria-hidden", "true");
          const content = document.createElement("div");
          content.className = "tracking-timeline-copy";
          const heading = document.createElement("strong");
          heading.textContent = event.event_label || "Ticket update";
          const detail = document.createElement("p");
          detail.textContent = event.details || "Ticket activity recorded.";
          const date = document.createElement("small");
          date.textContent = formatTimestamp(event.event_at);
          content.append(heading, detail, date);
          entry.append(marker, content);
          timeline.append(entry);
        }
      }
      resultPanel.hidden = false;
    }

    async function loadTicket(value) {
      const normalized = String(value || "").trim().toUpperCase().replace(/\s+/g, "");
      input.value = normalized;
      message.className = "tracking-message";
      resultPanel.hidden = true;
      if (!trackingPattern.test(normalized)) {
        message.textContent = "Enter the complete tracking number in the format CF-2026-000001 or CL-2026-000001.";
        message.classList.add("error");
        input.focus();
        return;
      }

      message.textContent = "Finding your ticket…";
      submitButton.disabled = true;
      try {
        const response = await fetch(`api.php?action=item-tracking&trackingNumber=${encodeURIComponent(normalized)}`, { credentials: "same-origin" });
        const raw = await response.text();
        let result;
        try {
          result = JSON.parse(raw);
        } catch {
          throw new Error("The server returned an invalid response. Please try again.");
        }
        if (!response.ok) throw new Error(result.error || "Could not load this ticket.");
        renderTicket(result);
        message.textContent = "Ticket status is up to date.";
        window.requestAnimationFrame(() => {
          resultPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        });
      } catch (error) {
        message.textContent = error.message || "Could not load this ticket.";
        message.classList.add("error");
      } finally {
        submitButton.disabled = false;
      }
    }

    input.addEventListener("keydown", (event) => {
      const start = input.selectionStart;
      const end = input.selectionEnd;
      if (start !== end) return;

      let deleteIndex = -1;
      if (event.key === "Backspace" && start > 0 && input.value[start - 1] === "-") {
        deleteIndex = start - 2;
      } else if (event.key === "Delete" && input.value[start] === "-") {
        deleteIndex = start + 1;
      }
      if (deleteIndex < 0 || deleteIndex >= input.value.length) return;

      event.preventDefault();
      input.value = input.value.slice(0, deleteIndex) + input.value.slice(deleteIndex + 1);
      input.setSelectionRange(deleteIndex, deleteIndex);
      input.dispatchEvent(new Event("input", { bubbles: true }));
    });

    input.addEventListener("input", () => {
      const previousValue = input.value;
      const cursorPosition = input.selectionStart ?? previousValue.length;
      const charactersBeforeCursor = previousValue.slice(0, cursorPosition).replace(/[^A-Z0-9]/gi, "").length;
      input.value = formatTrackingNumber(previousValue);

      let nextCursorPosition = 0;
      let charactersPlaced = 0;
      while (nextCursorPosition < input.value.length && charactersPlaced < charactersBeforeCursor) {
        if (/[A-Z0-9]/i.test(input.value[nextCursorPosition])) charactersPlaced++;
        nextCursorPosition++;
      }
      while (input.value[nextCursorPosition] === "-") nextCursorPosition++;
      input.setSelectionRange(nextCursorPosition, nextCursorPosition);
    });
    form.addEventListener("submit", (event) => {
      event.preventDefault();
      loadTicket(input.value);
    });
    if (initialTracking) loadTicket(initialTracking);

    const logoutButton = document.querySelector("[data-logout]");
    if (logoutButton) {
      logoutButton.addEventListener("click", async () => {
        try {
          const response = await fetch("api.php?action=logout", {
            method: "POST",
            credentials: "same-origin",
            headers: { "X-CSRF-Token": logoutButton.dataset.csrf }
          });
          if (!response.ok) throw new Error("Unable to end this session.");
          window.location.href = "index.html";
        } catch (error) {
          window.alert(error.message || "Could not log out. Check your connection and try again.");
        }
      });
    }
  </script>
</body>
</html>
