<?php
// =====================================================================
// header.php
// The top part of every page: <head>, the side menu and the top bar.
// Before including it, a page sets $page_title (shown in the browser tab).
// =====================================================================

// Find the name of the current file (e.g. "products.php")
// so we can highlight that link in the menu.
$current_page = basename($_SERVER['PHP_SELF']);

// Helper: prints one menu link, marked "active" if it is the open page.
function menu_link($file, $label, $current_page)
{
    $class = ($file === $current_page) ? 'active' : '';
    echo '<a class="' . $class . '" href="' . $file . '">' . $label . '</a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($page_title); ?> | Smart Pharmacy</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<!-- Left side menu -->
<aside class="sidebar">
    <div class="logo">&#10010; Smart Pharmacy</div>

    <?php menu_link('index.php', 'Dashboard', $current_page); ?>

    <p class="menu-title">Sales</p>
    <?php menu_link('new_sale.php', 'New Sale', $current_page); ?>
    <?php menu_link('invoices.php', 'Invoices', $current_page); ?>
    <?php menu_link('prescriptions.php', 'Prescriptions', $current_page); ?>
    <?php menu_link('deliveries.php', 'Deliveries', $current_page); ?>

    <p class="menu-title">Stock</p>
    <?php menu_link('products.php', 'Products', $current_page); ?>
    <?php menu_link('batches.php', 'Batches', $current_page); ?>
    <?php menu_link('expired.php', 'Expired Batches', $current_page); ?>
    <?php menu_link('substitutes.php', 'Substitutes', $current_page); ?>

    <p class="menu-title">People</p>
    <?php menu_link('customers.php', 'Customers', $current_page); ?>
    <?php menu_link('suppliers.php', 'Suppliers', $current_page); ?>
    <?php menu_link('supplies.php', 'Supplies', $current_page); ?>
    <?php menu_link('riders.php', 'Riders', $current_page); ?>

    <?php if ($current_user_role === 'Admin') { ?>
        <p class="menu-title">Admin</p>
        <?php menu_link('users.php', 'Users', $current_page); ?>
    <?php } ?>
</aside>

<!-- Main area on the right -->
<main class="main">
    <div class="topbar">
        <h1><?php echo e($page_title); ?></h1>
        <div>
            Logged in as <strong><?php echo e($current_user_name); ?></strong>
            (<?php echo e($current_user_role); ?>)
            <a class="btn btn-small btn-grey" href="logout.php">Log out</a>
        </div>
    </div>

    <?php show_message(); ?>
