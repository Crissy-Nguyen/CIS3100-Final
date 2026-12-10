<?php
$currentPage = $activePage ?? '';
?>

<aside class="sidebar">
    <div class="sidebar-brand">
        Smart Asset<br>Management
    </div>

    <nav class="sidebar-nav">
        <a href="dashboard.php"
           class="<?= $currentPage === 'dashboard' ? 'active' : '' ?>">
            Dashboard
        </a>

        <a href="upload.php"
           class="<?= $currentPage === 'upload' ? 'active' : '' ?>">
            Upload Assets
        </a>

        <a href="search.php"
           class="<?= $currentPage === 'search' ? 'active' : '' ?>">
            Search Assets
        </a>

        <a href="status.php"
           class="<?= $currentPage === 'status' ? 'active' : '' ?>">
            Processing Status
        </a>

        <a href="logout.php">
            Logout
        </a>
    </nav>
</aside>