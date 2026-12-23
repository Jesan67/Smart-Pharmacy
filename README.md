# Smart Pharmacy Management System (CSE370)

A website for a medicine shop, built from our ER diagram and schema diagram.
It uses **HTML, CSS, JavaScript, PHP and MySQL**. No frameworks.

---

## 1. How to run it on XAMPP

1. Install XAMPP and open the **XAMPP Control Panel**. Press **Start** for **Apache** and **MySQL**.
2. Copy the whole `cse370-smart-pharmacy` folder into the `htdocs` folder:
   - Windows: `C:\xampp\htdocs\cse370-smart-pharmacy`
   - Mac: `/Applications/XAMPP/htdocs/cse370-smart-pharmacy`
3. Open **http://localhost/phpmyadmin** in your browser.
   Click **Import** at the top, choose `database/smart_pharmacy.sql`, then press **Go** (Import) at the bottom.
   This creates the `smart_pharmacy` database with all 16 tables and sample data.
4. Open **http://localhost/cse370-smart-pharmacy/** in your browser.
5. Pick a user and press **Log in**:
   - **Rahim Ahmed (Admin)**: can open every page, including Users.
   - **Karim Hossain (Pharmacist)**: everything except Users.
   - **Nusrat Jahan (Cashier)**: everything except Users and Expired Batches.

To start again with fresh sample data, import `smart_pharmacy.sql` again (it deletes and recreates the database).

If your MySQL root user has a password, write it in `includes/db.php` (`$db_password`).

---

## 2. Which file does what

| File | What it does |
|---|---|
| `database/smart_pharmacy.sql` | Creates the database, all 16 tables with primary and foreign keys, and sample data |
| `includes/db.php` | Connects PHP to MySQL. Every page uses the `$conn` variable from here |
| `includes/functions.php` | Small helpers: `e()` (safe printing), `money()`, success/error messages, `go_to()`, `mark_expired_batches()` |
| `includes/auth.php` | Sends a visitor to the login page if not logged in. `allow_roles()` blocks pages by role |
| `includes/header.php` | Top of every page: the left menu and the top bar |
| `includes/footer.php` | Bottom of every page: loads `js/script.js` |
| `css/style.css` | All the design (colours, tables, buttons, forms) in one file |
| `js/script.js` | "Are you sure?" before deleting, and the live totals on the New Sale page |
| `login.php`, `logout.php` | Log in (choose your user) and log out |
| `index.php` | Dashboard |
| `products.php`, `batches.php`, `expired.php`, `substitutes.php` | Stock pages |
| `customers.php`, `suppliers.php`, `supplies.php`, `riders.php`, `users.php` | People pages |
| `new_sale.php`, `invoices.php`, `invoice_view.php`, `prescriptions.php`, `deliveries.php` | Sales pages |

---

## 3. Schema table → page

| Table | Where it is used |
|---|---|
| User | `users.php` (CRUD), `login.php`, and `Invoice.user_id` on every sale |
| Customer | `customers.php` (CRUD), chosen on `new_sale.php`, points added after a sale |
| Supplier, Supplier_Phone | `suppliers.php` (a supplier can have many phones: multi-valued attribute) |
| Supplies | `supplies.php` (M:N Supplier–Product with `wholesale_price`) |
| Product | `products.php` (CRUD + derived `total_stock`) |
| Batch | `batches.php` (weak entity, key = product_id + batch_no) |
| Substitutes | `substitutes.php` (recursive M:N Product–Product) |
| Removes_Expired | `expired.php` (M:N User–Batch with `removal_date`) |
| Invoice, Contains | `new_sale.php` creates them, `invoices.php` and `invoice_view.php` show them |
| Prescription | `new_sale.php` saves it (1:1 with Invoice), `prescriptions.php` lists it |
| Delivery, Inside_Dhaka, Outside_Dhaka | `new_sale.php` saves them (disjoint specialization), `deliveries.php` updates them |
| Rider | `riders.php` (CRUD), assigned on `deliveries.php` |

---

## 4. What each page does (for the viva)

**Login (`login.php`).** Our User table has no password column, so to keep the schema exactly as designed, the user picks their name from a list. PHP finds that user with a prepared statement and saves `user_id`, name and `role` in the session. Every other page includes `auth.php`, which sends you back here if the session is empty. `allow_roles()` uses the role to block pages: only Admin opens Users, and only Admin or Pharmacist opens Expired Batches.

**Dashboard (`index.php`).** Shows counts with `COUNT(*)`: products, customers, today's sales and unfinished deliveries. Today's sales amount joins Invoice, Contains and Product and adds `qty_sold × unit_price + item_tax`. "Low stock" uses `LEFT JOIN Batch`, `SUM`, `GROUP BY` and `HAVING total_stock < 50`. "Expiring soon" lists Available batches whose `expiry_date` is within 30 days.

**Products (`products.php`).** Full CRUD on Product. One form is used for both Add and Edit (the hidden `action` field says which). `total_stock` is a derived attribute, so it is not stored. It is calculated with `LEFT JOIN Batch ... SUM(qty_in_stock) ... GROUP BY product_id`, counting only Available batches. Deleting a product that was sold fails because of the foreign key from Contains to Batch, and we catch that error with try/catch and show a friendly message. There is also a search box using `LIKE`.

**Batches (`batches.php`).** Batch is a weak entity of Product (identifying relationship has_batch), so it has no id of its own. Its key is `(product_id, batch_no)`, and every edit or delete sends both. Adding the same batch number twice for one product is stopped by the primary key. Status can be Available, Sold Out, Expired or Removed. `mark_expired_batches()` runs on many pages and changes Available batches past their expiry date to Expired.

**Expired Batches (`expired.php`).** Implements the removes_expired relationship between User and Batch. It lists Expired batches still on the shelf. Pressing Remove runs a transaction with two steps: insert a row into Removes_Expired (who removed it and today's date), then set the batch's stock to 0 and status to Removed. If one step fails, `rollback()` undoes both. The page also shows the removal history by joining Removes_Expired with User and Product.

**Substitutes (`substitutes.php`).** Substitutes is a recursive relationship: both columns point to Product. To show names, the query joins Product twice with two aliases (`b` for the asked-for medicine and `g` for the replacement). The "Find a substitute" box shows replacements for one medicine with their current stock, which helps when a medicine is out of stock. A product cannot be its own substitute.

**Customers (`customers.php`).** CRUD on Customer. The list also shows how many invoices each customer placed (`LEFT JOIN Invoice` + `COUNT`). Deleting a customer keeps their old invoices: `Invoice.customer_id` becomes NULL because of `ON DELETE SET NULL`.

**Suppliers (`suppliers.php`).** Supplier with its multi-valued attribute phones. Phones live in Supplier_Phone, one row per number, key `(supplier_id, phone)`. You can add a supplier with a first phone, add more phones, and remove a phone with its × button. PHP groups the phones into an array by `supplier_id` to print them next to each supplier. Deleting a supplier also deletes its phones and Supplies rows (`ON DELETE CASCADE`).

**Supplies (`supplies.php`).** The M:N relationship between Supplier and Product, with its own attribute `wholesale_price`. Saving uses `INSERT ... ON DUPLICATE KEY UPDATE`, so if the supplier–product pair already exists only the price changes. The list also shows profit per unit (selling price − wholesale price).

**Riders (`riders.php`).** CRUD on Rider, with the number of deliveries each rider has (delivers relationship, `LEFT JOIN Delivery` + `COUNT`). Deleting a rider keeps the deliveries, with `rider_id` set to NULL.

**Users (`users.php`, Admin only).** CRUD on User with role Admin, Pharmacist or Cashier, and how many invoices each user processed. A user who processed invoices cannot be deleted (foreign key), and you cannot delete yourself.

**New Sale (`new_sale.php`).** The main page. You pick a customer (or walk-in), add medicine rows (each row is one batch and a quantity), and optionally add home delivery. JavaScript shows live totals, opens the prescription section when a medicine has `is_rx_required = 1`, and shows the Inside Dhaka fields (thana) or the Outside Dhaka fields (district, upazila), never both. When you press Complete sale, PHP checks everything again and saves it in **one transaction**: it locks each batch with `SELECT ... FOR UPDATE`, checks stock and status, calculates `item_tax = price × qty × tax_rate / 100`, inserts the Invoice (user_id = logged-in user, customer_id = chosen customer), inserts each row into Contains, reduces Batch stock (status becomes Sold Out at 0), inserts the Prescription if given (required for Rx medicines), inserts Delivery and then Inside_Dhaka or Outside_Dhaka, and gives the customer 1 point per Tk 100. If anything fails, `rollback()` undoes it all.

**Invoices (`invoices.php`).** Lists every sale with customer, staff, tax and grand total, and can filter by date. `grand_total` is derived: items price (sub-query on Contains × Product) + `total_tax` + delivery charge. It uses `JOIN User` (processes, every invoice has one), and `LEFT JOIN` Customer, Delivery and Prescription because those may be missing.

**Invoice details (`invoice_view.php`).** One invoice with its items, prescription and delivery. The delivery query LEFT JOINs both Inside_Dhaka and Outside_Dhaka; because the specialization is disjoint, only one of them has a row, and the page shows the area from that one. It has a Print button, and CSS hides the menu when printing.

**Deliveries (`deliveries.php`).** Deliveries are created during a sale. Here staff assign a rider (delivers relationship) and change the status from Pending to On the way to Delivered. If it is marked Delivered with no date, today's date is saved. You can filter by status.

**Prescriptions (`prescriptions.php`).** Lists all prescriptions (verifies relationship, 1:1 with Invoice) with doctor, valid-until date (green if still valid, red if not), customer and a link to the invoice.

---

## 5. Things the faculty may ask

- **Why prepared statements (`prepare`, `bind_param`)?** The user's input is sent separately from the SQL, so nobody can break our SQL by typing quotes (SQL injection). In `bind_param("ssdi", ...)` each letter is the type of one value: `s` = string, `i` = integer, `d` = decimal number.
- **Why `e()` when printing?** It turns `<` and `>` into safe text, so data from the database cannot run as HTML or JavaScript (XSS).
- **Why a transaction in New Sale?** A sale writes to up to 7 tables. A transaction makes it "all or nothing".
- **Why redirect after every form (`go_to`)?** So pressing Refresh does not submit the form again (Post/Redirect/Get).
- **Derived attributes:** `total_stock` and `grand_total` are not columns. They are calculated in SQL or PHP when needed.
- **Weak entity:** Batch is identified by its owner Product plus `batch_no`.
- **Disjoint specialization:** a Delivery is in Inside_Dhaka or in Outside_Dhaka, never both. The PK of each sub-table is also an FK to Delivery.
- **Why backticks around `User` and `Contains`?** They are also MySQL keywords, so backticks make sure MySQL reads them as table names.

---

## 6. Choices we made where the diagrams leave room

- **Login:** User has no password column, so login is "choose your name". To add passwords later, add a `password` column, save it with `password_hash()` and check it with `password_verify()` in `login.php`.
- **Walk-in customers:** `Invoice.customer_id` can be NULL. `Invoice.user_id` cannot, because processes has total participation.
- **Delivery:** optional for an invoice; `invoice_id` is UNIQUE (1:1). The rider can be empty until assigned. Charges are Tk 60 inside Dhaka and Tk 120 outside (change them at the top of `new_sale.php`).
- **Prescription:** required only when the sale has a medicine with `is_rx_required = 1`; `invoice_id` is UNIQUE (1:1).
- **Substitutes:** `brand_product_id` is the medicine the customer asked for, `generic_product_id` is the one we can give instead.
- **Tax:** `tax_rate` is a percent (5.00 = 5%).
- **grand_total** uses the product's current `unit_price`, because Contains does not store the price at the time of sale. If a price changes later, old invoice totals change too.
- **Invoices are not deleted** from the website, because sales records should be kept.

---

## 7. A quick demo for the viva

1. Log in as **Nusrat Jahan (Cashier)**, open **New Sale**.
2. Choose **Sadia Islam**, add **Azithrocin 500** × 2 and **Napa 500** × 10. The prescription section opens because Azithrocin needs one.
3. Fill doctor name and a future date, tick **home delivery**, choose **Outside Dhaka**, fill district and upazila. Watch the grand total update.
4. Press **Complete sale**. The invoice page opens. Check **Batches**: stock went down. Check **Customers**: Sadia got points.
5. Log in as **Karim Hossain (Pharmacist)**, open **Deliveries**, assign a rider and mark it Delivered.
6. Open **Expired Batches**: Napa batch NP-2312 is already expired in the sample data. Press **Remove**, and the removal appears in the history with Karim's name.
