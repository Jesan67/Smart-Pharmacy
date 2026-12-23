<?php
// =====================================================================
// users.php  (Admin only)
// Table used: User
// Add, Edit, Delete and List the staff who use the system.
// =====================================================================

require_once 'includes/auth.php';
allow_roles(['Admin']);   // only Admin can manage users

$roles = ['Admin', 'Pharmacist', 'Cashier'];   // allowed values for User.role

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];

    if ($action === 'add') {
        $first = trim($_POST['first_name']);
        $last  = trim($_POST['last_name']);
        $role  = in_array($_POST['role'], $roles) ? $_POST['role'] : 'Cashier';
        $stmt = $conn->prepare("INSERT INTO `User` (first_name, last_name, role) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $first, $last, $role);
        $stmt->execute();
        set_message('success', "User \"$first $last\" added.");
    }

    if ($action === 'update') {
        $id    = (int)$_POST['user_id'];
        $first = trim($_POST['first_name']);
        $last  = trim($_POST['last_name']);
        $role  = in_array($_POST['role'], $roles) ? $_POST['role'] : 'Cashier';
        $stmt = $conn->prepare("UPDATE `User` SET first_name = ?, last_name = ?, role = ? WHERE user_id = ?");
        $stmt->bind_param("sssi", $first, $last, $role, $id);
        $stmt->execute();
        set_message('success', "User updated.");
    }

    if ($action === 'delete') {
        $id = (int)$_POST['user_id'];
        if ($id == $current_user_id) {
            set_message('error', "You cannot delete yourself while logged in.");
        } else {
            // A user who processed invoices cannot be deleted (foreign key in Invoice).
            try {
                $stmt = $conn->prepare("DELETE FROM `User` WHERE user_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                set_message('success', "User deleted.");
            } catch (mysqli_sql_exception $error) {
                set_message('error', "Cannot delete: this user has processed invoices or removed batches.");
            }
        }
    }

    go_to('users.php');
}

// ---- 2. Load the user to edit ----
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM `User` WHERE user_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---- 3. List users with how many invoices they processed ("processes": User 1 --- N Invoice) ----
$users = $conn->query(
    "SELECT u.*, COUNT(i.invoice_id) AS total_invoices
     FROM `User` u
     LEFT JOIN Invoice i ON i.user_id = u.user_id
     GROUP BY u.user_id
     ORDER BY u.first_name"
);

$page_title = "Users";
require_once 'includes/header.php';
?>

<section class="box">
    <h2><?php echo $edit_row ? 'Edit user' : 'Add a new user'; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">
        <input type="hidden" name="user_id" value="<?php echo $edit_row['user_id'] ?? ''; ?>">

        <label>First name
            <input type="text" name="first_name" required value="<?php echo e($edit_row['first_name'] ?? ''); ?>">
        </label>
        <label>Last name
            <input type="text" name="last_name" required value="<?php echo e($edit_row['last_name'] ?? ''); ?>">
        </label>
        <label>Role
            <select name="role">
                <?php foreach ($roles as $role) { ?>
                    <option <?php echo (($edit_row['role'] ?? '') === $role) ? 'selected' : ''; ?>><?php echo $role; ?></option>
                <?php } ?>
            </select>
        </label>

        <div class="form-buttons">
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add user'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="users.php">Cancel</a><?php } ?>
        </div>
    </form>
</section>

<section class="box">
    <h2>All users</h2>
    <table>
        <tr><th>ID</th><th>First name</th><th>Last name</th><th>Role</th><th>Invoices processed</th><th>Actions</th></tr>
        <?php while ($row = $users->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['user_id']; ?></td>
                <td><?php echo e($row['first_name']); ?></td>
                <td><?php echo e($row['last_name']); ?></td>
                <td><span class="badge"><?php echo e($row['role']); ?></span></td>
                <td><?php echo $row['total_invoices']; ?></td>
                <td class="actions">
                    <a class="btn btn-small" href="users.php?edit=<?php echo $row['user_id']; ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" value="<?php echo $row['user_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
