<?php
// =====================================================================
// prescriptions.php
// Tables used: Prescription, Invoice, Customer
// Prescriptions are saved on the New Sale page ("verifies" relationship,
// 1:1 with Invoice). This page lists them so staff can check them later.
// =====================================================================

require_once 'includes/auth.php';

$prescriptions = $conn->query(
    "SELECT pr.*, i.invoice_date, c.name AS customer_name,
            (pr.valid_until >= CURDATE()) AS still_valid
     FROM Prescription pr
     JOIN Invoice i       ON i.invoice_id = pr.invoice_id
     LEFT JOIN Customer c ON c.customer_id = i.customer_id
     ORDER BY i.invoice_date DESC"
);

$page_title = "Prescriptions";
require_once 'includes/header.php';
?>

<section class="box">
    <p class="muted">Prescriptions are added while making a sale of a medicine that needs one.</p>
    <table>
        <tr><th>ID</th><th>Doctor</th><th>Valid until</th><th>Customer</th><th>Invoice</th><th>Sale date</th></tr>
        <?php while ($row = $prescriptions->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $row['prescription_id']; ?></td>
                <td><?php echo e($row['doctor_name']); ?></td>
                <td>
                    <span class="badge <?php echo $row['still_valid'] ? 'badge-green' : 'badge-red'; ?>">
                        <?php echo e($row['valid_until']); ?>
                    </span>
                </td>
                <td><?php echo e($row['customer_name'] ?? 'Walk-in'); ?></td>
                <td><a href="invoice_view.php?id=<?php echo $row['invoice_id']; ?>">#<?php echo $row['invoice_id']; ?></a></td>
                <td><?php echo e($row['invoice_date']); ?></td>
            </tr>
        <?php } ?>
    </table>
</section>

<?php require_once 'includes/footer.php'; ?>
