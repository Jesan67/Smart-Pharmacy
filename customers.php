<?php
// =====================================================================
// customers.php
// Table used: Customer
// Add, Edit, Delete and List customers (CRUD).
// =====================================================================

require_once 'includes/auth.php';

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];

    if ($action === 'add') {
        $name  = trim($_POST['name']);
        $phone = trim($_POST['phone']);
        $stmt = $conn->prepare("INSERT INTO Customer (name, phone, points) VALUES (?, ?, 0)");
        $stmt->bind_param("ss", $name, $phone);
        $stmt->execute();
        set_message('success', "Customer \"$name\" added.");
    }

    if ($action === 'update') {
        $id     = (int)$_POST['customer_id'];
        $name   = trim($_POST['name']);
        $phone  = trim($_POST['phone']);
        $points = (int)$_POST['points'];
        $stmt = $conn->prepare("UPDATE Customer SET name = ?, phone = ?, points = ? WHERE customer_id = ?");
        $stmt->bind_param("ssii", $name, $phone, $points, $id);
        $stmt->execute();
        set_message('success', "Customer updated.");
    }

    if ($action === 'delete') {
        $id = (int)$_POST['customer_id'];
        // Old invoices are kept: Invoice.customer_id becomes NULL
        // (ON DELETE SET NULL in the SQL file).
        $stmt = $conn->prepare("DELETE FROM Customer WHERE customer_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        set_message('success', "Customer deleted.");
    }

    go_to('customers.php');
}

// ---- 2. Load the customer to edit (if ?edit=ID is in the address) ----
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Customer WHERE customer_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---- 3. List all customers, with how many invoices each one placed ----
// "places" relationship: Customer 1 --- N Invoice
$customers = $conn->query(
    "SELECT c.*, COUNT(i.invoice_id) AS total_invoices
     FROM Customer c
     LEFT JOIN Invoice i ON i.customer_id = c.customer_id
     GROUP BY c.customer_id
     ORDER BY c.name"
);

$page_title = "Customers";
require_once 'includes/header.php';
?>

<section class="box">
    <h2><?php echo $edit_row ? 'Edit customer' : 'Add a new customer'; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">
        <input type="hidden" name="customer_id" value="<?php echo $edit_row['customer_id'] ?? ''; ?>">

        <label>Name
            <input type="text" name="name" required value="<?php echo e($edit_row['name'] ?? ''); ?>">
        </label>
        <label>Phone
            <input type="text" name="phone" value="<?php echo e($edit_row['phone'] ?? ''); ?>">
        </label>
        <?php if ($edit_row) { ?>
            <label>Points
                <input type="number" name="points" min="0" value="<?php echo e($edit_row['points']); ?>">
            </label>
        <?php } ?>

        <div class="form-buttons">
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add customer'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="customers.php">Cancel</a><?php } ?>
        </div>
    </form>
</section>

<section class="box">
    <h2>All customers</h2>
    <table>
        <tr><th>ID</th><th>Name</th><th>Phone</th><th>Points</th><th>Invoices</th><th>Actions</th></tr>
        <?php while ($row = $customers->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['customer_id']; ?></td>
                <td><?php echo e($row['name']); ?></td>
                <td><?php echo e($row['phone']); ?></td>
                <td><span class="badge badge-green"><?php echo $row['points']; ?></span></td>
                <td><?php echo $row['total_invoices']; ?></td>
                <td class="actions">
                    <a class="btn btn-small" href="customers.php?edit=<?php echo $row['customer_id']; ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="customer_id" value="<?php echo $row['customer_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
