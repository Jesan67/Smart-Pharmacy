<?php
// =====================================================================
// invoice_view.php?id=5
// Shows one invoice with everything linked to it:
//   Invoice + User + Customer, its items (Contains + Product),
//   its Prescription, and its Delivery (+ Inside_Dhaka / Outside_Dhaka + Rider).
// =====================================================================

require_once 'includes/auth.php';

$invoice_id = (int)($_GET['id'] ?? 0);

// ---- 1. The invoice, who sold it and who bought it ----
$stmt = $conn->prepare(
    "SELECT i.*, c.name AS customer_name, c.phone AS customer_phone, c.points,
            CONCAT(u.first_name, ' ', u.last_name) AS staff_name, u.role
     FROM Invoice i
     JOIN `User` u       ON u.user_id = i.user_id
     LEFT JOIN Customer c ON c.customer_id = i.customer_id
     WHERE i.invoice_id = ?"
);
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();

if (!$invoice) {
    set_message('error', "Invoice not found.");
    go_to('invoices.php');
}

// ---- 2. The items (Contains joined with Product) ----
$stmt = $conn->prepare(
    "SELECT ct.batch_no, ct.qty_sold, ct.item_tax, p.brand_name, p.generic_name, p.unit_price
     FROM `Contains` ct
     JOIN Product p ON p.product_id = ct.product_id
     WHERE ct.invoice_id = ?"
);
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---- 3. The prescription (may be none) ----
$stmt = $conn->prepare("SELECT * FROM Prescription WHERE invoice_id = ?");
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$prescription = $stmt->get_result()->fetch_assoc();

// ---- 4. The delivery (may be none), with its area and rider ----
// LEFT JOIN both sub-tables: only one of them will have a row (disjoint).
$stmt = $conn->prepare(
    "SELECT d.*, ind.thana, od.district, od.upazila, r.rider_name, r.phone AS rider_phone
     FROM Delivery d
     LEFT JOIN Inside_Dhaka ind  ON ind.delivery_id = d.delivery_id
     LEFT JOIN Outside_Dhaka od  ON od.delivery_id = d.delivery_id
     LEFT JOIN Rider r           ON r.rider_id = d.rider_id
     WHERE d.invoice_id = ?"
);
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$delivery = $stmt->get_result()->fetch_assoc();

// ---- 5. Totals (grand_total is derived) ----
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += $item['unit_price'] * $item['qty_sold'];
}
$delivery_charge = $delivery ? $delivery['delivery_charge'] : 0;
$grand_total = $subtotal + $invoice['total_tax'] + $delivery_charge;

$page_title = "Invoice #" . $invoice_id;
require_once 'includes/header.php';
?>

<section class="box invoice">
    <div class="invoice-head">
        <div>
            <h2>Smart Pharmacy</h2>
            <p class="muted">Invoice #<?php echo $invoice_id; ?> &middot; <?php echo e($invoice['invoice_date']); ?></p>
        </div>
        <div>
            <p><strong>Customer:</strong> <?php echo e($invoice['customer_name'] ?? 'Walk-in customer'); ?>
               <?php if ($invoice['customer_phone']) { echo '(' . e($invoice['customer_phone']) . ')'; } ?></p>
            <p><strong>Sold by:</strong> <?php echo e($invoice['staff_name'] . ' (' . $invoice['role'] . ')'); ?></p>
        </div>
    </div>

    <table>
        <tr><th>Medicine</th><th>Batch</th><th>Qty</th><th>Unit price</th><th>Price</th><th>Tax</th></tr>
        <?php foreach ($items as $item) { ?>
            <tr>
                <td><?php echo e($item['brand_name'] . ' (' . $item['generic_name'] . ')'); ?></td>
                <td><?php echo e($item['batch_no']); ?></td>
                <td><?php echo $item['qty_sold']; ?></td>
                <td><?php echo money($item['unit_price']); ?></td>
                <td><?php echo money($item['unit_price'] * $item['qty_sold']); ?></td>
                <td><?php echo money($item['item_tax']); ?></td>
            </tr>
        <?php } ?>
    </table>

    <div class="totals">
        <div>Subtotal: <strong><?php echo money($subtotal); ?></strong></div>
        <div>Total tax: <strong><?php echo money($invoice['total_tax']); ?></strong></div>
        <div>Delivery charge: <strong><?php echo money($delivery_charge); ?></strong></div>
        <div class="grand">Grand total: <strong><?php echo money($grand_total); ?></strong></div>
    </div>
</section>

<div class="two-columns">
    <section class="box">
        <h2>Prescription</h2>
        <?php if ($prescription) { ?>
            <p><strong>Doctor:</strong> <?php echo e($prescription['doctor_name']); ?></p>
            <p><strong>Valid until:</strong> <?php echo e($prescription['valid_until']); ?></p>
        <?php } else { ?>
            <p class="muted">No prescription for this sale.</p>
        <?php } ?>
    </section>

    <section class="box">
        <h2>Delivery</h2>
        <?php if ($delivery) { ?>
            <p><strong>Address:</strong> <?php echo e($delivery['address']); ?></p>
            <?php if ($delivery['thana'] !== null) { ?>
                <p><strong>Area:</strong> Inside Dhaka, thana <?php echo e($delivery['thana']); ?></p>
            <?php } else { ?>
                <p><strong>Area:</strong> Outside Dhaka, <?php echo e($delivery['upazila'] . ', ' . $delivery['district']); ?></p>
            <?php } ?>
            <p><strong>Status:</strong> <?php echo e($delivery['delivery_status']); ?></p>
            <p><strong>Rider:</strong> <?php echo $delivery['rider_name'] ? e($delivery['rider_name'] . ' (' . $delivery['rider_phone'] . ')') : 'Not assigned yet'; ?></p>
            <a class="btn btn-small no-print" href="deliveries.php?edit=<?php echo $delivery['delivery_id']; ?>">Update delivery</a>
        <?php } else { ?>
            <p class="muted">The customer took the medicine from the shop.</p>
        <?php } ?>
    </section>
</div>

<p class="no-print">
    <button type="button" class="btn" onclick="window.print()">Print invoice</button>
    <a class="btn btn-grey" href="invoices.php">Back to invoices</a>
</p>

<?php require_once 'includes/footer.php'; ?>
