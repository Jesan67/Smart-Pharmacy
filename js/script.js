// =====================================================================
// script.js
// Small JavaScript helpers. PHP does the real work (saving data);
// JavaScript only makes the pages easier to use in the browser.
// =====================================================================

// Ask "Are you sure?" before deleting. Used as: onsubmit="return confirmDelete();"
// If the user presses Cancel, it returns false and the form is not sent.
function confirmDelete() {
    return confirm("Are you sure you want to delete this?");
}

// Turn a number into money text, for example 12.5 -> "Tk 12.50"
function money(amount) {
    return "Tk " + amount.toFixed(2);
}


// =====================================================================
// NEW SALE PAGE
// Everything below runs only if the page has a form with id="sale-form".
// =====================================================================
const saleForm = document.getElementById("sale-form");

if (saleForm) {
    const itemsBody   = document.getElementById("items-body");
    const rowTemplate = document.getElementById("item-row-template");

    // ---- Add one empty medicine row (copied from the <template>) ----
    function addItemRow() {
        const newRow = rowTemplate.content.cloneNode(true);
        itemsBody.appendChild(newRow);
        updateTotals();
    }

    // ---- Recalculate everything shown on the page ----
    function updateTotals() {
        let subtotal = 0;
        let totalTax = 0;
        let needsPrescription = false;

        // Go through every medicine row
        document.querySelectorAll(".item-row").forEach(function (row) {
            const select = row.querySelector(".batch-select");
            const qtyBox = row.querySelector(".qty-input");
            const option = select.options[select.selectedIndex];   // the chosen batch
            const qty    = parseInt(qtyBox.value) || 0;

            let linePrice = 0;
            let lineTax   = 0;

            if (option && option.value !== "") {
                // Read the data-* attributes that PHP put on the <option>
                const price = parseFloat(option.dataset.price);
                const tax   = parseFloat(option.dataset.tax);
                const stock = parseInt(option.dataset.stock);

                linePrice = price * qty;
                lineTax   = linePrice * tax / 100;

                if (option.dataset.rx === "1") {
                    needsPrescription = true;
                }

                // Do not allow typing more than the stock
                qtyBox.max = stock;
                if (qty > stock) {
                    qtyBox.setCustomValidity("Only " + stock + " left in this batch");
                } else {
                    qtyBox.setCustomValidity("");
                }
            }

            row.querySelector(".line-price").textContent = money(linePrice);
            row.querySelector(".line-tax").textContent   = money(lineTax);
            subtotal += linePrice;
            totalTax += lineTax;
        });

        // Show the prescription box only when an Rx medicine is chosen,
        // and make its fields required then.
        document.getElementById("prescription-box").classList.toggle("hidden", !needsPrescription);
        document.getElementById("doctor_name").required = needsPrescription;
        document.getElementById("valid_until").required = needsPrescription;

        // Delivery charge depends on Inside / Outside Dhaka
        const wantDelivery = document.getElementById("want_delivery").checked;
        const area = saleForm.querySelector('input[name="area"]:checked');
        let deliveryCharge = 0;
        if (wantDelivery && area) {
            if (area.value === "inside") {
                deliveryCharge = parseFloat(saleForm.dataset.insideCharge);
            } else {
                deliveryCharge = parseFloat(saleForm.dataset.outsideCharge);
            }
        }

        // Write the totals on the page
        document.getElementById("subtotal").textContent        = money(subtotal);
        document.getElementById("total-tax").textContent       = money(totalTax);
        document.getElementById("delivery-charge").textContent = money(deliveryCharge);
        document.getElementById("grand-total").textContent     = money(subtotal + totalTax + deliveryCharge);
    }

    // ---- Show or hide the delivery fields ----
    function updateDeliveryFields() {
        const wantDelivery = document.getElementById("want_delivery").checked;
        const area = saleForm.querySelector('input[name="area"]:checked');

        document.getElementById("delivery-box").classList.toggle("hidden", !wantDelivery);
        document.getElementById("address").required = wantDelivery;

        // Disjoint: show ONLY the inside fields OR ONLY the outside fields
        const isInside  = wantDelivery && area && area.value === "inside";
        const isOutside = wantDelivery && area && area.value === "outside";
        document.getElementById("inside-fields").classList.toggle("hidden", !isInside);
        document.getElementById("outside-fields").classList.toggle("hidden", !isOutside);

        saleForm.querySelector('input[name="thana"]').required    = isInside;
        saleForm.querySelector('input[name="district"]').required = isOutside;
        saleForm.querySelector('input[name="upazila"]').required  = isOutside;
        saleForm.querySelectorAll('input[name="area"]').forEach(function (radio) {
            radio.required = wantDelivery;
        });

        updateTotals();
    }

    // ---- Connect the buttons and boxes to the functions above ----
    document.getElementById("add-row").addEventListener("click", addItemRow);

    // One listener on the table handles every row (even rows added later)
    itemsBody.addEventListener("input", updateTotals);
    itemsBody.addEventListener("change", updateTotals);
    itemsBody.addEventListener("click", function (event) {
        if (event.target.classList.contains("remove-row")) {
            event.target.closest("tr").remove();
            updateTotals();
        }
    });

    document.getElementById("want_delivery").addEventListener("change", updateDeliveryFields);
    saleForm.querySelectorAll('input[name="area"]').forEach(function (radio) {
        radio.addEventListener("change", updateDeliveryFields);
    });

    // Start the page with one empty row
    addItemRow();
}
