<?php
// =====================================================================
// new_sale.php
// The most important page. One sale touches many tables:
//   Invoice        - the sale itself (who sold, to whom, when, total tax)
//   Contains       - which batches were sold and how many (M:N Invoice-Batch)
//   Batch          - stock goes down
//   Prescription   - saved if a medicine needs a prescription ("verifies")
//   Delivery       - saved if the customer wants home delivery ("has_delivery")
//   Inside_Dhaka / Outside_Dhaka - the delivery area (disjoint specialization)
//   Customer       - gets loyalty points
// Everything is saved inside ONE transaction, so a sale is saved
// completely or not at all.
// =====================================================================

require_once 'includes/auth.php';
mark_expired_batches($conn);

// Delivery charges (Tk). Change them here if needed.
const INSIDE_DHAKA_CHARGE  = 60;
const OUTSIDE_DHAKA_CHARGE = 120;

// =====================================================================
// PART A: the "Complete sale" button was pressed
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---- A1. Read the form ----
    // An empty customer means a walk-in customer (customer_id = NULL).
    $customer_id = ($_POST['customer_id'] === '') ? null : (int)$_POST['customer_id'];
    $batch_list  = $_POST['batch'] ?? [];   // each value looks like "5|AZ-2404" (product_id|batch_no)
    $qty_list    = $_POST['qty'] ?? [];

    // Put the items in a "cart" array. If the same batch was chosen
    // twice, add the quantities together (Contains has one row per batch).
    $cart = [];
    for ($i = 0; $i < count($batch_list); $i++) {
        $key = $batch_list[$i];
        $qty = (int)$qty_list[$i];
        if ($key === '' || $qty <= 0) {
            continue;   // skip empty rows
        }
        $cart[$key] = ($cart[$key] ?? 0) + $qty;
    }

    if (count($cart) === 0) {
        set_message('error', 'Please add at least one medicine.');
        go_to('new_sale.php');
    }

    // ---- A2. Save everything in one transaction ----
    $conn->begin_transaction();
    try {
        $items      = [];      // checked items, ready to save
        $subtotal   = 0;       // price of all items without tax
        $total_tax  = 0;       // sum of item_tax
        $needs_prescription = false;

        // Check every item against the database (never trust the browser).
        foreach ($cart as $key => $qty) {
            list($product_id, $batch_no) = explode('|', $key, 2);
            $product_id = (int)$product_id;

            // FOR UPDATE locks this batch row until we finish,
            // so two cashiers cannot sell the same last pieces.
            $stmt = $conn->prepare(
                "SELECT b.qty_in_stock, b.status, p.brand_name, p.unit_price, p.tax_rate, p.is_rx_required
                 FROM Batch b
                 JOIN Product p ON p.product_id = b.product_id
                 WHERE b.product_id = ? AND b.batch_no = ?
                 FOR UPDATE"
            );
            $stmt->bind_param("is", $product_id, $batch_no);
            $stmt->execute();
            $batch = $stmt->get_result()->fetch_assoc();

            if (!$batch || $batch['status'] !== 'Available') {
                throw new Exception("Batch $batch_no is not available for sale.");
            }
            if ($qty > $batch['qty_in_stock']) {
                throw new Exception("Only {$batch['qty_in_stock']} left of {$batch['brand_name']} (batch $batch_no).");
            }

            // item_tax = price x quantity x tax rate / 100
            $line_price = $batch['unit_price'] * $qty;
            $item_tax   = round($line_price * $batch['tax_rate'] / 100, 2);

            $subtotal  += $line_price;
            $total_tax += $item_tax;
            if ($batch['is_rx_required']) {
                $needs_prescription = true;
            }

            $items[] = ['product_id' => $product_id, 'batch_no' => $batch_no, 'qty' => $qty, 'item_tax' => $item_tax];
        }

        // Prescription check: needed if any medicine has is_rx_required = 1.
        $doctor_name = trim($_POST['doctor_name'] ?? '');
        $valid_until = $_POST['valid_until'] ?? '';
        if ($needs_prescription && ($doctor_name === '' || $valid_until === '')) {
            throw new Exception("This sale has a prescription medicine. Please fill in the prescription.");
        }
        if ($doctor_name !== '' && $valid_until < date('Y-m-d')) {
            throw new Exception("The prescription is no longer valid (valid until $valid_until).");
        }

        // ---- Save the Invoice ("processes": the logged-in user, "places": the customer) ----
        $stmt = $conn->prepare("INSERT INTO Invoice (invoice_date, total_tax, user_id, customer_id)
                                VALUES (NOW(), ?, ?, ?)");
        $stmt->bind_param("dii", $total_tax, $current_user_id, $customer_id);
        $stmt->execute();
        $invoice_id = $conn->insert_id;   // the new invoice number

        // ---- Save each item in Contains and reduce the Batch stock ----
        foreach ($items as $item) {
            $stmt = $conn->prepare("INSERT INTO `Contains` (invoice_id, product_id, batch_no, qty_sold, item_tax)
                                    VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisid", $invoice_id, $item['product_id'], $item['batch_no'], $item['qty'], $item['item_tax']);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE Batch SET qty_in_stock = qty_in_stock - ?
                                    WHERE product_id = ? AND batch_no = ?");
            $stmt->bind_param("iis", $item['qty'], $item['product_id'], $item['batch_no']);
            $stmt->execute();

            // If the batch is now empty, mark it "Sold Out".
            $stmt = $conn->prepare("UPDATE Batch SET status = 'Sold Out'
                                    WHERE product_id = ? AND batch_no = ? AND qty_in_stock = 0");
            $stmt->bind_param("is", $item['product_id'], $item['batch_no']);
            $stmt->execute();
        }

        // ---- Save the Prescription (1:1 with Invoice) ----
        if ($doctor_name !== '') {
            $stmt = $conn->prepare("INSERT INTO Prescription (doctor_name, valid_until, invoice_id) VALUES (?, ?, ?)");
            $stmt->bind_param("ssi", $doctor_name, $valid_until, $invoice_id);
            $stmt->execute();
        }

        // ---- Save the Delivery, only if the customer wants it ----
        $delivery_charge = 0;
        if (isset($_POST['want_delivery'])) {
            $address = trim($_POST['address']);
            $area    = $_POST['area'] ?? '';   // "inside" or "outside"
            if ($address === '') {
                throw new Exception("Please write the delivery address.");
            }

            // Disjoint specialization: the delivery is EITHER inside OR outside Dhaka.
            if ($area === 'inside') {
                $delivery_charge = INSIDE_DHAKA_CHARGE;
                $thana = trim($_POST['thana']);
                if ($thana === '') {
                    throw new Exception("Please write the thana for an inside-Dhaka delivery.");
                }
            } elseif ($area === 'outside') {
                $delivery_charge = OUTSIDE_DHAKA_CHARGE;
                $district = trim($_POST['district']);
                $upazila  = trim($_POST['upazila']);
                if ($district === '' || $upazila === '') {
                    throw new Exception("Please write the district and upazila for an outside-Dhaka delivery.");
                }
            } else {
                throw new Exception("Please choose Inside Dhaka or Outside Dhaka.");
            }

            // Parent table first: Delivery (rider is assigned later on the Deliveries page).
            $stmt = $conn->prepare("INSERT INTO Delivery (address, delivery_charge, delivery_status, delivery_date, invoice_id, rider_id)
                                    VALUES (?, ?, 'Pending', NULL, ?, NULL)");
            $stmt->bind_param("sdi", $address, $delivery_charge, $invoice_id);
            $stmt->execute();
            $delivery_id = $conn->insert_id;

            // Then the child table, using the same delivery_id.
            if ($area === 'inside') {
                $stmt = $conn->prepare("INSERT INTO Inside_Dhaka (delivery_id, thana) VALUES (?, ?)");
                $stmt->bind_param("is", $delivery_id, $thana);
            } else {
                $stmt = $conn->prepare("INSERT INTO Outside_Dhaka (delivery_id, district, upazila) VALUES (?, ?, ?)");
                $stmt->bind_param("iss", $delivery_id, $district, $upazila);
            }
            $stmt->execute();
        }

        // ---- Loyalty points: 1 point for every Tk 100 of the grand total ----
        $grand_total = $subtotal + $total_tax + $delivery_charge;
        if ($customer_id !== null) {
            $new_points = (int)floor($grand_total / 100);
            $stmt = $conn->prepare("UPDATE Customer SET points = points + ? WHERE customer_id = ?");
            $stmt->bind_param("ii", $new_points, $customer_id);
            $stmt->execute();
        }

        // Everything worked: save it all for real.
        $conn->commit();
        set_message('success', "Sale saved. Invoice #$invoice_id, grand total " . money($grand_total) . ".");
        go_to("invoice_view.php?id=$invoice_id");

    } catch (Exception $error) {
        // Something went wrong: undo every change made in this sale.
        $conn->rollback();
        set_message('error', "Sale not saved: " . $error->getMessage());
        go_to('new_sale.php');
    }
}

// =====================================================================
// PART B: show the sale form
// =====================================================================

// Customers for the drop-down.
$customers = $conn->query("SELECT customer_id, name, phone FROM Customer ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Batches that can be sold: Available, not expired, stock above 0.
// Ordered by expiry date so the batch that expires first is sold first.
$batches = $conn->query(
    "SELECT b.product_id, b.batch_no, b.expiry_date, b.qty_in_stock,
            p.brand_name, p.generic_name, p.unit_price, p.tax_rate, p.is_rx_required
     FROM Batch b
     JOIN Product p ON p.product_id = b.product_id
     WHERE b.status = 'Available' AND b.qty_in_stock > 0 AND b.expiry_date >= CURDATE()
     ORDER BY p.brand_name, b.expiry_date"
)->fetch_all(MYSQLI_ASSOC);

$page_title = "New Sale";
require_once 'includes/header.php';
?>

<!-- One item row. JavaScript copies this template when you press "+ Add another medicine". -->
<template id="item-row-template">
    <tr class="item-row">
        <td>
            <select name="batch[]" class="batch-select" required>
                <option value="">-- Choose medicine and batch --</option>
                <?php foreach ($batches as $b) { ?>
                    <!-- data-* attributes give JavaScript the price, tax, rx and stock -->
                    <option value="<?php echo $b['product_id'] . '|' . e($b['batch_no']); ?>"
                            data-price="<?php echo $b['unit_price']; ?>"
                            data-tax="<?php echo $b['tax_rate']; ?>"
                            data-rx="<?php echo $b['is_rx_required']; ?>"
                            data-stock="<?php echo $b['qty_in_stock']; ?>">
                        <?php echo e($b['brand_name'] . ' (' . $b['generic_name'] . ') - batch ' . $b['batch_no']
                                     . ', exp ' . $b['expiry_date'] . ', ' . $b['qty_in_stock'] . ' left'
                                     . ($b['is_rx_required'] ? ' - Rx' : '')); ?>
                    </option>
                <?php } ?>
            </select>
        </td>
        <td><input type="number" name="qty[]" class="qty-input" min="1" value="1" required></td>
        <td class="line-price">Tk 0.00</td>
        <td class="line-tax">Tk 0.00</td>
        <td><button type="button" class="btn btn-small btn-red remove-row">&times;</button></td>
    </tr>
</template>

<form method="post" id="sale-form"
      data-inside-charge="<?php echo INSIDE_DHAKA_CHARGE; ?>"
      data-outside-charge="<?php echo OUTSIDE_DHAKA_CHARGE; ?>">

    <!-- Step 1: customer -->
    <section class="box">
        <h2>1. Customer</h2>
        <label>Customer
            <select name="customer_id">
                <option value="">Walk-in customer (not saved)</option>
                <?php foreach ($customers as $c) { ?>
                    <option value="<?php echo $c['customer_id']; ?>"><?php echo e($c['name'] . ' - ' . $c['phone']); ?></option>
                <?php } ?>
            </select>
        </label>
        <p class="muted">New customer? Add them on the <a href="customers.php">Customers</a> page first.</p>
    </section>

    <!-- Step 2: medicines -->
    <section class="box">
        <h2>2. Medicines</h2>
        <table id="items-table">
            <thead>
                <tr><th>Medicine and batch</th><th style="width:110px">Qty</th><th>Price</th><th>Tax</th><th></th></tr>
            </thead>
            <tbody id="items-body"></tbody>
        </table>
        <button type="button" class="btn btn-grey" id="add-row">+ Add another medicine</button>
    </section>

    <!-- Step 3: prescription. JavaScript shows it when an Rx medicine is chosen. -->
    <section class="box hidden" id="prescription-box">
        <h2>3. Prescription <span class="badge badge-orange">Needed for Rx medicine</span></h2>
        <div class="form-grid">
            <label>Doctor name
                <input type="text" name="doctor_name" id="doctor_name">
            </label>
            <label>Valid until
                <input type="date" name="valid_until" id="valid_until">
            </label>
        </div>
    </section>

    <!-- Step 4: optional home delivery -->
    <section class="box">
        <h2>4. Home delivery (optional)</h2>
        <label class="checkbox">
            <input type="checkbox" name="want_delivery" id="want_delivery">
            The customer wants home delivery
        </label>

        <div id="delivery-box" class="hidden">
            <label>Address
                <input type="text" name="address" id="address">
            </label>

            <p><strong>Where is the address?</strong></p>
            <label class="checkbox"><input type="radio" name="area" value="inside"> Inside Dhaka (Tk <?php echo INSIDE_DHAKA_CHARGE; ?>)</label>
            <label class="checkbox"><input type="radio" name="area" value="outside"> Outside Dhaka (Tk <?php echo OUTSIDE_DHAKA_CHARGE; ?>)</label>

            <div id="inside-fields" class="hidden form-grid">
                <label>Thana <input type="text" name="thana"></label>
            </div>
            <div id="outside-fields" class="hidden form-grid">
                <label>District <input type="text" name="district"></label>
                <label>Upazila <input type="text" name="upazila"></label>
            </div>
        </div>
    </section>

    <!-- Step 5: totals (calculated live by JavaScript, and again by PHP when saving) -->
    <section class="box totals">
        <div>Subtotal: <strong id="subtotal">Tk 0.00</strong></div>
        <div>Total tax: <strong id="total-tax">Tk 0.00</strong></div>
        <div>Delivery charge: <strong id="delivery-charge">Tk 0.00</strong></div>
        <div class="grand">Grand total: <strong id="grand-total">Tk 0.00</strong></div>
        <button type="submit" class="btn">Complete sale</button>
    </section>
</form>

<?php require_once 'includes/footer.php'; ?>
