<?php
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
  <title>ONLINE-LOST-AND-FOUND-MANAGEMENT-FOR-THE-STUDENTS-OF-CAVITE-STATE-UNIVERSITY-CAVITE-CITY-CAMPUS</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body">
  <div class="dashboard">
    <?php campus_admin_navigation('accounts'); ?>
    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Campus administration</p>
            <h1>Admin account management</h1>
            <p class="dashboard-subtitle">Create School Admin accounts and manage campus account access.</p>
          </div>
        </div>
        <p class="admin-data-error" id="accounts-error" role="alert" hidden></p>
        <p class="account-role-notice" id="account-notice" role="status" hidden></p>
        <section class="admin-panel" aria-labelledby="create-admin-heading">
          <div class="admin-panel-heading">
            <div><h2 id="create-admin-heading">Create School Admin account</h2><p>Only Super Admin can create administrator accounts. Use a unique CvSU email and share the password securely.</p></div>
          </div>
          <form id="create-admin-form" class="report-form">
            <div class="report-form-grid">
              <div class="field"><label for="admin-first-name">First name</label><input id="admin-first-name" name="firstName" maxlength="100" required></div>
              <div class="field"><label for="admin-last-name">Last name</label><input id="admin-last-name" name="lastName" maxlength="100" required></div>
            </div>
            <div class="report-form-grid">
              <div class="field"><label for="admin-email">CvSU email</label><input id="admin-email" name="email" type="email" autocomplete="email" placeholder="name@cvsu.edu.ph" required></div>
              <div class="field"><label for="admin-password">Initial password</label><input id="admin-password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required><small>At least 12 characters. Share it privately with the new administrator.</small></div>
            </div>
            <button class="submit-button" type="submit" id="create-admin-submit">Create Admin account</button>
          </form>
        </section>
        <section class="admin-panel" aria-labelledby="member-accounts-heading">
          <div class="admin-panel-heading">
            <div>
              <h2 id="member-accounts-heading">Student &amp; staff accounts</h2>
              <p>Manage student and staff account access separately from administrator accounts.</p>
            </div>
            <span class="admin-count-pill" id="member-account-count">Loading…</span>
          </div>
          <p class="account-role-notice" id="account-role-notice" role="status" hidden></p>
          <label class="admin-search">
            <span aria-hidden="true">⌕</span>
            <span class="sr-only">Search student and staff accounts</span>
            <input id="member-account-search" type="search" placeholder="Search name, email, or student number">
          </label>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead><tr><th>Name</th><th>Email</th><th>Student number</th><th>Program</th><th>Account role</th><th>Created</th></tr></thead>
              <tbody id="member-account-rows"></tbody>
            </table>
          </div>
          <div class="admin-empty-state" id="member-account-empty" hidden>
            <span aria-hidden="true">♙</span>
            <strong>No student or staff accounts found</strong>
            <p>Try changing your search or register a student account.</p>
          </div>
        </section>
        <section class="admin-panel" aria-labelledby="admin-accounts-heading">
          <div class="admin-panel-heading">
            <div>
              <h2 id="admin-accounts-heading">Administrator accounts</h2>
              <p>Super Admin accounts are protected and cannot be changed here.</p>
            </div>
            <span class="admin-count-pill" id="admin-account-count">Loading…</span>
          </div>
          <label class="admin-search">
            <span aria-hidden="true">⌕</span>
            <span class="sr-only">Search administrator accounts</span>
            <input id="admin-account-search" type="search" placeholder="Search name, email, or student number">
          </label>
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead><tr><th>Name</th><th>Email</th><th>Student number</th><th>Program</th><th>Account role</th><th>Created</th></tr></thead>
              <tbody id="admin-account-rows"></tbody>
            </table>
          </div>
          <div class="admin-empty-state" id="admin-account-empty" hidden>
            <span aria-hidden="true">♙</span>
            <strong>No administrator accounts found</strong>
            <p>Create a School Admin account above or try changing your search.</p>
          </div>
        </section>
        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>Account access is managed through the server database.</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    const csrfToken = <?= json_encode($csrfToken) ?>;
    const currentUserId = <?= json_encode((int) $currentUser['id']) ?>;
    const errorMessage = document.querySelector("#accounts-error");
    const roleNotice = document.querySelector("#account-role-notice");
    const accountNotice = document.querySelector("#account-notice");
    const createAdminForm = document.querySelector("#create-admin-form");
    const createAdminButton = document.querySelector("#create-admin-submit");
    const accountGroups = [
      {
        roles: ["student", "staff"],
        searchInput: document.querySelector("#member-account-search"),
        rows: document.querySelector("#member-account-rows"),
        empty: document.querySelector("#member-account-empty"),
        count: document.querySelector("#member-account-count")
      },
      {
        roles: ["admin", "super_admin"],
        searchInput: document.querySelector("#admin-account-search"),
        rows: document.querySelector("#admin-account-rows"),
        empty: document.querySelector("#admin-account-empty"),
        count: document.querySelector("#admin-account-count")
      }
    ];
    let accounts = [];

    async function updateAccountRole(userId, role) {
      const response = await fetch("api.php?action=admin-user-role", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
        body: JSON.stringify({ userId, role })
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || "Could not update this account role.");
      return result;
    }

    function renderAccounts() {
      for (const group of accountGroups) {
        const query = group.searchInput.value.trim().toLowerCase();
        const filtered = accounts.filter((account) =>
          group.roles.includes(account.role)
          && [account.first_name, account.last_name, account.email, account.student_number, account.program, account.role]
            .some((value) => String(value || "").toLowerCase().includes(query))
        );
        group.rows.replaceChildren();
        for (const account of filtered) {
          const row = document.createElement("tr");
          const values = [
            `${account.first_name} ${account.last_name}`,
            account.email,
            account.student_number || "—",
            account.program || "—"
          ];
          for (const value of values) {
            const cell = document.createElement("td");
            cell.textContent = value;
            row.append(cell);
          }
          const roleCell = document.createElement("td");
          const roleSelect = document.createElement("select");
          roleSelect.className = "account-role-select";
          roleSelect.setAttribute("aria-label", `Account role for ${account.first_name} ${account.last_name}`);
          const roleOptions = [["student", "Student"], ["staff", "Staff"], ["admin", "School Admin"]];
          if (account.role === "super_admin") roleOptions.push(["super_admin", "Super Admin"]);
          for (const [value, label] of roleOptions) {
            const option = document.createElement("option");
            option.value = value;
            option.textContent = label;
            option.selected = account.role === value;
            roleSelect.append(option);
          }
          const isCurrentUser = Number(account.id) === currentUserId;
          const isSuperAdmin = account.role === "super_admin";
          roleSelect.disabled = isCurrentUser || isSuperAdmin;
          if (isCurrentUser) roleSelect.title = "You cannot change your own account role.";
          if (isSuperAdmin) roleSelect.title = "Super Admin accounts cannot be changed here.";
          roleSelect.addEventListener("change", async () => {
            const nextRole = roleSelect.value;
            const previousRole = account.role;
            const roleLabel = { student: "Student", staff: "Staff", admin: "School Admin" }[nextRole];
            if (!window.confirm(`Change ${account.first_name} ${account.last_name}'s role to ${roleLabel}?`)) {
              roleSelect.value = previousRole;
              return;
            }
            roleSelect.disabled = true;
            errorMessage.hidden = true;
            roleNotice.hidden = true;
            try {
              await updateAccountRole(account.id, nextRole);
              account.role = nextRole;
              roleNotice.textContent = `${account.first_name} ${account.last_name}'s role was updated to ${roleLabel}.`;
              roleNotice.hidden = false;
              renderAccounts();
            } catch (error) {
              console.error("Unable to update Campus Finds account role.", error);
              roleSelect.value = previousRole;
              roleSelect.disabled = isCurrentUser;
              errorMessage.textContent = error.message || "Could not update this account role.";
              errorMessage.hidden = false;
            }
          });
          roleCell.append(roleSelect);
          row.append(roleCell);
          const createdCell = document.createElement("td");
          createdCell.textContent = account.created_at;
          row.append(createdCell);
          group.rows.append(row);
        }
        group.empty.hidden = filtered.length !== 0;
        group.count.textContent = `${filtered.length} shown`;
      }
    }

    async function loadAccounts() {
      try {
        const response = await fetch("api.php?action=admin-summary", { credentials: "same-origin" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Could not load registered accounts.");
        accounts = result.users;
        errorMessage.hidden = true;
        renderAccounts();
      } catch (error) {
        console.error("Unable to load registered Campus Finds accounts.", error);
        errorMessage.textContent = error.message;
        errorMessage.hidden = false;
        for (const group of accountGroups) group.count.textContent = "Unavailable";
      }
    }

    for (const group of accountGroups) group.searchInput.addEventListener("input", renderAccounts);
    createAdminForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      errorMessage.hidden = true;
      accountNotice.hidden = true;
      createAdminButton.disabled = true;
      try {
        const response = await fetch("api.php?action=super-admin-create-admin", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
          body: JSON.stringify(Object.fromEntries(new FormData(createAdminForm).entries()))
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Could not create the Admin account.");
        createAdminForm.reset();
        accountNotice.textContent = result.message;
        accountNotice.hidden = false;
        await loadAccounts();
      } catch (error) {
        console.error("Unable to create School Admin account.", error);
        errorMessage.textContent = error.message || "Could not create the Admin account.";
        errorMessage.hidden = false;
      } finally {
        createAdminButton.disabled = false;
      }
    });
    loadAccounts();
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
