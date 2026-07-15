<?php
// ==========================================================
// AUTH / RBAC HELPERS
// Include this file at the TOP of every page that needs
// login protection or role protection.
// ==========================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Call this on any page that just needs the user to be logged in
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: /school-system/login.php");
        exit;
    }
}

// Call this on any page that needs a SPECIFIC role (or set of roles)
// Example: requireRole(['admin']);
// Example: requireRole(['admin', 'teacher']);
function requireRole($allowedRoles) {
    requireLogin();
    if (!in_array($_SESSION['role'], $allowedRoles)) {
        // Logged in, but wrong role -> block, don't just redirect to login
        http_response_code(403);
        die("<h2>403 Forbidden</h2><p>You do not have permission to view this page.</p><a href='/school-system/logout.php'>Logout</a>");
    }
}
