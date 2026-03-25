<!-- RIGHT: NOTIFICATIONS -->
    <div class="">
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