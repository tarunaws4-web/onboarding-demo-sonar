<div class="dropdown header-profile">
    <button class="profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">

        <div class="avatar-circle">
            <?php echo strtoupper(substr($username, 0, 1)); ?>
        </div>

        <div class="profile-text">
            <span class="welcome-text">Hello</span>
            <span class="username-text"><?php echo $username; ?></span>
        </div>

        <!-- <i class="bx bx-chevron-down arrow-icon"></i> -->
    </button>

    <ul class="dropdown-menu dropdown-menu-end profile-menu">
        <!-- <li>
            <a class="dropdown-item" onclick="showMainSection('View Profile')">
                <i class='bx bx-user'></i> View Profile
            </a>
        </li> -->

        <!-- <li>
            <a class="dropdown-item">
                <i class='bx bx-lock'></i> Change Password
            </a>
        </li> -->

        <li>
            <hr class="dropdown-divider">
        </li>

        <li>
            <a class="dropdown-item logout-item" href="merchant_logout.php">
                <i class='bx bx-log-out'></i> Logout
            </a>
        </li>
    </ul>
</div>