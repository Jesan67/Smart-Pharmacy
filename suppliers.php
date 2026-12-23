<?php
// =====================================================================
// suppliers.php
// Tables used: Supplier, Supplier_Phone
// "phones" is a multi-valued attribute, so a supplier can have many
// phone numbers. They are stored in Supplier_Phone (one row per phone).
// =====================================================================

require_once 'includes/auth.php';

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];

    // Add a supplier, and its first phone number if one was typed.
    if ($action === 'add') {
        $name  = trim($_POST['supplier_name']);
        $phone = trim($_POST['phone']);

        $stmt = $conn->prepare("INSERT INTO Supplier (supplier_name) VALUES (?)");
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $new_id = $conn->insert_id;   // the supplier_id MySQL just created

        if ($phone !== '') {
            $stmt = $conn->prepare("INSERT INTO Supplier_Phone (supplier_id, phone) VALUES (?, ?)");
            $stmt->bind_param("is", $new_id, $phone);
            $stmt->execute();
        }
        set_message('success', "Supplier \"$name\" added.");
    }

    // Change a supplier's name.
    if ($action === 'update') {
        $id   = (int)$_POST['supplier_id'];
        $name = trim($_POST['supplier_name']);
        $stmt = $conn->prepare("UPDATE Supplier SET supplier_name = ? WHERE supplier_id = ?");
        $stmt->bind_param("si", $name, $id);
        $stmt->execute();
        set_message('success', "Supplier updated.");
    }

    // Delete a supplier. Its phones and Supplies rows are deleted too (ON DELETE CASCADE).
    if ($action === 'delete') {
        $id = (int)$_POST['supplier_id'];
        $stmt = $conn->prepare("DELETE FROM Supplier WHERE supplier_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        set_message('success', "Supplier deleted.");
    }

    // Add one more phone number to a supplier.
    if ($action === 'add_phone') {
        $id    = (int)$_POST['supplier_id'];
        $phone = trim($_POST['phone']);
        try {
            $stmt = $conn->prepare("INSERT INTO Supplier_Phone (supplier_id, phone) VALUES (?, ?)");
            $stmt->bind_param("is", $id, $phone);
            $stmt->execute();
            set_message('success', "Phone number added.");
        } catch (mysqli_sql_exception $error) {
            // (supplier_id, phone) is the primary key, so the same phone cannot be added twice.
            set_message('error', "This supplier already has that phone number.");
        }
    }

    // Remove one phone number.
    if ($action === 'delete_phone') {
        $id    = (int)$_POST['supplier_id'];
        $phone = $_POST['phone'];
        $stmt = $conn->prepare("DELETE FROM Supplier_Phone WHERE supplier_id = ? AND phone = ?");
        $stmt->bind_param("is", $id, $phone);
        $stmt->execute();
        set_message('success', "Phone number removed.");
    }

    go_to('suppliers.php');
}

// ---- 2. Load the supplier to edit ----
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Supplier WHERE supplier_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---- 3. Read all suppliers into a PHP array ----
$suppliers = $conn->query("SELECT * FROM Supplier ORDER BY supplier_name")->fetch_all(MYSQLI_ASSOC);

// Read all phones and group them by supplier_id:
// $phones[1] = ['0170...', '02-98...']
$phones = [];
$result = $conn->query("SELECT supplier_id, phone FROM Supplier_Phone ORDER BY phone");
while ($row = $result->fetch_assoc()) {
    $phones[$row['supplier_id']][] = $row['phone'];
}

$page_title = "Suppliers";
require_once 'includes/header.php';
?>

<div class="two-columns">
    <section class="box">
        <h2><?php echo $edit_row ? 'Edit supplier' : 'Add a new supplier'; ?></h2>
        <form method="post">
            <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">
            <input type="hidden" name="supplier_id" value="<?php echo $edit_row['supplier_id'] ?? ''; ?>">

            <label>Supplier name
                <input type="text" name="supplier_name" required value="<?php echo e($edit_row['supplier_name'] ?? ''); ?>">
            </label>
            <?php if (!$edit_row) { ?>
                <label>Phone (optional)
                    <input type="text" name="phone">
                </label>
            <?php } ?>
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add supplier'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="suppliers.php">Cancel</a><?php } ?>
        </form>
    </section>

    <section class="box">
        <h2>Add another phone number</h2>
        <form method="post">
            <input type="hidden" name="action" value="add_phone">
            <label>Supplier
                <select name="supplier_id" required>
                    <?php foreach ($suppliers as $s) { ?>
                        <option value="<?php echo $s['supplier_id']; ?>"><?php echo e($s['supplier_name']); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label>Phone
                <input type="text" name="phone" required>
            </label>
            <button type="submit" class="btn">Add phone</button>
        </form>
    </section>
</div>

<section class="box">
    <h2>All suppliers</h2>
    <table>
        <tr><th>ID</th><th>Supplier name</th><th>Phone numbers</th><th>Actions</th></tr>
        <?php foreach ($suppliers as $s) { ?>
            <tr>
                <td><?php echo $s['supplier_id']; ?></td>
                <td><?php echo e($s['supplier_name']); ?></td>
                <td>
                    <?php foreach ($phones[$s['supplier_id']] ?? [] as $phone) { ?>
                        <!-- each phone has a small x button to remove it -->
                        <form method="post" class="inline chip">
                            <input type="hidden" name="action" value="delete_phone">
                            <input type="hidden" name="supplier_id" value="<?php echo $s['supplier_id']; ?>">
                            <input type="hidden" name="phone" value="<?php echo e($phone); ?>">
                            <?php echo e($phone); ?>
                            <button type="submit" title="Remove this phone">&times;</button>
                        </form>
                    <?php } ?>
                </td>
                <td class="actions">
                    <a class="btn btn-small" href="suppliers.php?edit=<?php echo $s['supplier_id']; ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="supplier_id" value="<?php echo $s['supplier_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
