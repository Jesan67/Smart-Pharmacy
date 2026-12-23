<?php
// =====================================================================
// products.php
// Table used: Product (and Batch, to calculate total_stock)
// Lets the user Add, Edit, Delete and List products (CRUD).
// =====================================================================

require_once 'includes/auth.php';
mark_expired_batches($conn);

// ---------------------------------------------------------------------
// 1. Handle form buttons (they send a POST request with an "action")
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];

    // ---- ADD a new product ----
    if ($action === 'add') {
        $brand  = trim($_POST['brand_name']);
        $generic = trim($_POST['generic_name']);
        $price  = (float)$_POST['unit_price'];
        $tax    = (float)$_POST['tax_rate'];
        $rx     = isset($_POST['is_rx_required']) ? 1 : 0;   // checkbox

        $stmt = $conn->prepare("INSERT INTO Product (brand_name, generic_name, unit_price, tax_rate, is_rx_required)
                                VALUES (?, ?, ?, ?, ?)");
        // "ssddi" = string, string, double, double, integer
        $stmt->bind_param("ssddi", $brand, $generic, $price, $tax, $rx);
        $stmt->execute();
        set_message('success', "Product \"$brand\" added.");
    }

    // ---- UPDATE an existing product ----
    if ($action === 'update') {
        $id     = (int)$_POST['product_id'];
        $brand  = trim($_POST['brand_name']);
        $generic = trim($_POST['generic_name']);
        $price  = (float)$_POST['unit_price'];
        $tax    = (float)$_POST['tax_rate'];
        $rx     = isset($_POST['is_rx_required']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE Product
                                SET brand_name = ?, generic_name = ?, unit_price = ?, tax_rate = ?, is_rx_required = ?
                                WHERE product_id = ?");
        $stmt->bind_param("ssddii", $brand, $generic, $price, $tax, $rx, $id);
        $stmt->execute();
        set_message('success', "Product updated.");
    }

    // ---- DELETE a product ----
    if ($action === 'delete') {
        $id = (int)$_POST['product_id'];
        // try/catch: if the product was already sold (Contains table),
        // the foreign key stops the delete and MySQL gives an error.
        try {
            $stmt = $conn->prepare("DELETE FROM Product WHERE product_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            set_message('success', "Product deleted.");
        } catch (mysqli_sql_exception $error) {
            set_message('error', "Cannot delete: this product appears in old invoices.");
        }
    }

    go_to('products.php');   // reload the page (stops double-submits)
}

// ---------------------------------------------------------------------
// 2. If the Edit link was clicked (?edit=5), load that product
// ---------------------------------------------------------------------
$edit_row = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Product WHERE product_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_row = $stmt->get_result()->fetch_assoc();
}

// ---------------------------------------------------------------------
// 3. Read all products for the list.
//    total_stock is a DERIVED attribute: we add up qty_in_stock of the
//    product's Available batches using LEFT JOIN + SUM + GROUP BY.
// ---------------------------------------------------------------------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$like   = '%' . $search . '%';
$stmt = $conn->prepare(
    "SELECT p.*, IFNULL(SUM(b.qty_in_stock), 0) AS total_stock
     FROM Product p
     LEFT JOIN Batch b ON b.product_id = p.product_id AND b.status = 'Available'
     WHERE p.brand_name LIKE ? OR p.generic_name LIKE ?
     GROUP BY p.product_id
     ORDER BY p.brand_name"
);
$stmt->bind_param("ss", $like, $like);
$stmt->execute();
$products = $stmt->get_result();

$page_title = "Products";
require_once 'includes/header.php';
?>

<!-- Add / Edit form. The same form is used for both. -->
<section class="box">
    <h2><?php echo $edit_row ? 'Edit product' : 'Add a new product'; ?></h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="action" value="<?php echo $edit_row ? 'update' : 'add'; ?>">
        <input type="hidden" name="product_id" value="<?php echo $edit_row ? $edit_row['product_id'] : ''; ?>">

        <label>Brand name
            <input type="text" name="brand_name" required value="<?php echo e($edit_row['brand_name'] ?? ''); ?>">
        </label>
        <label>Generic name
            <input type="text" name="generic_name" required value="<?php echo e($edit_row['generic_name'] ?? ''); ?>">
        </label>
        <label>Unit price (Tk)
            <input type="number" name="unit_price" step="0.01" min="0" required value="<?php echo e($edit_row['unit_price'] ?? ''); ?>">
        </label>
        <label>Tax rate (%)
            <input type="number" name="tax_rate" step="0.01" min="0" required value="<?php echo e($edit_row['tax_rate'] ?? '5'); ?>">
        </label>
        <label class="checkbox">
            <input type="checkbox" name="is_rx_required" <?php echo (!empty($edit_row['is_rx_required'])) ? 'checked' : ''; ?>>
            Needs a prescription
        </label>

        <div class="form-buttons">
            <button type="submit" class="btn"><?php echo $edit_row ? 'Save changes' : 'Add product'; ?></button>
            <?php if ($edit_row) { ?><a class="btn btn-grey" href="products.php">Cancel</a><?php } ?>
        </div>
    </form>
</section>

<!-- List of all products -->
<section class="box">
    <h2>All products</h2>
    <form method="get" class="search-form">
        <input type="text" name="search" placeholder="Search brand or generic name" value="<?php echo e($search); ?>">
        <button class="btn btn-small" type="submit">Search</button>
    </form>

    <table>
        <tr>
            <th>ID</th><th>Brand</th><th>Generic</th><th>Unit price</th>
            <th>Tax</th><th>Prescription?</th><th>Total stock</th><th>Actions</th>
        </tr>
        <?php while ($row = $products->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['product_id']; ?></td>
                <td><?php echo e($row['brand_name']); ?></td>
                <td><?php echo e($row['generic_name']); ?></td>
                <td><?php echo money($row['unit_price']); ?></td>
                <td><?php echo e($row['tax_rate']); ?>%</td>
                <td><?php echo $row['is_rx_required'] ? '<span class="badge badge-orange">Yes</span>' : 'No'; ?></td>
                <td><?php echo $row['total_stock']; ?></td>
                <td class="actions">
                    <a class="btn btn-small" href="products.php?edit=<?php echo $row['product_id']; ?>">Edit</a>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Delete</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
