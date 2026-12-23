<?php
// =====================================================================
// supplies.php
// Table used: Supplies  (M:N relationship between Supplier and Product)
// Records which supplier supplies which product, at what wholesale price.
// Primary key = (supplier_id, product_id).
// =====================================================================

require_once 'includes/auth.php';

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'];
    $supplier_id = (int)$_POST['supplier_id'];
    $product_id  = (int)$_POST['product_id'];

    // Add a new link, or update the price if this pair already exists.
    // "ON DUPLICATE KEY UPDATE" = if the primary key is already there, update instead.
    if ($action === 'save') {
        $price = (float)$_POST['wholesale_price'];
        $stmt = $conn->prepare("INSERT INTO Supplies (supplier_id, product_id, wholesale_price)
                                VALUES (?, ?, ?)
                                ON DUPLICATE KEY UPDATE wholesale_price = VALUES(wholesale_price)");
        $stmt->bind_param("iid", $supplier_id, $product_id, $price);
        $stmt->execute();
        set_message('success', "Supply price saved.");
    }

    if ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM Supplies WHERE supplier_id = ? AND product_id = ?");
        $stmt->bind_param("ii", $supplier_id, $product_id);
        $stmt->execute();
        set_message('success', "Supply link removed.");
    }

    go_to('supplies.php');
}

// ---- 2. Lists for the drop-downs ----
$suppliers = $conn->query("SELECT supplier_id, supplier_name FROM Supplier ORDER BY supplier_name")->fetch_all(MYSQLI_ASSOC);
$products  = $conn->query("SELECT product_id, brand_name FROM Product ORDER BY brand_name")->fetch_all(MYSQLI_ASSOC);

// ---- 3. All supply links, joined with names. Profit = selling price - wholesale price ----
$supplies = $conn->query(
    "SELECT s.supplier_id, s.product_id, s.wholesale_price,
            sp.supplier_name, p.brand_name, p.unit_price,
            (p.unit_price - s.wholesale_price) AS profit_per_unit
     FROM Supplies s
     JOIN Supplier sp ON sp.supplier_id = s.supplier_id
     JOIN Product p   ON p.product_id  = s.product_id
     ORDER BY p.brand_name, s.wholesale_price"
);

$page_title = "Supplies (Supplier - Product)";
require_once 'includes/header.php';
?>

<section class="box">
    <h2>Add or change a supply price</h2>
    <p class="muted">Choose a supplier and a product. If the pair already exists, its price is updated.</p>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="save">
        <label>Supplier
            <select name="supplier_id" required>
                <?php foreach ($suppliers as $s) { ?>
                    <option value="<?php echo $s['supplier_id']; ?>"><?php echo e($s['supplier_name']); ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Product
            <select name="product_id" required>
                <?php foreach ($products as $p) { ?>
                    <option value="<?php echo $p['product_id']; ?>"><?php echo e($p['brand_name']); ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Wholesale price (Tk)
            <input type="number" name="wholesale_price" step="0.01" min="0" required>
        </label>
        <div class="form-buttons"><button type="submit" class="btn">Save</button></div>
    </form>
</section>

<section class="box">
    <h2>Who supplies what</h2>
    <table>
        <tr><th>Product</th><th>Supplier</th><th>Wholesale price</th><th>Selling price</th><th>Profit per unit</th><th>Action</th></tr>
        <?php while ($row = $supplies->fetch_assoc()) { ?>
            <tr>
                <td><?php echo e($row['brand_name']); ?></td>
                <td><?php echo e($row['supplier_name']); ?></td>
                <td><?php echo money($row['wholesale_price']); ?></td>
                <td><?php echo money($row['unit_price']); ?></td>
                <td><?php echo money($row['profit_per_unit']); ?></td>
                <td>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="supplier_id" value="<?php echo $row['supplier_id']; ?>">
                        <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Remove</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
