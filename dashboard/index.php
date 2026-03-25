<!DOCTYPE html>
<html>

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Dashboard</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="style.css">

</head>

<body>

    <div class="layout">

        <aside class="sidebar" id="sidebar">

            <div class="logo">◉</div>

            <nav>

                <a class="active" data-page="dashboard.php">Dashboard</a>
                <a data-page="applications.php">Your Application</a>
                <a data-page="new.php">New Application</a>
                <a data-page="payout.php">Payout Link</a>
                <a data-page="bank.php">Bank Account</a>
                <a data-page="api.php">Webhooks & API</a>
                <a data-page="profile.php">View Profile</a>

            </nav>

        </aside>


        <main class="main">

            <header class="topbar">

                <div class="hamburger" id="hamburger">

                    <span></span>
                    <span></span>
                    <span></span>

                </div>

                <div class="top-actions">

                    <button class="filter">Filter</button>

                    <div class="segmented">
                        <button class="active">Activities</button>
                        <button>Logs</button>

                    </div>
                    <input type="text" class="search" placeholder="Search Icons...">
                </div>
            </header>
            <section class="content" id="content"></section>

        </main>

    </div>

    <script src="app.js"></script>

</body>

</html>