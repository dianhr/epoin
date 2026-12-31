<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function hubin_has_access(): bool
{
    $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
    $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
        ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
        : [];
    $allowed = ['admin', 'hubin'];
    return in_array($lvl, $allowed, true) || !empty(array_intersect($roles, $allowed));
}

function hubin_require_auth(): void
{
    if (!hubin_has_access()) {
        header("Location: ../login.php?error=access_denied");
        exit;
    }
}

function hubin_has_multi_roles(): bool
{
    return isset($_SESSION['roles']) && is_array($_SESSION['roles']) && count($_SESSION['roles']) > 1;
}
