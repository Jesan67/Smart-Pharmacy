<?php
// =====================================================================
// invoices.php
// Tables used: Invoice, User, Customer, Contains, Product, Delivery, Prescription
// Lists every sale. grand_total is a DERIVED attribute, so we calculate it:
//   grand_total = (price of all items) + total_tax + delivery charge
// =====================================================================

require_once 'includes/auth.php';

// Optional filter by date (YYYY-MM-DD). Empty = show all.
$date = $_GET['date'] ?? '';

$sql = "SELECT i.invoice_id, i.invoice_date, i.total_tax,
               c.name AS customer_name,
               CONCAT(u.first_name, ' ', u.last_name) AS staff_name,
               d.delivery_status,
               pr.prescription_id,
               -- price of the items: sub-query on Contains x Product
               (SELECT IFNULL(SUM(ct.qty_sold * p.unit_price), 0)
                FROM `Contains` ct
                JOIN Product p ON p.product_id = ct.product_id
                WHERE ct.invoice_id = i.invoice_id) AS items_total,
               IFNULL(d.delivery_charge, 0) AS delivery_charge
        FROM Invoice i
        JOIN `User` u          ON u.user_id = i.user_id           -- processes
        LEFT JOIN Customer c    ON c.customer_id = i.customer_id   -- places (NULL = walk-in)
        LEFT JOIN Delivery d    ON d.invoice_id = i.invoice_id     -- has_delivery
        LEFT JOIN Prescription pr ON pr.invoice_id = i.invoice_id  -- verifies
        WHERE (? = '' OR DATE(i.invoice_date) = ?)
        ORDER BY i.invoice_date DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $date, $date);
$stmt->execute();
$invoices = $stmt->get_result();

$page_title = "Invoices";
require_once 'includes/header.php';
?>

<section class="box">
    <form method="get" class="search-form">
        <label>Show sales of one day
            <input type="date" name="date" value="<?php echo e($date); ?>">
        </label>
        <button type="submit" class="btn btn-small">Filter</button>
        <a class="btn btn-small btn-grey" href="invoices.php">Show all</a>
    </form>

    <table>
        <tr>
            <th>Invoice</th><th>Date</th><th>Customer</th><th>Sold by</th>
            <th>Tax</th><th>Grand total</th><th>Prescription</th><th>Delivery</th><th></th>
        </tr>
        <?php while ($row = $invoices->fetch_assoc()) {
            // grand_total (derived attribute)
            $grand_total = $row['items_total'] + $row['total_tax'] + $row['delivery_charge'];
        ?>
            <tr>
                <td>#<?php echo $row['invoice_id']; ?></td>
                <td><?php echo e($row['invoice_date']); ?></td>
                <td><?php echo e($row['customer_name'] ?? 'Walk-in'); ?></td>
                <td><?php echo e($row['staff_name']); ?></td>
                <td><?php echo money($row['total_tax']); ?></td>
                <td><strong><?php echo money($grand_total); ?></strong></td>
                <td><?php echo $row['prescription_id'] ? 'Yes' : '-'; ?></td>
                <td><?php echo $row['delivery_status'] ? e($row['delivery_status']) : '-'; ?></td>
                <td><a class="btn btn-small" href="invoice_view.php?id=<?php echo $row['invoice_id']; ?>">View</a></td>
            </tr>
        <?php } ?>
    </table>
    <?php if ($invoices->num_rows === 0) { ?><p class="muted">No invoices found.</p><?php } ?>
</section>

<?php require_once 'includes/footer.php'; ?>
