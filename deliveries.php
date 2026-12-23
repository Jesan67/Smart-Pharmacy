<?php
// =====================================================================
// deliveries.php
// Tables used: Delivery, Inside_Dhaka, Outside_Dhaka, Rider, Invoice, Customer
// Deliveries are CREATED on the New Sale page. Here we assign a rider
// ("delivers" relationship) and update the delivery status and date.
// =====================================================================

require_once 'includes/auth.php';

$statuses = ['Pending', 'On the way', 'Delivered'];   // allowed delivery_status values

// ---- 1. Save the changes for one delivery ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $delivery_id = (int)$_POST['delivery_id'];
    $rider_id    = ($_POST['rider_id'] === '') ? null : (int)$_POST['rider_id'];  // empty = no rider yet
    $status      = in_array($_POST['delivery_status'], $statuses) ? $_POST['delivery_status'] : 'Pending';
    $date        = ($_POST['delivery_date'] === '') ? null : $_POST['delivery_date'];

    // If it is marked Delivered without a date, use today's date.
    if ($status === 'Delivered' && $date === null) {
        $date = date('Y-m-d');
    }

    $stmt = $conn->prepare("UPDATE Delivery SET rider_id = ?, delivery_status = ?, delivery_date = ? WHERE delivery_id = ?");
    $stmt->bind_param("issi", $rider_id, $status, $date, $delivery_id);
    $stmt->execute();
    set_message('success', "Delivery #$delivery_id updated.");
    go_to('deliveries.php');
}

// ---- 2. Load one delivery to edit ----
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Delivery WHERE delivery_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

$riders = $conn->query("SELECT rider_id, rider_name FROM Rider ORDER BY rider_name")->fetch_all(MYSQLI_ASSOC);

// ---- 3. All deliveries. Inside_Dhaka and Outside_Dhaka are LEFT JOINed;
//         only one of them has a row for each delivery (disjoint).
$filter = $_GET['status'] ?? '';
$stmt = $conn->prepare(
    "SELECT d.*, ind.thana, od.district, od.upazila, r.rider_name, c.name AS customer_name
     FROM Delivery d
     JOIN Invoice i             ON i.invoice_id = d.invoice_id
     LEFT JOIN Customer c       ON c.customer_id = i.customer_id
     LEFT JOIN Inside_Dhaka ind ON ind.delivery_id = d.delivery_id
     LEFT JOIN Outside_Dhaka od ON od.delivery_id = d.delivery_id
     LEFT JOIN Rider r          ON r.rider_id = d.rider_id
     WHERE (? = '' OR d.delivery_status = ?)
     ORDER BY d.delivery_id DESC"
);
$stmt->bind_param("ss", $filter, $filter);
$stmt->execute();
$deliveries = $stmt->get_result();

$badge_colour = ['Pending' => 'badge-orange', 'On the way' => 'badge-blue', 'Delivered' => 'badge-green'];

$page_title = "Deliveries";
require_once 'includes/header.php';
?>

<?php if ($edit_row) { ?>
<section class="box">
    <h2>Update delivery #<?php echo $edit_row['delivery_id']; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="delivery_id" value="<?php echo $edit_row['delivery_id']; ?>">
        <label>Rider
            <select name="rider_id">
                <option value="">-- Not assigned --</option>
                <?php foreach ($riders as $r) { ?>
                    <option value="<?php echo $r['rider_id']; ?>" <?php echo ($edit_row['rider_id'] == $r['rider_id']) ? 'selected' : ''; ?>>
                        <?php echo e($r['rider_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </label>
        <label>Status
            <select name="delivery_status">
                <?php foreach ($statuses as $s) { ?>
                    <option <?php echo ($edit_row['delivery_status'] === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Delivery date
            <input type="date" name="delivery_date" value="<?php echo e($edit_row['delivery_date'] ?? ''); ?>">
        </label>
        <div class="form-buttons">
            <button type="submit" class="btn">Save</button>
            <a class="btn btn-grey" href="deliveries.php">Cancel</a>
        </div>
    </form>
</section>
<?php } ?>

<section class="box">
    <form method="get" class="search-form">
        <label>Show
            <select name="status">
                <option value="">All deliveries</option>
                <?php foreach ($statuses as $s) { ?>
                    <option <?php echo ($filter === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                <?php } ?>
            </select>
        </label>
        <button type="submit" class="btn btn-small">Filter</button>
    </form>

    <table>
        <tr>
            <th>#</th><th>Invoice</th><th>Customer</th><th>Address</th><th>Area</th>
            <th>Charge</th><th>Rider</th><th>Status</th><th>Date</th><th></th>
        </tr>
        <?php while ($row = $deliveries->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['delivery_id']; ?></td>
                <td><a href="invoice_view.php?id=<?php echo $row['invoice_id']; ?>">#<?php echo $row['invoice_id']; ?></a></td>
                <td><?php echo e($row['customer_name'] ?? 'Walk-in'); ?></td>
                <td><?php echo e($row['address']); ?></td>
                <td>
                    <?php if ($row['thana'] !== null) { ?>
                        Inside Dhaka (<?php echo e($row['thana']); ?>)
                    <?php } else { ?>
                        Outside Dhaka (<?php echo e($row['upazila'] . ', ' . $row['district']); ?>)
                    <?php } ?>
                </td>
                <td><?php echo money($row['delivery_charge']); ?></td>
                <td><?php echo e($row['rider_name'] ?? 'Not assigned'); ?></td>
                <td><span class="badge <?php echo $badge_colour[$row['delivery_status']] ?? ''; ?>"><?php echo e($row['delivery_status']); ?></span></td>
                <td><?php echo e($row['delivery_date'] ?? '-'); ?></td>
                <td><a class="btn btn-small" href="deliveries.php?edit=<?php echo $row['delivery_id']; ?>">Update</a></td>
            </tr>
        <?php } ?>
    </table>
    <?php if ($deliveries->num_rows === 0) { ?><p class="muted">No deliveries found.</p><?php } ?>
</section>

<?php require_once 'includes/footer.php'; ?>
