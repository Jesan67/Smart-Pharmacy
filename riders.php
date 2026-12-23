<?php
// =====================================================================
// riders.php
// Table used: Rider (and Delivery, to count each rider's deliveries)
// Add, Edit, Delete and List riders (CRUD).
// =====================================================================

require_once 'includes/auth.php';

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];

    if ($action === 'add') {
        $name    = trim($_POST['rider_name']);
        $phone   = trim($_POST['phone']);
        $vehicle = trim($_POST['vehicle_no']);
        $stmt = $conn->prepare("INSERT INTO Rider (rider_name, phone, vehicle_no) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $phone, $vehicle);
        $stmt->execute();
        set_message('success', "Rider \"$name\" added.");
    }

    if ($action === 'update') {
        $id      = (int)$_POST['rider_id'];
        $name    = trim($_POST['rider_name']);
        $phone   = trim($_POST['phone']);
        $vehicle = trim($_POST['vehicle_no']);
        $stmt = $conn->prepare("UPDATE Rider SET rider_name = ?, phone = ?, vehicle_no = ? WHERE rider_id = ?");
        $stmt->bind_param("sssi", $name, $phone, $vehicle, $id);
        $stmt->execute();
        set_message('success', "Rider updated.");
    }

    if ($action === 'delete') {
        $id = (int)$_POST['rider_id'];
        // Deliveries of this rider stay, their rider_id becomes NULL (ON DELETE SET NULL).
        $stmt = $conn->prepare("DELETE FROM Rider WHERE rider_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        set_message('success', "Rider deleted.");
    }

    go_to('riders.php');
}

// ---- 2. Load the rider to edit ----
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Rider WHERE rider_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---- 3. List riders with their number of deliveries ("delivers": Rider 1 --- N Delivery) ----
$riders = $conn->query(
    "SELECT r.*, COUNT(d.delivery_id) AS total_deliveries
     FROM Rider r
     LEFT JOIN Delivery d ON d.rider_id = r.rider_id
     GROUP BY r.rider_id
     ORDER BY r.rider_name"
);

$page_title = "Riders";
require_once 'includes/header.php';
?>

<section class="box">
    <h2><?php echo $edit_row ? 'Edit rider' : 'Add a new rider'; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">
        <input type="hidden" name="rider_id" value="<?php echo $edit_row['rider_id'] ?? ''; ?>">

        <label>Rider name
            <input type="text" name="rider_name" required value="<?php echo e($edit_row['rider_name'] ?? ''); ?>">
        </label>
        <label>Phone
            <input type="text" name="phone" value="<?php echo e($edit_row['phone'] ?? ''); ?>">
        </label>
        <label>Vehicle no
            <input type="text" name="vehicle_no" value="<?php echo e($edit_row['vehicle_no'] ?? ''); ?>">
        </label>

        <div class="form-buttons">
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add rider'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="riders.php">Cancel</a><?php } ?>
        </div>
    </form>
</section>

<section class="box">
    <h2>All riders</h2>
    <table>
        <tr><th>ID</th><th>Name</th><th>Phone</th><th>Vehicle no</th><th>Deliveries</th><th>Actions</th></tr>
        <?php while ($row = $riders->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['rider_id']; ?></td>
                <td><?php echo e($row['rider_name']); ?></td>
                <td><?php echo e($row['phone']); ?></td>
                <td><?php echo e($row['vehicle_no']); ?></td>
                <td><?php echo $row['total_deliveries']; ?></td>
                <td class="actions">
                    <a class="btn btn-small" href="riders.php?edit=<?php echo $row['rider_id']; ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="rider_id" value="<?php echo $row['rider_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
