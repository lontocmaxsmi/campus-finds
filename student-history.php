<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$currentUser = campus_require_page_role('student');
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
    <?php campus_student_sidebar('history'); ?>
    <main class="dashboard-main">
      <?php campus_student_topbar(campus_public_user($currentUser), $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Campus account</p>
            <h1>My history</h1>
            <p class="dashboard-subtitle">Review your sign-ins and the lost or found items you have reported.</p>
          </div>
        </div>

        <p class="admin-data-error" id="history-error" role="alert" hidden></p>
        <section class="admin-panel" aria-labelledby="student-reports-heading">
          <div class="admin-panel-heading"><div><h2 id="student-reports-heading">My item reports</h2><p>Reports and their latest review status.</p></div><span class="admin-count-pill" id="report-count">Loading…</span></div>
          <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Type</th><th>Status</th><th>Reported</th><th>Last update</th></tr></thead><tbody id="report-rows"></tbody></table></div>
          <div class="admin-empty-state" id="report-empty" hidden><strong>No item reports yet</strong><p>Items you report will appear here.</p></div>
        </section>

        <section class="admin-panel" aria-labelledby="student-login-heading">
          <div class="admin-panel-heading"><div><h2 id="student-login-heading">Login history</h2><p>Recent successful sign-ins to your student account.</p></div><span class="admin-count-pill" id="login-count">Loading…</span></div>
          <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>#</th><th>Successful login</th></tr></thead><tbody id="login-rows"></tbody></table></div>
          <div class="admin-empty-state" id="login-empty" hidden><strong>No login records yet</strong><p>Your successful sign-ins will appear here.</p></div>
        </section>

        <section class="admin-panel" aria-labelledby="student-activity-heading">
          <div class="admin-panel-heading"><div><h2 id="student-activity-heading">Report activity</h2><p>Submission and review updates for your reported items.</p></div><span class="admin-count-pill" id="activity-count">Loading…</span></div>
          <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Type</th><th>Update</th><th>Date</th></tr></thead><tbody id="activity-rows"></tbody></table></div>
          <div class="admin-empty-state" id="activity-empty" hidden><strong>No report activity yet</strong><p>Updates to your reports will appear here.</p></div>
        </section>

        <footer class="dashboard-footer"><span>Campus Finds · CvSU Cavite City Campus</span><span>Your login history is private to your account.</span></footer>
      </div>
    </main>
  </div>
  <script>
    const errorBox = document.querySelector('#history-error');
    function addCell(row, value) { const cell = document.createElement('td'); cell.textContent = value ?? '—'; row.append(cell); }
    function setCount(id, count) { document.querySelector(id).textContent = `${count} record${count === 1 ? '' : 's'}`; }
    async function loadHistory() {
      try {
        const response = await fetch('api.php?action=student-history', { credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not load your history.');
        const reports = result.reports || [], logins = result.logins || [], activity = result.activity || [];
        setCount('#report-count', reports.length); setCount('#login-count', logins.length); setCount('#activity-count', activity.length);
        document.querySelector('#report-empty').hidden = reports.length > 0;
        document.querySelector('#login-empty').hidden = logins.length > 0;
        document.querySelector('#activity-empty').hidden = activity.length > 0;
        for (const [selector, rows] of [['#report-rows', reports], ['#login-rows', logins], ['#activity-rows', activity]]) document.querySelector(selector).replaceChildren();
        for (const report of reports) { const row = document.createElement('tr'); addCell(row, report.title); addCell(row, report.item_type === 'found' ? 'Found' : 'Lost'); addCell(row, report.status); addCell(row, report.created_at); addCell(row, report.updated_at); document.querySelector('#report-rows').append(row); }
        logins.forEach((login, index) => { const row = document.createElement('tr'); addCell(row, String(index + 1)); addCell(row, login.logged_at); document.querySelector('#login-rows').append(row); });
        for (const event of activity) { const row = document.createElement('tr'); addCell(row, event.title); addCell(row, event.item_type === 'found' ? 'Found' : 'Lost'); addCell(row, event.details); addCell(row, event.created_at); document.querySelector('#activity-rows').append(row); }
      } catch (error) { errorBox.textContent = error.message || 'Could not load your history.'; errorBox.hidden = false; }
    }
    loadHistory();
    document.querySelector('[data-logout]').addEventListener('click', async (event) => {
      if (!window.confirm("Are you sure you want to log out?")) return;
      const button = event.currentTarget;
      try { const response = await fetch('api.php?action=logout', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': button.dataset.csrf } }); if (!response.ok) throw new Error(); window.location.href = 'index.html'; }
      catch { window.alert('Could not log out. Check your connection and try again.'); }
    });
  </script>
</body>
</html>
