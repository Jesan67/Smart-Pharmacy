<?php
// =====================================================================
// auth.php
// Include this at the top of every page that needs a logged-in user.
// Table used: User (the logged-in user's id, name and role are kept
// in the session after login).
// =====================================================================

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

// If nobody is logged in, send them to the login page.
if (!isset($_SESSION['user_id'])) {
    go_to('login.php');
}

// Short variables we can use on any page.
$current_user_id   = $_SESSION['user_id'];
$current_user_name = $_SESSION['user_name'];
$current_user_role = $_SESSION['user_role'];

// Only let certain roles open a page.
// Example: allow_roles(['Admin']);  -> only Admin can continue.
function allow_roles($roles)
{
    if (!in_array($_SESSION['user_role'], $roles)) {
        set_message('error', 'Sorry, your role cannot open that page.');
        go_to('index.php');
    }
}
