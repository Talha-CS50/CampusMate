<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/student_auth.php';

$isStudentLoggedIn = (int)($_SESSION['student_db_id'] ?? 0) > 0;
$isAlumniLoggedIn = (int)($_SESSION['alumni_db_id'] ?? 0) > 0;
$isAdminLoggedIn = (int)($_SESSION['admin_id'] ?? 0) > 0;
$isLoggedIn = campusMateHasAccess();
$notesUrl = $isLoggedIn
    ? '/CampusMate/student/notes.php'
    : campusMateStudentLoginUrl('notes');
$noticesUrl = $isLoggedIn
    ? '/CampusMate/student/notices.php'
    : campusMateStudentLoginUrl('notices');
$opportunitiesUrl = $isLoggedIn
    ? '/CampusMate/student/opportunities.php'
    : campusMateStudentLoginUrl('opportunities');
$campusIssuesUrl = $isLoggedIn
    ? '/CampusMate/student/campus_issues.php'
    : campusMateStudentLoginUrl('campus-issues');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <script src="/CampusMate/assets/js/theme.js?v=20261201-theme-1"></script>
    <link rel="stylesheet" href="/CampusMate/assets/css/style.css?v=20261201-hero-spacing-1">
    <link rel="stylesheet" href="/CampusMate/assets/css/motion.css?v=20261124-calm-motion-1">
    <link rel="stylesheet" href="/CampusMate/assets/css/dark-mode.css?v=20261201-theme-4">

    <title>Campus Mate</title>
</head>

<body>

<header class="navbar">

    <div class="container nav-container">

        <!-- Logo -->
        <a href="/CampusMate/" class="logo">

            <span class="logo-mark">
                <span class="logo-cap"></span>
                <span class="logo-base"></span>
            </span>

            <span class="logo-text">
                Campus<span>Mate</span>
            </span>

        </a>

        <button
            class="nav-toggle"
            type="button"
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="primary-navigation"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="nav-menu" id="primary-navigation">
            <nav class="nav-links" aria-label="Main navigation">

                <a href="/CampusMate/" class="active">
                    Home
                </a>

                <a href="/CampusMate/#features">
                    Features
                </a>

                <a href="<?= htmlspecialchars($notesUrl, ENT_QUOTES, 'UTF-8') ?>">
                    Notes
                </a>

                <a href="<?= htmlspecialchars($noticesUrl, ENT_QUOTES, 'UTF-8') ?>">
                    Notices
                </a>

                <a href="<?= htmlspecialchars($opportunitiesUrl, ENT_QUOTES, 'UTF-8') ?>">
                    Opportunities
                </a>

            </nav>

            <div class="nav-buttons">
                <button
                    class="theme-toggle theme-toggle-nav"
                    type="button"
                    data-theme-toggle
                    aria-label="Switch to dark mode"
                    title="Switch to dark mode"
                >
                    <span aria-hidden="true">🌙</span>
                </button>

                <?php if ($isAdminLoggedIn): ?>

                    <a href="/CampusMate/admin/dashboard.php" class="login-btn">
                        Admin Dashboard
                    </a>

                    <a href="/CampusMate/admin/logout.php" class="login-btn">
                        Logout
                    </a>

                <?php elseif ($isStudentLoggedIn): ?>

                    <a href="/CampusMate/student/dashboard.php" class="login-btn">
                        Dashboard
                    </a>

                    <a href="/CampusMate/student/profile.php" class="login-btn">
                        My Profile
                    </a>

                    <a href="/CampusMate/student/logout.php" class="login-btn">
                        Logout
                    </a>

                <?php elseif ($isAlumniLoggedIn): ?>

                    <a href="/CampusMate/alumni/post_opportunity.php" class="login-btn">
                        Post Opportunity
                    </a>

                    <a href="/CampusMate/alumni/logout.php" class="login-btn">
                        Alumni Logout
                    </a>

                <?php else: ?>

                    <details class="login-dropdown">
                        <summary class="login-btn">Login</summary>
                        <div class="login-options">
                            <a href="/CampusMate/student/login.php">Student</a>
                            <a href="/CampusMate/alumni/login.php">Alumni</a>
                            <a href="/CampusMate/admin/login.php">Admin</a>
                        </div>
                    </details>

                    <a href="/CampusMate/student/register.php" class="register-btn">
                        Get Started
                    </a>

                <?php endif; ?>

            </div>
        </div>

    </div>

</header>

<script>
(() => {
    const toggle = document.querySelector('.nav-toggle');
    const menu = document.getElementById('primary-navigation');

    if (!toggle || !menu) {
        return;
    }

    const setMenuOpen = (isOpen) => {
        menu.classList.toggle('is-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute(
            'aria-label',
            isOpen ? 'Close navigation menu' : 'Open navigation menu'
        );
    };

    toggle.addEventListener('click', () => {
        setMenuOpen(toggle.getAttribute('aria-expanded') !== 'true');
    });

    menu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setMenuOpen(false));
    });

    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target) && !toggle.contains(event.target)) {
            setMenuOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (
            event.key === 'Escape'
            && toggle.getAttribute('aria-expanded') === 'true'
        ) {
            setMenuOpen(false);
            toggle.focus();
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 950) {
            setMenuOpen(false);
        }
    });
})();
</script>
