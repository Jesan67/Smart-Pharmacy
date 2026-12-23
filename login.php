<?php
// =====================================================================
// login.php
// Table used: User
// Our schema's User table has no password column, so to keep the
// schema exactly as designed, the user simply picks their name.
// After login we save user_id, name and role in the session.
// =====================================================================

require_once 'includes/db.php';
require_once 'includes/functions.php';

// Already logged in? Go straight to the dashboard.
if (isset($_SESSION['user_id'])) {
    go_to('index.php');
}

// ---- Step 1: the form was submitted -> log the user in ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)$_POST['user_id'];

    // Find this user in the User table (prepared statement = safe SQL).
    $stmt = $conn->prepare("SELECT user_id, first_name, last_name, role FROM `User` WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        // Remember who is logged in.
        $_SESSION['user_id']   = $user['user_id'];
        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
        $_SESSION['user_role'] = $user['role'];
        go_to('index.php');
    } else {
        set_message('error', 'Please choose a valid user.');
        go_to('login.php');
    }
}

// ---- Step 2: load all users for the drop-down list ----
$users = $conn->query("SELECT user_id, first_name, last_name, role FROM `User` ORDER BY first_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Smart Pharmacy</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="login-page">
    <div class="login-box">
        <h1>&#10010; Smart Pharmacy</h1>
        <p class="muted">Management System &middot; CSE370</p>

        <?php show_message(); ?>

        <form method="post">
            <label for="user_id">Who are you?</label>
            <select name="user_id" id="user_id" required>
                <option value="">-- Choose your name --</option>
                <?php while ($u = $users->fetch_assoc()) { ?>
                    <option value="<?php echo $u['user_id']; ?>">
                        <?php echo e($u['first_name'] . ' ' . $u['last_name'] . ' (' . $u['role'] . ')'); ?>
                    </option>
                <?php } ?>
            </select>
            <button type="submit" class="btn">Log in</button>
        </form>
    </div>
</body>
</html>
