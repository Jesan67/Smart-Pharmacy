<?php
// =====================================================================
// batches.php
// Table used: Batch  (weak entity of Product, relationship has_batch)
// A batch has no id of its own. It is found by (product_id, batch_no),
// so every form here sends BOTH values.
// =====================================================================

require_once 'includes/auth.php';
mark_expired_batches($conn);

$statuses = ['Available', 'Sold Out', 'Expired', 'Removed'];   // allowed Batch.status values

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'];
    $product_id = (int)$_POST['product_id'];
    $batch_no   = trim($_POST['batch_no']);

    if ($action === 'add') {
        $expiry = $_POST['expiry_date'];
        $qty    = (int)$_POST['qty_in_stock'];
        try {
            $stmt = $conn->prepare("INSERT INTO Batch (product_id, batch_no, expiry_date, qty_in_stock, status)
                                    VALUES (?, ?, ?, ?, 'Available')");
            $stmt->bind_param("issi", $product_id, $batch_no, $expiry, $qty);
            $stmt->execute();
            set_message('success', "Batch $batch_no added.");
        } catch (mysqli_sql_exception $error) {
            // (product_id, batch_no) is the primary key -> no duplicates.
            set_message('error', "This product already has a batch called $batch_no.");
        }
    }

    if ($action === 'update') {
        $expiry = $_POST['expiry_date'];
        $qty    = (int)$_POST['qty_in_stock'];
        $status = in_array($_POST['status'], $statuses) ? $_POST['status'] : 'Available';
        $stmt = $conn->prepare("UPDATE Batch SET expiry_date = ?, qty_in_stock = ?, status = ?
                                WHERE product_id = ? AND batch_no = ?");
        $stmt->bind_param("sisis", $expiry, $qty, $status, $product_id, $batch_no);
        $stmt->execute();
        set_message('success', "Batch $batch_no updated.");
    }

    if ($action === 'delete') {
        try {
            $stmt = $conn->prepare("DELETE FROM Batch WHERE product_id = ? AND batch_no = ?");
            $stmt->bind_param("is", $product_id, $batch_no);
            $stmt->execute();
            set_message('success', "Batch $batch_no deleted.");
        } catch (mysqli_sql_exception $error) {
            set_message('error', "Cannot delete: batch $batch_no was sold in an invoice.");
        }
    }

    go_to('batches.php');
}

// ---- 2. Load the batch to edit (?product=1&batch=NP-2401) ----
$edit_row = null;
if (isset($_GET['product']) && isset($_GET['batch'])) {
    $product_id = (int)$_GET['product'];
    $batch_no   = $_GET['batch'];
    $stmt = $conn->prepare("SELECT * FROM Batch WHERE product_id = ? AND batch_no = ?");
    $stmt->bind_param("is", $product_id, $batch_no);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---- 3. Products for the drop-down, and all batches with their product name ----
$products = $conn->query("SELECT product_id, brand_name FROM Product ORDER BY brand_name")->fetch_all(MYSQLI_ASSOC);
$batches  = $conn->query(
    "SELECT b.*, p.brand_name
     FROM Batch b
     JOIN Product p ON p.product_id = b.product_id
     ORDER BY p.brand_name, b.expiry_date"
);

// Colour for each status badge (used in the table below).
$badge_colour = ['Available' => 'badge-green', 'Sold Out' => 'badge-grey', 'Expired' => 'badge-red', 'Removed' => 'badge-grey'];

$page_title = "Batches";
require_once 'includes/header.php';
?>

<section class="box">
    <h2><?php echo $edit_row ? 'Edit batch' : 'Add a new batch (new stock arrived)'; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">

        <?php if ($edit_row) { ?>
            <!-- When editing, the key (product + batch no) cannot change -->
            <input type="hidden" name="product_id" value="<?php echo $edit_row['product_id']; ?>">
            <input type="hidden" name="batch_no" value="<?php echo e($edit_row['batch_no']); ?>">
            <label>Batch
                <input type="text" value="<?php echo e($edit_row['batch_no']); ?>" disabled>
            </label>
        <?php } else { ?>
            <label>Product
                <select name="product_id" required>
                    <?php foreach ($products as $p) { ?>
                        <option value="<?php echo $p['product_id']; ?>"><?php echo e($p['brand_name']); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label>Batch no
                <input type="text" name="batch_no" required>
            </label>
        <?php } ?>

        <label>Expiry date
            <input type="date" name="expiry_date" required value="<?php echo e($edit_row['expiry_date'] ?? ''); ?>">
        </label>
        <label>Quantity in stock
            <input type="number" name="qty_in_stock" min="0" required value="<?php echo e($edit_row['qty_in_stock'] ?? ''); ?>">
        </label>

        <?php if ($edit_row) { ?>
            <label>Status
                <select name="status">
                    <?php foreach ($statuses as $s) { ?>
                        <option <?php echo ($edit_row['status'] === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                    <?php } ?>
                </select>
            </label>
        <?php } ?>

        <div class="form-buttons">
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add batch'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="batches.php">Cancel</a><?php } ?>
        </div>
    </form>
</section>

<section class="box">
    <h2>All batches</h2>
    <table>
        <tr><th>Product</th><th>Batch no</th><th>Expiry date</th><th>Qty in stock</th><th>Status</th><th>Actions</th></tr>
        <?php while ($row = $batches->fetch_assoc()) { ?>
            <tr>
                <td><?php echo e($row['brand_name']); ?></td>
                <td><?php echo e($row['batch_no']); ?></td>
                <td><?php echo e($row['expiry_date']); ?></td>
                <td><?php echo $row['qty_in_stock']; ?></td>
                <td><span class="badge <?php echo $badge_colour[$row['status']] ?? ''; ?>"><?php echo e($row['status']); ?></span></td>
                <td class="actions">
                    <!-- urlencode() makes the batch no safe to put in a link -->
                    <a class="btn btn-small" href="batches.php?product=<?php echo $row['product_id']; ?>&batch=<?php echo urlencode($row['batch_no']); ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                        <input type="hidden" name="batch_no" value="<?php echo e($row['batch_no']); ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
