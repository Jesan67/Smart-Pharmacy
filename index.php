<?php
// =====================================================================
// index.php  (Dashboard)
// Tables used: Product, Customer, Invoice, Contains, Delivery, Batch
// Shows quick numbers, low-stock products and batches that expire soon.
// =====================================================================

require_once 'includes/auth.php';
mark_expired_batches($conn);   // keep Batch.status up to date

// ---- Simple counts (one number each) ----
$total_products  = $conn->query("SELECT COUNT(*) AS n FROM Product")->fetch_assoc()['n'];
$total_customers = $conn->query("SELECT COUNT(*) AS n FROM Customer")->fetch_assoc()['n'];
$today_invoices  = $conn->query("SELECT COUNT(*) AS n FROM Invoice WHERE DATE(invoice_date) = CURDATE()")->fetch_assoc()['n'];
$pending_deliveries = $conn->query("SELECT COUNT(*) AS n FROM Delivery WHERE delivery_status <> 'Delivered'")->fetch_assoc()['n'];

// ---- Today's sales amount ----
// Price of items (Contains x Product) + tax of today's invoices.
$sql = "SELECT IFNULL(SUM(c.qty_sold * p.unit_price + c.item_tax), 0) AS amount
        FROM Invoice i
        JOIN `Contains` c ON c.invoice_id = i.invoice_id
        JOIN Product p    ON p.product_id = c.product_id
        WHERE DATE(i.invoice_date) = CURDATE()";
$today_sales = $conn->query($sql)->fetch_assoc()['amount'];

// ---- Low stock: products whose total_stock (derived) is under 50 ----
// total_stock = SUM of qty_in_stock of the product's "Available" batches.
$low_stock = $conn->query(
    "SELECT p.product_id, p.brand_name, p.generic_name,
            IFNULL(SUM(b.qty_in_stock), 0) AS total_stock
     FROM Product p
     LEFT JOIN Batch b ON b.product_id = p.product_id AND b.status = 'Available'
     GROUP BY p.product_id
     HAVING total_stock < 50
     ORDER BY total_stock"
);

// ---- Batches that expire in the next 30 days ----
$expiring = $conn->query(
    "SELECT p.brand_name, b.batch_no, b.expiry_date, b.qty_in_stock
     FROM Batch b
     JOIN Product p ON p.product_id = b.product_id
     WHERE b.status = 'Available'
       AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
     ORDER BY b.expiry_date"
);

$page_title = "Dashboard";
require_once 'includes/header.php';
?>

<!-- Number cards -->
<div class="cards">
    <div class="card"><span><?php echo $total_products; ?></span>Products</div>
    <div class="card"><span><?php echo $total_customers; ?></span>Customers</div>
    <div class="card"><span><?php echo $today_invoices; ?></span>Sales today</div>
    <div class="card"><span><?php echo money($today_sales); ?></span>Sales amount today</div>
    <div class="card"><span><?php echo $pending_deliveries; ?></span>Deliveries not finished</div>
</div>

<div class="two-columns">
    <section class="box">
        <h2>Low stock (under 50 units)</h2>
        <table>
            <tr><th>Product</th><th>Generic</th><th>Total stock</th></tr>
            <?php while ($row = $low_stock->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo e($row['brand_name']); ?></td>
                    <td><?php echo e($row['generic_name']); ?></td>
                    <td><span class="badge badge-red"><?php echo $row['total_stock']; ?></span></td>
                </tr>
            <?php } ?>
        </table>
    </section>

    <section class="box">
        <h2>Expiring in the next 30 days</h2>
        <table>
            <tr><th>Product</th><th>Batch</th><th>Expiry date</th><th>Qty</th></tr>
            <?php while ($row = $expiring->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo e($row['brand_name']); ?></td>
                    <td><?php echo e($row['batch_no']); ?></td>
                    <td><span class="badge badge-orange"><?php echo e($row['expiry_date']); ?></span></td>
                    <td><?php echo $row['qty_in_stock']; ?></td>
                </tr>
            <?php } ?>
        </table>
    </section>
</div>

<p><a class="btn" href="new_sale.php">+ Make a new sale</a></p>

<?php require_once 'includes/footer.php'; ?>
