<?php
// =====================================================================
// substitutes.php
// Table used: Substitutes  (recursive M:N relationship Product <-> Product)
// brand_product_id   = the medicine the customer asked for
// generic_product_id = another medicine that can be given instead
// Also has a "find a substitute" search for when a medicine is out of stock.
// =====================================================================

require_once 'includes/auth.php';
mark_expired_batches($conn);

// ---- 1. Handle the form buttons ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'];
    $brand_id   = (int)$_POST['brand_product_id'];
    $generic_id = (int)$_POST['generic_product_id'];

    if ($action === 'add') {
        if ($brand_id === $generic_id) {
            set_message('error', "A product cannot be a substitute for itself.");
        } else {
            try {
                $stmt = $conn->prepare("INSERT INTO Substitutes (brand_product_id, generic_product_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $brand_id, $generic_id);
                $stmt->execute();
                set_message('success', "Substitute added.");
            } catch (mysqli_sql_exception $error) {
                set_message('error', "This substitute pair already exists.");
            }
        }
    }

    if ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM Substitutes WHERE brand_product_id = ? AND generic_product_id = ?");
        $stmt->bind_param("ii", $brand_id, $generic_id);
        $stmt->execute();
        set_message('success', "Substitute removed.");
    }

    go_to('substitutes.php');
}

// ---- 2. Products for the drop-downs ----
$products = $conn->query("SELECT product_id, brand_name, generic_name FROM Product ORDER BY brand_name")->fetch_all(MYSQLI_ASSOC);

// ---- 3. All substitute pairs.
// The Product table is joined TWICE (b = brand side, g = generic side),
// because both columns point to Product. This is how a recursive
// relationship is read in SQL.
$pairs = $conn->query(
    "SELECT s.brand_product_id, s.generic_product_id,
            b.brand_name AS brand_name, b.generic_name AS brand_generic,
            g.brand_name AS sub_name,   g.generic_name AS sub_generic
     FROM Substitutes s
     JOIN Product b ON b.product_id = s.brand_product_id
     JOIN Product g ON g.product_id = s.generic_product_id
     ORDER BY b.brand_name"
);

// ---- 4. "Find a substitute": show substitutes of one product with their stock ----
$found = null;
if (isset($_GET['find'])) {
    $find_id = (int)$_GET['find'];
    $stmt = $conn->prepare(
        "SELECT g.brand_name, g.generic_name, g.unit_price,
                IFNULL(SUM(b.qty_in_stock), 0) AS total_stock
         FROM Substitutes s
         JOIN Product g    ON g.product_id = s.generic_product_id
         LEFT JOIN Batch b ON b.product_id = g.product_id AND b.status = 'Available'
         WHERE s.brand_product_id = ?
         GROUP BY g.product_id"
    );
    $stmt->bind_param("i", $find_id);
    $stmt->execute();
    $found = $stmt->get_result();
}

$page_title = "Substitutes";
require_once 'includes/header.php';
?>

<div class="two-columns">
    <section class="box">
        <h2>Add a substitute</h2>
        <form method="post">
            <input type="hidden" name="action" value="add">
            <label>If the customer asks for
                <select name="brand_product_id">
                    <?php foreach ($products as $p) { ?>
                        <option value="<?php echo $p['product_id']; ?>"><?php echo e($p['brand_name'] . ' (' . $p['generic_name'] . ')'); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label>we can give instead
                <select name="generic_product_id">
                    <?php foreach ($products as $p) { ?>
                        <option value="<?php echo $p['product_id']; ?>"><?php echo e($p['brand_name'] . ' (' . $p['generic_name'] . ')'); ?></option>
                    <?php } ?>
                </select>
            </label>
            <button type="submit" class="btn">Add substitute</button>
        </form>
    </section>

    <section class="box">
        <h2>Find a substitute</h2>
        <form method="get">
            <label>Medicine
                <select name="find">
                    <?php foreach ($products as $p) { ?>
                        <option value="<?php echo $p['product_id']; ?>" <?php echo (isset($find_id) && $find_id == $p['product_id']) ? 'selected' : ''; ?>>
                            <?php echo e($p['brand_name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </label>
            <button type="submit" class="btn">Find</button>
        </form>

        <?php if ($found) { ?>
            <table>
                <tr><th>Substitute</th><th>Generic</th><th>Price</th><th>In stock</th></tr>
                <?php while ($row = $found->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo e($row['brand_name']); ?></td>
                        <td><?php echo e($row['generic_name']); ?></td>
                        <td><?php echo money($row['unit_price']); ?></td>
                        <td><?php echo $row['total_stock']; ?></td>
                    </tr>
                <?php } ?>
            </table>
            <?php if ($found->num_rows === 0) { ?><p class="muted">No substitutes saved for this medicine.</p><?php } ?>
        <?php } ?>
    </section>
</div>

<section class="box">
    <h2>All substitute pairs</h2>
    <table>
        <tr><th>Customer asks for</th><th>Can be replaced by</th><th>Action</th></tr>
        <?php while ($row = $pairs->fetch_assoc()) { ?>
            <tr>
                <td><?php echo e($row['brand_name'] . ' (' . $row['brand_generic'] . ')'); ?></td>
                <td><?php echo e($row['sub_name'] . ' (' . $row['sub_generic'] . ')'); ?></td>
                <td>
                    <form method="post" class="inline" onsubmit="return confirmDelete();">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="brand_product_id" value="<?php echo $row['brand_product_id']; ?>">
                        <input type="hidden" name="generic_product_id" value="<?php echo $row['generic_product_id']; ?>">
                        <button type="submit" class="btn btn-small btn-red">Remove</button>
                    </form>
                </td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
