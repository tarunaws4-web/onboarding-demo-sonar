<div id="dashboard" class="tab-section active p-3">
  <h4 class="mb-4">Your Previous Applications</h4>

  <!-- Row 1: Stats Cards -->
 <div class="stats-grid">

    <div class="stat-card">
        <div class="stat-title">Total Revenue</div>
        <div class="stat-value">40,109</div>
        <div class="stat-change">+12.5% this week</div>
    </div>

    <div class="stat-card">
        <div class="stat-title">Products Sold</div>
        <div class="stat-value">1,951</div>
        <div class="stat-change">+3.2% increase</div>
    </div>

    <div class="stat-card">
        <div class="stat-title">New Customers</div>
        <div class="stat-value">4,514</div>
        <div class="stat-change">+5.8% growth</div>
    </div>

    <div class="stat-card">
        <div class="stat-title">Active Users</div>
        <div class="stat-value">1,204</div>
        <div class="stat-change">+2.1% today</div>
    </div>

</div>

  <!-- Row 2: Application Status + Chart -->
  <div class="row gx-4 gy-4 mb-4">
    <div class="col-md-8">
      <div class="card shadow-sm border-0 p-3">
        <?php include 'previous_application_status.php' ?>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card shadow-sm border-0 p-3">
        <div class="fw-semibold mb-2">Weekly Stats</div>
        <canvas id="weeklyChart" height="200"></canvas>
      </div>
    </div>
  </div>

  <!-- Row 3: Notifications -->
  <div class="row g-4">

    <!-- LEFT: APPLICATION STATUS -->
    <div class="col-md-8">
      <div class="dashboard-card p-4">
        <div class="card-title">
          <i class='bx bx-bar-chart-alt-2'></i>
          Application Status
        </div>

        <div class="status-wrapper">
          <?php include 'application_status.php' ?>
        </div>
      </div>
    </div>

    <!-- RIGHT: NOTIFICATIONS -->
    <div class="col-md-4">
      <div class="dashboard-card p-4 notification-card">

        <div class="card-title">
          <i class='bx bx-bell'></i>
          Notifications
        </div>

        <div class="notification-list">

          <?php if ($appData['coment']): ?>
            <div class="notification-item">
              <i class='bx bx-message-square-detail'></i>
              <span><?= htmlspecialchars($appData['coment']) ?></span>
            </div>
          <?php endif; ?>

          <?php if ($appData['kyccomment']): ?>
            <div class="notification-item info">
              <i class='bx bx-user-check'></i>
              <span>KYC: <?= htmlspecialchars($appData['kyccomment']) ?></span>
            </div>
          <?php endif; ?>

          <?php if ($appData['documentscomment']): ?>
            <div class="notification-item warning">
              <i class='bx bx-file'></i>
              <span>Business Documents: <?= htmlspecialchars($appData['documentscomment']) ?></span>
            </div>
          <?php endif; ?>

          <?php if ($appData['bankcomment']): ?>
            <div class="notification-item success">
              <i class='bx bx-credit-card'></i>
              <span>Bank Account: <?= htmlspecialchars($appData['bankcomment']) ?></span>
            </div>
          <?php endif; ?>

          <?php if (
            !$appData['coment'] &&
            !$appData['kyccomment'] &&
            !$appData['documentscomment'] &&
            !$appData['bankcomment']
          ): ?>
            <div class="notification-empty">
              <i class='bx bx-check-circle'></i>
              No notifications. Everything looks good.
            </div>
          <?php endif; ?>

        </div>

      </div>
    </div>

  </div>
</div>

<div>
  <?php include 'transactions.php'?>
</div>