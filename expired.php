<?php
// =====================================================================
// expired.php
// Tables used: Batch, Removes_Expired, User, Product
// "removes_expired" relationship (User M --- N Batch):
// a Pharmacist or Admin removes an expired batch from the shelf, and we
// record WHO removed it and WHEN (removal_date).
// =====================================================================

require_once 'includes/auth.php';
allow_roles(['Admin', 'Pharmacist']);   // cashiers cannot remove stock
mark_expired_batches($conn);

// ---- 1. "Remove" button was pressed ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = (int)$_POST['product_id'];
    $batch_no   = $_POST['batch_no'];

    // A transaction makes the two steps happen together:
    // if one fails, neither is saved.
    $conn->begin_transaction();
    try {
        // Step 1: record the removal (who, which batch, today's date).
        $stmt = $conn->prepare("INSERT INTO Removes_Expired (user_id, product_id, batch_no, removal_date)
                                VALUES (?, ?, ?, CURDATE())");
        $stmt->bind_param("iis", $current_user_id, $product_id, $batch_no);
        $stmt->execute();

        // Step 2: the batch is now off the shelf -> stock 0, status Removed.
        $stmt = $conn->prepare("UPDATE Batch SET qty_in_stock = 0, status = 'Removed'
                                WHERE product_id = ? AND batch_no = ?");
        $stmt->bind_param("is", $product_id, $batch_no);
        $stmt->execute();

        $conn->commit();
        set_message('success', "Batch $batch_no removed and recorded.");
    } catch (mysqli_sql_exception $error) {
        $conn->rollback();
        set_message('error', "Could not remove batch $batch_no.");
    }
    go_to('expired.php');
}

// ---- 2. Expired batches still on the shelf ----
$expired = $conn->query(
    "SELECT b.product_id, b.batch_no, b.expiry_date, b.qty_in_stock, p.brand_name
     FROM Batch b
     JOIN Product p ON p.product_id = b.product_id
     WHERE b.status = 'Expired'
     ORDER BY b.expiry_date"
);

// ---- 3. History of removals (who removed what) ----
$history = $conn->query(
    "SELECT r.removal_date, r.batch_no, p.brand_name, u.first_name, u.last_name
     FROM Removes_Expired r
     JOIN Product p ON p.product_id = r.product_id
     JOIN `User` u  ON u.user_id = r.user_id
     ORDER BY r.removal_date DESC"
);

$page_title = "Expired Batches";
require_once 'includes/header.php';
?>

<section class="box">
    <h2>Expired batches still on the shelf</h2>
    <table>
        <tr><th>Product</th><th>Batch no</th><th>Expired on</th><th>Qty</th><th>Action</th></tr>
        <?php while ($row = $expired->fetch_assoc()) { ?>
            <tr>
                <td><?php echo e($row['brand_name']); ?></td>
                <td><?php echo e($row['batch_no']); ?></td>
                <td><span class="badge badge-red"><?php echo e($row['expiry_date']); ?></span></td>
                <td><?php echo $row['qty_in_stock']; ?></td>
                <td>
                    <form method="post" class="inline" onsubmit="return confirm('Remove this batch from stock?');">
                        <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                        <input type="hidden" name="batch_no" value="<?php echo e($row['batch_no']); ?>">
                        <button type="submit" class="btn btn-small btn-red">Remove</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
    <?php if ($expired->num_rows === 0) { ?><p class="muted">No expired batches. Good job!</p><?php } ?>
</section>

<section class="box">
    <h2>Removal history</h2>
    <table>
        <tr><th>Date</th><th>Product</th><th>Batch no</th><th>Removed by</th></tr>
        <?php while ($row = $history->fetch_assoc()) { ?>
            <tr>
                <td><?php echo e($row['removal_date']); ?></td>
                <td><?php echo e($row['brand_name']); ?></td>
                <td><?php echo e($row['batch_no']); ?></td>
                <td><?php echo e($row['first_name'] . ' ' . $row['last_name']); ?></td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
