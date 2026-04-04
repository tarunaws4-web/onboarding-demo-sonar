<div class="profile-dropdown">
                                <div class="dropdown">
                                    <button class="profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
                                        aria-expanded="false">

                                        <div class="avatar-circle">
                                            <?php echo strtoupper(substr($username, 0, 1)); ?>
                                            <?php echo strtoupper(substr($adminname, 0, 1)); ?>
                                        </div>

                                        <div class="profile-text">
                                            <span class="welcome-text">Welcome</span>
                                            <span class="username-text"><?php echo $username;
                                            echo $adminname; ?></span>
                                        </div>

                                        <!-- <i class="bx bx-chevron-down arrow-icon"></i> -->
                                    </button>

                                    <ul class="dropdown-menu dropdown-menu-end profile-menu">
                                        <li>
                                            <a class="dropdown-item" href="./merchants/dashboard.php">
                                                <i class='bx bx-user'></i> View Profile
                                            </a>
                                        </li>

                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>

                                        <li>
                                            <a class="dropdown-item logout-item" href="merchants/merchant_logout.php">
                                                <i class='bx bx-log-out'></i> Logout
                                            </a>
                                        </li>
                                    </ul>
                                </div>
</div>
