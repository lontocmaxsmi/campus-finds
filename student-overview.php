<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$currentUser = campus_require_page_role('student');
$csrfToken = campus_csrf_token();
$database = campus_db();
$summaryQuery = $database->prepare(
    "SELECT COUNT(*) AS total,
        SUM(CASE WHEN status IN ('pending', 'processing') THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status IN ('approved', 'ready_for_pickup') THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected
     FROM claims WHERE claimant_id = :user_id"
);
$summaryQuery->execute(['user_id' => $currentUser['id']]);
$summary = $summaryQuery->fetch();
$claimsQuery = $database->prepare(
    'SELECT c.id, c.status, c.created_at, i.id AS item_id, i.title, i.item_type, i.location
     FROM claims c JOIN items i ON i.id = c.item_id
     WHERE c.claimant_id = :user_id
     ORDER BY c.created_at DESC, c.id DESC LIMIT 5'
);
$claimsQuery->execute(['user_id' => $currentUser['id']]);
$recentClaims = $claimsQuery->fetchAll();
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
    <?php campus_student_sidebar('overview', $csrfToken); ?>

    <main class="dashboard-main">
      <?php campus_student_topbar(campus_public_user($currentUser)); ?>

      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Your campus, connected</p>
            <h1>Welcome, <?= htmlspecialchars($currentUser['first_name'], ENT_QUOTES, 'UTF-8') ?>!</h1>
            <p class="dashboard-subtitle">Track the review status of your item ownership claims.</p>
          </div>
        </div>

        <section class="dashboard-hero" aria-labelledby="hero-heading">
          <div>
            <h2 id="hero-heading">Your claims, clearly tracked.</h2>
            <p>Follow each claim from submission through verification, approval, and pickup.</p>
          </div>
          <span class="hero-decoration" aria-hidden="true">CvSU</span>
        </section>

        <section class="dashboard-stats claim-summary-stats" aria-label="Your claim status summary">
          <article class="stat-card">
            <span class="stat-icon green" aria-hidden="true">♧</span>
            <div><p>Total claims</p><strong><?= (int) ($summary['total'] ?? 0) ?></strong><small>Ownership requests</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon gold" aria-hidden="true">◷</span>
            <div><p>In review</p><strong><?= (int) ($summary['pending'] ?? 0) ?></strong><small>Waiting or verified</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon green" aria-hidden="true">✓</span>
            <div><p>Approved claims</p><strong><?= (int) ($summary['approved'] ?? 0) ?></strong><small>Includes ready for pickup</small></div>
          </article>
          <article class="stat-card">
            <span class="stat-icon blue" aria-hidden="true">↩</span>
            <div><p>Declined claims</p><strong><?= (int) ($summary['rejected'] ?? 0) ?></strong><small>Review the item details</small></div>
          </article>
        </section>

        <section class="claim-updates-section" aria-labelledby="claims-heading">
          <div class="section-heading">
            <div>
              <h2 id="claims-heading">Recent claim updates</h2>
              <p class="claim-section-description">See the decision status for each item you claimed.</p>
            </div>
            <a href="my-reports.php">View all claims →</a>
          </div>
          <?php
          $claimStatusLabels = [
              'pending' => 'Waiting',
              'processing' => 'Verified',
              'approved' => 'Approved',
              'ready_for_pickup' => 'Ready for Pickup',
              'rejected' => 'Declined',
          ];
          ?>
          <?php if ($recentClaims): ?>
            <div class="activity-list">
              <?php foreach ($recentClaims as $claim): ?>
                <article class="activity-card">
                  <div class="activity-card-content">
                    <a href="item-details.php?id=<?= (int) $claim['item_id'] ?>"><?= htmlspecialchars($claim['title'], ENT_QUOTES, 'UTF-8') ?></a>
                    <p><?= htmlspecialchars(ucfirst($claim['item_type']), ENT_QUOTES, 'UTF-8') ?> item · <?= htmlspecialchars($claim['location'], ENT_QUOTES, 'UTF-8') ?> · Claimed <?= htmlspecialchars($claim['created_at'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php if ($claim['status'] === 'ready_for_pickup'): ?>
                      <p>Your item is ready for pickup at the OSAS Department. Please present your student ID for verification.</p>
                    <?php endif; ?>
                    <div class="activity-card-footer">
                      <span class="status-pill <?= htmlspecialchars($claim['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($claimStatusLabels[$claim['status']] ?? 'Status unavailable', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="empty-claims">
              <span class="empty-items-icon" aria-hidden="true">♧</span>
              <h3>No claims submitted yet</h3>
              <p>When you submit an ownership claim, its approval status will appear here.</p>
            </div>
          <?php endif; ?>
        </section>

        <section class="dashboard-guide" aria-label="How Campus Finds works">
          <span class="guide-shield" aria-hidden="true">♧</span>
          <strong>Claim status guide</strong>
          <span>Waiting: School Admin review is pending</span>
          <span>Verified: ownership proof has been reviewed</span>
          <span>Approved: coordinate with School Admin</span>
          <span>Ready for pickup: collect it at the OSAS Department and present your student ID for verification</span>
          <span>Declined: claim was not approved</span>
        </section>

        <footer class="dashboard-footer">
          <span>Campus Finds · A service for the CvSU Cavite City Campus community</span>
          <span>Privacy policy · Campus guidelines</span>
        </footer>
      </div>
    </main>
  </div>
  <script>
    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
      if (!window.confirm("Are you sure you want to log out?")) return;
      const button = event.currentTarget;
      try {
        const response = await fetch("api.php?action=logout", {
          method: "POST",
          credentials: "same-origin",
          headers: { "X-CSRF-Token": button.dataset.csrf }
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
