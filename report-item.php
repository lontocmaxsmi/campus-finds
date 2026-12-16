<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$user = campus_require_page_roles(['student', 'staff', 'admin']);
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
<body class="dashboard-body<?= $isAdmin ? ' admin-dashboard-body admin-item-report-body' : '' ?>">
  <div class="dashboard">
    <?php if ($isAdmin) { campus_admin_navigation('report'); } else { campus_student_sidebar('report', $csrfToken); } ?>
    <main class="dashboard-main">
      <?php if ($isAdmin) { campus_admin_topbar($user, $csrfToken); } else { campus_student_topbar(campus_public_user($user)); } ?>
      <div class="dashboard-content">
        <section class="report-page" aria-labelledby="report-heading">
          <h1 id="report-heading">Report a lost or found item</h1>
          <p class="profile-intro">Share enough detail to help identify the item. New reports appear in student browse right away; School Admin can hide reports when needed.</p>
          <?php if ($isAdmin && filter_var($_GET['reported'] ?? null, FILTER_VALIDATE_INT)): ?>
            <p class="profile-notice" role="status">
              Your report was submitted. Tracking number:
              <strong><?= htmlspecialchars((string) ($_GET['tracking'] ?? 'Unavailable'), ENT_QUOTES, 'UTF-8') ?></strong>
            </p>
          <?php endif; ?>
          <div class="report-layout report-start-layout">
            <section class="profile-card report-type-picker" id="report-type-picker" aria-label="Choose a report type">
              <div class="report-type-options">
                <button class="report-type-option" type="button" data-report-type="lost" aria-pressed="false">
                  <span class="report-type-icon" aria-hidden="true">⌕</span>
                  <span>I Lost an Item</span>
                </button>
                <button class="report-type-option" type="button" data-report-type="found" aria-pressed="false">
                  <span class="report-type-icon" aria-hidden="true">☑</span>
                  <span>I Found an Item</span>
                </button>
              </div>
              <p class="report-type-prompt">Select an option above to open the report form</p>
            </section>
            <?php if (!$isAdmin): ?>
              <aside class="report-guidance">
                <h2>Keep your report safe</h2>
                <ul>
                  <li>Do not post passwords or full card/ID numbers.</li>
                  <li>Specific proof of ownership should be sent privately through a claim.</li>
                  <li>New reports appear in student browse right away. Do not include private information.</li>
                  <li>Bring your student ID when coordinating an item return.</li>
                </ul>
              </aside>
            <?php endif; ?>
          </div>
          <form class="profile-card report-form<?= $isAdmin ? ' admin-item-report-form' : '' ?>" id="report-form" hidden>
            <input id="item-type" name="itemType" type="hidden" value="">
            <div class="report-form-selected-type">
              <span class="report-form-selected-icon" id="report-form-selected-icon" aria-hidden="true"></span>
              <strong id="report-form-selected-label"></strong>
              <button class="report-change-type" id="report-change-type" type="button">Change</button>
            </div>
              <div class="field">
                <label for="item-title">Item name</label>
                <input id="item-title" name="title" type="text" maxlength="120" placeholder="e.g. Green water bottle" required>
              </div>
              <div class="field">
                <label for="item-brand">Brand <span class="field-optional">(optional)</span></label>
                <input id="item-brand" name="brand" type="text" maxlength="100" placeholder="e.g. Adidas">
                <p class="field-hint">Enter the brand only if you know it. Leave blank if it is unknown; the matcher will not guess.</p>
              </div>
              <div class="report-form-grid">
                <div class="field">
                  <label for="item-category">Category</label>
                  <select id="item-category" name="category" required>
                    <option value="">Choose a category</option>
                    <option>Electronics</option>
                    <option>ID / Cards</option>
                    <option>Books &amp; School Supplies</option>
                    <option>Personal Items</option>
                    <option>Clothing &amp; Accessories</option>
                    <option>Keys</option>
                    <option>Other</option>
                  </select>
                </div>
                <div class="field">
                  <label for="incident-date">Date lost or found</label>
                  <input id="incident-date" name="incidentDate" type="date" required>
                </div>
              </div>
              <div class="field">
                <label for="incident-time">Approximate time lost or found <span class="field-optional">(optional)</span></label>
                <input id="incident-time" name="incidentTime" type="time">
              </div>
              <div class="field">
                <label for="item-location">Location on campus</label>
                <select id="item-location" name="location" required><option value="">Choose a campus location</option><optgroup label="Ground Floor"><option>Stock Room</option><option>HRM Laboratory – Cold Kitchen</option><option>HRM Laboratory – Hot Kitchen</option><option>Hospitality Management Unit Faculty Room</option><option>Hotel El Chabacano</option><option>Chabacano Extension</option><option>Comfort Room (CR)</option><option>Information Technology Department</option><option>HRM Stockroom</option><option>Registrar's Office</option><option>Property Office</option><option>Guidance Office</option><option>Counseling Area</option><option>Testing Room</option><option>OSAS Office</option><option>CSO Office</option><option>Computer Laboratory 5</option><option>Computer Laboratory 4</option><option>Computer Laboratory 3 – Internet Laboratory</option><option>Computer Laboratory 2 – AVR / Multimedia Laboratory</option><option>Computer Laboratory 1 – AVR / Multimedia Laboratory</option><option>QA Office</option><option>Support Staff Office</option><option>Admin Office</option><option>Records Room</option><option>Electrical Room</option><option>Lobby</option><option>Canteen</option><option>Fountain (Back Area)</option></optgroup><optgroup label="Second Floor"><option>Room 219</option><option>Room 217</option><option>Room 216</option><option>Library Extension</option><option>Library</option><option>Reading Room</option><option>Room 214</option><option>Room 212</option><option>Room 211</option><option>Room 210</option><option>Room 209</option><option>Room 208</option><option>Room 207</option><option>Room 206</option><option>Room 205</option><option>Room 204</option><option>Room 203</option><option>Room 201</option><option>Entrepreneurial Laboratory</option><option>Department of Teacher Education and Languages</option><option>Department of Arts and Sciences</option><option>Comfort Room (CR)</option><option>Fire Lane</option></optgroup></select>
              </div>
              <div class="field">
                <label for="item-description">Description</label>
                <textarea id="item-description" name="description" rows="5" minlength="15" maxlength="2000" placeholder="Describe the item and any helpful identifying details. Do not include passwords or sensitive personal information." required></textarea>
              </div>
              <div class="field">
                <span class="field-label">Photos <span class="field-optional">(optional, up to 4 views, max 5 MB each)</span></span>
                <div class="report-image-angle-grid" role="group" aria-label="Item photos by angle">
                  <div class="report-image-angle-field">
                    <label for="item-image-front">Front</label>
                    <input id="item-image-front" class="item-angle-image" data-view-angle="front" type="file" accept="image/jpeg,image/png,image/webp">
                  </div>
                  <div class="report-image-angle-field">
                    <label for="item-image-back">Back</label>
                    <input id="item-image-back" class="item-angle-image" data-view-angle="back" type="file" accept="image/jpeg,image/png,image/webp">
                  </div>
                  <div class="report-image-angle-field">
                    <label for="item-image-left">Left</label>
                    <input id="item-image-left" class="item-angle-image" data-view-angle="left" type="file" accept="image/jpeg,image/png,image/webp">
                  </div>
                  <div class="report-image-angle-field">
                    <label for="item-image-right">Right</label>
                    <input id="item-image-right" class="item-angle-image" data-view-angle="right" type="file" accept="image/jpeg,image/png,image/webp">
                  </div>
                </div>
                <p class="field-hint">
                  Add any views you have; front, back, left, and right are optional.
                  Avoid photos showing student IDs, phone numbers, or private information.
                </p>
                <div id="image-preview" class="report-image-preview"></div>
                <button class="filter-button category-suggestion-action" id="suggest-category-button" type="button" disabled>AI: Suggest category from photos</button>
                <p class="field-hint" id="category-suggestion-message" role="status" aria-live="polite"></p>
                <button class="filter-button category-suggestion-action" id="apply-category-suggestion" type="button" hidden>Use suggested category</button>
              </div>
              <div class="profile-actions">
                <button class="submit-button" id="submit-report" type="submit">Submit report</button>
                <a class="profile-back-link" href="<?= $isAdmin ? 'admin-dashboard.php' : 'browse-items.php' ?>">Cancel</a>
              </div>
              <p class="profile-message" id="report-message" role="status" aria-live="polite"></p>
            </form>
          <dialog class="privacy-consent-dialog" id="privacy-consent-dialog" aria-labelledby="privacy-consent-title" aria-describedby="privacy-consent-copy">
            <form method="dialog" class="privacy-consent-content">
              <h2 id="privacy-consent-title">Privacy notice for item reports</h2>
              <div id="privacy-consent-copy">
                <p>Campus Finds will process your account details and the information and photos you provide to record and manage this lost-and-found report, review it, and help coordinate the return of an item.</p>
                <p>Your report and photos may be accessed by authorized School Admin staff. Published item information may be shown to the campus community. Do not include passwords, full ID numbers, or other sensitive personal information.</p>
                <p>If you request a category suggestion, the selected photos are analyzed on this server alongside photos from published reports. They are not sent to an external AI service.</p>
                <p>Your information will be kept only as long as needed for these purposes and applicable CvSU records policies. You may ask about your personal data or exercise your data privacy rights through the CvSU Data Protection Officer using the university’s official channels.</p>
              </div>
              <label class="privacy-consent-check"><input id="privacy-consent-ack" type="checkbox" required> I have read this privacy notice and agree to submit the information in this report for these purposes.</label>
              <div class="profile-actions">
                <button class="submit-button" id="privacy-consent-continue" type="button">Agree and submit report</button>
                <button class="report-change-type" type="button" id="privacy-consent-cancel">Go back</button>
              </div>
            </form>
          </dialog>
          <aside class="report-guidance" hidden>
              <span class="guide-shield" aria-hidden="true">♧</span>
              <h2>Keep your report safe</h2>
              <ul>
                <li>Do not post passwords or full card/ID numbers.</li>
                <li>Specific proof of ownership should be sent privately through a claim.</li>
                <li>Found items are published only after School Admin review.</li>
                <li>Bring your student ID when coordinating an item return.</li>
              </ul>
          </aside>
          <?php if ($isAdmin): ?>
            <section class="admin-panel admin-item-report-table" id="admin-item-report-table" aria-labelledby="admin-item-report-heading" hidden>
              <div class="admin-panel-heading">
                <div>
                  <h2 id="admin-item-report-heading">Recent item reports</h2>
                  <p>Reports submitted to Campus Finds, shown in a table for review.</p>
                </div>
                <span class="admin-count-pill" id="admin-item-report-count">Loading…</span>
              </div>
              <p class="admin-data-error" id="admin-item-report-error" role="status" hidden></p>
              <div class="admin-table-wrap">
                <table class="admin-table">
                  <thead>
                    <tr><th>Item report</th><th>Type</th><th>Location</th><th>Reported by</th><th>Lost/found date and time</th><th>Submitted</th><th>Status</th><th>Action</th></tr>
                  </thead>
                  <tbody id="admin-item-report-rows"></tbody>
                </table>
              </div>
              <div class="admin-empty-state" id="admin-item-report-empty" hidden>
                <span aria-hidden="true">▤</span><strong>No reports yet</strong><p>Submitted lost-and-found reports will appear here.</p>
              </div>
            </section>
          <?php endif; ?>
        </section>
        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <?php if (!$isAdmin): ?><span>Reports and images are stored in the campus database.</span><?php endif; ?>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const form = document.querySelector("#report-form");
    const message = document.querySelector("#report-message");
    const imageInputs = Array.from(document.querySelectorAll(".item-angle-image"));
    const imagePreview = document.querySelector("#image-preview");
    const categorySelect = document.querySelector("#item-category");
    const suggestCategoryButton = document.querySelector("#suggest-category-button");
    const categorySuggestionMessage = document.querySelector("#category-suggestion-message");
    const applyCategorySuggestionButton = document.querySelector("#apply-category-suggestion");
    const submitButton = document.querySelector("#submit-report");
    const privacyConsentDialog = document.querySelector("#privacy-consent-dialog");
    const privacyConsentAck = document.querySelector("#privacy-consent-ack");
    let privacyConsentConfirmed = false;
    const reportTypePicker = document.querySelector("#report-type-picker");
    const reportForm = document.querySelector("#report-form");
    const reportTypeInput = document.querySelector("#item-type");
    const reportSelectedLabel = document.querySelector("#report-form-selected-label");
    const reportSelectedIcon = document.querySelector("#report-form-selected-icon");
    const adminReportTable = document.querySelector("#admin-item-report-table");
    const csrfToken = document.querySelector("[data-logout]").dataset.csrf;
    const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
    if (isAdmin && new URLSearchParams(window.location.search).has("reported") && adminReportTable) {
      adminReportTable.hidden = false;
    }
    const localToday = new Date();
    localToday.setMinutes(localToday.getMinutes() - localToday.getTimezoneOffset());
    document.querySelector("#incident-date").max = localToday.toISOString().slice(0, 10);

    function formatIncidentDateTime(date, time) {
      const formattedDate = new Date(`${date}T12:00:00`).toLocaleDateString();
      if (!time) return formattedDate;
      const [hours, minutes] = String(time).split(":");
      const parsedTime = new Date(2000, 0, 1, Number(hours), Number(minutes));
      const formattedTime = Number.isNaN(parsedTime.getTime())
        ? String(time).slice(0, 5)
        : parsedTime.toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });
      return `${formattedDate} · ${formattedTime}`;
    }

    function chooseReportType(type) {
      if (!["lost", "found"].includes(type)) return;
      reportTypeInput.value = type;
      reportSelectedLabel.textContent = type === "lost" ? "I Lost an Item" : "I Found an Item";
      reportSelectedIcon.textContent = type === "lost" ? "⌕" : "☑";
      document.querySelectorAll("[data-report-type]").forEach((option) => {
        option.setAttribute("aria-pressed", String(option.dataset.reportType === type));
      });
      reportForm.hidden = false;
      reportTypePicker.hidden = true;
      if (adminReportTable) adminReportTable.hidden = false;
      document.querySelector("#item-title").focus({ preventScroll: true });
    }

    document.querySelectorAll("[data-report-type]").forEach((option) => {
      option.addEventListener("click", () => chooseReportType(option.dataset.reportType));
    });
    document.querySelector("#report-change-type").addEventListener("click", () => {
      reportForm.hidden = true;
      reportTypePicker.hidden = false;
      if (adminReportTable) adminReportTable.hidden = true;
      document.querySelector(`[data-report-type="${reportTypeInput.value}"]`)?.focus({ preventScroll: true });
    });

    async function loadAdminItemReports() {
      if (!isAdmin) return;
      const rows = document.querySelector("#admin-item-report-rows");
      const count = document.querySelector("#admin-item-report-count");
      const empty = document.querySelector("#admin-item-report-empty");
      const errorMessage = document.querySelector("#admin-item-report-error");
      try {
        const response = await fetch("api.php?action=admin-items", { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Unable to load item reports.");
        const reports = [...result.items].sort((first, second) =>
          new Date(second.created_at).getTime() - new Date(first.created_at).getTime()
        );
        rows.replaceChildren();
        errorMessage.hidden = true;
        count.textContent = `${reports.length} report${reports.length === 1 ? "" : "s"}`;
        empty.hidden = reports.length > 0;
        for (const report of reports) {
          const row = document.createElement("tr");
          const itemCell = document.createElement("td");
          const title = document.createElement("strong");
          title.textContent = report.title;
          const category = document.createElement("small");
          category.className = "table-secondary";
          category.textContent = report.category;
          const tracking = document.createElement("small");
          tracking.className = "table-secondary";
          tracking.textContent = `Tracking: ${report.tracking_number || "Unavailable"}`;
          itemCell.append(title, document.createElement("br"), category, document.createElement("br"), tracking);
          row.append(itemCell);
          for (const value of [
            report.item_type,
            report.location,
            `${report.reporter_first_name} ${report.reporter_last_name}`,
            formatIncidentDateTime(report.incident_date, report.incident_time),
            new Date(report.created_at).toLocaleString()
          ]) {
            const cell = document.createElement("td");
            cell.textContent = value || "—";
            row.append(cell);
          }
          const statusCell = document.createElement("td");
          const status = document.createElement("span");
          status.className = `status-pill ${report.status.replaceAll("_", "-")}`;
          status.textContent = report.status.replaceAll("_", " ");
          statusCell.append(status);
          row.append(statusCell);
          const actionCell = document.createElement("td");
          if (report.status === "pending") {
            actionCell.className = "admin-review-actions";
            actionCell.append(
              makeItemReviewButton("Publish", "review-approve", report.id, "published"),
              makeItemReviewButton("Reject", "review-reject", report.id, "rejected")
            );
          } else if (report.status === "published") {
            actionCell.append(makeItemReviewButton("Hide", "review-reject", report.id, "rejected"));
          } else {
            actionCell.textContent = "Hidden";
          }
          row.append(actionCell);
          rows.append(row);
        }
      } catch (error) {
        console.error("Unable to load admin item reports.", error);
        errorMessage.textContent = error.message || "Unable to load item reports.";
        errorMessage.hidden = false;
        count.textContent = "Unavailable";
      }
    }

    function makeItemReviewButton(label, className, itemId, status) {
      const button = document.createElement("button");
      button.type = "button";
      button.className = className;
      button.textContent = label;
      button.addEventListener("click", async () => {
        const errorMessage = document.querySelector("#admin-item-report-error");
        button.disabled = true;
        try {
          const response = await fetch("api.php?action=admin-item-status", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
            body: JSON.stringify({ itemId, status })
          });
          const result = await response.json();
          if (!response.ok) throw new Error(result.error || "The report review could not be saved.");
          errorMessage.hidden = true;
          await loadAdminItemReports();
        } catch (error) {
          console.error("Unable to review an item report.", error);
          errorMessage.textContent = error.message || "The report review could not be saved.";
          errorMessage.hidden = false;
          button.disabled = false;
        }
      });
      return button;
    }

    function readImage(file) {
      return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.addEventListener("load", () => resolve(reader.result));
        reader.addEventListener("error", () => reject(new Error("Could not read the selected image.")));
        reader.readAsDataURL(file);
      });
    }

   
let selectedImages = [];
let suggestedCategory = null;
let categorySuggestionRequest = 0;

const photoAngleOrder = ["front", "back", "left", "right"];
const photoAngleLabels = {
  front: "Front",
  back: "Back",
  left: "Left",
  right: "Right"
};
const allowedImageTypes = ["image/jpeg", "image/png", "image/webp"];

imageInputs.forEach((imageInput) => {
  imageInput.addEventListener("change", () => {
    const file = imageInput.files[0];
    if (!file) return;
    const angle = imageInput.dataset.viewAngle;

    if (file.size > 5 * 1024 * 1024 || !allowedImageTypes.includes(file.type)) {
      selectedImages = selectedImages.filter((image) => image.angle !== angle);
      imageInput.value = "";
      renderImagePreviews();
      message.textContent = "Each angle photo must be JPEG, PNG, or WebP and no larger than 5 MB.";
      message.classList.add("error");
      return;
    }

    selectedImages = selectedImages.filter((image) => image.angle !== angle);
    selectedImages.push({ file, angle });
    selectedImages.sort(
      (first, second) => photoAngleOrder.indexOf(first.angle) - photoAngleOrder.indexOf(second.angle)
    );
    message.textContent = "";
    message.classList.remove("error");
    renderImagePreviews();
  });
});

function renderImagePreviews() {
  categorySuggestionRequest += 1;
  suggestedCategory = null;
  categorySuggestionMessage.textContent = "";
  categorySuggestionMessage.classList.remove("error");
  suggestCategoryButton.disabled = selectedImages.length === 0;
  applyCategorySuggestionButton.hidden = true;
  imagePreview.querySelectorAll("img").forEach((image) => URL.revokeObjectURL(image.src));
  imagePreview.innerHTML = "";

  selectedImages.forEach((selectedImage) => {
    const container = document.createElement("div");
    container.className = "selected-image-preview";

    const angleLabel = document.createElement("strong");
    angleLabel.textContent = photoAngleLabels[selectedImage.angle];
    const image = document.createElement("img");
    image.src = URL.createObjectURL(selectedImage.file);
    image.alt = `${photoAngleLabels[selectedImage.angle]} view of the selected item`;
    image.className = "report-image-preview";

    const removeButton = document.createElement("button");
    removeButton.type = "button";
    removeButton.textContent = "Remove";
    removeButton.addEventListener("click", () => {
      selectedImages = selectedImages.filter((image) => image.angle !== selectedImage.angle);
      const input = imageInputs.find((imageInput) => imageInput.dataset.viewAngle === selectedImage.angle);
      if (input) input.value = "";
      renderImagePreviews();
    });

    container.append(angleLabel, image, removeButton);
    imagePreview.appendChild(container);
  });
}

suggestCategoryButton.addEventListener("click", async () => {
  if (selectedImages.length === 0) return;

  const requestId = ++categorySuggestionRequest;
  suggestCategoryButton.disabled = true;
  applyCategorySuggestionButton.hidden = true;
  categorySuggestionMessage.classList.remove("error");
  categorySuggestionMessage.textContent = "Analyzing the selected photos locally...";

  try {
    const imageData = await Promise.all(
      selectedImages.map((selectedImage) => readImage(selectedImage.file))
    );
    const response = await fetch("api.php?action=suggest-category", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
      body: JSON.stringify({ imageData })
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || "Could not suggest a category.");
    if (requestId !== categorySuggestionRequest) return;

    if (!result.available) {
      categorySuggestionMessage.textContent = result.message || "A category suggestion is not available.";
      return;
    }

    suggestedCategory = result.category;
    categorySuggestionMessage.textContent =
      `AI suggestion: ${result.category}. Based on ${result.neighbors} similar reports; ` +
      `nearest similarity ${result.nearestSimilarityPercent}% and vote share ${result.voteSharePercent}%. ` +
      "This is an estimate; review it before applying.";
    applyCategorySuggestionButton.hidden = false;
  } catch (error) {
    if (requestId !== categorySuggestionRequest) return;
    console.error("Unable to suggest an item category.", error);
    categorySuggestionMessage.textContent = error.message || "Could not analyze the selected photos.";
    categorySuggestionMessage.classList.add("error");
  } finally {
    if (requestId === categorySuggestionRequest) {
      suggestCategoryButton.disabled = selectedImages.length === 0;
    }
  }
});

applyCategorySuggestionButton.addEventListener("click", () => {
  if (!suggestedCategory) return;
  categorySelect.value = suggestedCategory;
  categorySuggestionMessage.textContent =
    `Category set to ${suggestedCategory}. Review it and change it if needed.`;
  applyCategorySuggestionButton.hidden = true;
  suggestedCategory = null;
});


    form.addEventListener("submit", async (event) => {
      if (!privacyConsentConfirmed) {
        event.preventDefault();
        privacyConsentAck.checked = false;
        privacyConsentDialog.showModal();
        return;
      }
      privacyConsentConfirmed = false;
      event.preventDefault();
      message.textContent = "";
      message.classList.remove("error");
      submitButton.disabled = true;
      try {
        const data = Object.fromEntries(new FormData(form).entries());
       data.imageData = await Promise.all(
         selectedImages.map((selectedImage) => readImage(selectedImage.file))
       );
       data.imageAngles = selectedImages.map((selectedImage) => selectedImage.angle);
        console.log(
          "Image data prefixes:",
          data.imageData.map((image) => image.slice(0, 40))
        );
        const response = await fetch("api.php?action=report-item", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify(data)
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Unable to submit your report.");
        window.location.href = isAdmin
          ? `report-item.php?reported=${encodeURIComponent(result.itemId)}&tracking=${encodeURIComponent(result.trackingNumber)}`
          : `my-reports.php?submitted=${encodeURIComponent(result.itemId)}&tracking=${encodeURIComponent(result.trackingNumber)}`;
      } catch (error) {
        console.error("Unable to submit item report.", error);
        message.textContent = error.message || "Could not connect to the server.";
        message.classList.add("error");
      } finally {
        submitButton.disabled = false;
      }
    });

    document.querySelector("#privacy-consent-continue").addEventListener("click", () => {
      if (!privacyConsentAck.checked) {
        privacyConsentAck.reportValidity();
        return;
      }
      privacyConsentConfirmed = true;
      privacyConsentDialog.close();
      form.requestSubmit();
    });
    document.querySelector("#privacy-consent-cancel").addEventListener("click", () => privacyConsentDialog.close());

    loadAdminItemReports();

    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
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
