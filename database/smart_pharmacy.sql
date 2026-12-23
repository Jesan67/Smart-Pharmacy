-- =====================================================================
--  Smart Pharmacy Management System  (CSE370 project)
--  This file creates all 16 tables from our schema diagram and adds
--  some sample data so the website has something to show.
--
--  How to use (works on XAMPP and on online hosts like InfinityFree):
--    1. In phpMyAdmin, create an empty database
--       (on XAMPP name it smart_pharmacy).
--    2. Click that database on the left, then Import -> choose this file -> Go.
--  You can import it again any time: it deletes the old tables first,
--  so you get a fresh copy with the sample data.
--
--  There is no CREATE DATABASE or USE line on purpose: online hosts
--  give you a database with their own name and do not allow creating one.
-- =====================================================================

-- Delete old tables first (only if they exist).
-- FOREIGN_KEY_CHECKS = 0 lets us drop them in any order.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS Outside_Dhaka, Inside_Dhaka, Delivery, Prescription,
                     Removes_Expired, `Contains`, Invoice, Rider, Substitutes,
                     Batch, Supplies, Product, Supplier_Phone, Supplier,
                     Customer, `User`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. User  (staff who use the system: Admin, Pharmacist, Cashier)
--    `User` is written inside backticks because USER is also a
--    MySQL word. Backticks tell MySQL "this is a table name".
-- ---------------------------------------------------------------------
CREATE TABLE `User` (
    user_id     INT AUTO_INCREMENT PRIMARY KEY,
    first_name  VARCHAR(50) NOT NULL,   -- part of composite attribute "name"
    last_name   VARCHAR(50) NOT NULL,   -- part of composite attribute "name"
    role        VARCHAR(20) NOT NULL    -- Admin / Pharmacist / Cashier
);

-- ---------------------------------------------------------------------
-- 2. Customer  (people who buy medicine)
-- ---------------------------------------------------------------------
CREATE TABLE Customer (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    phone       VARCHAR(20),
    points      INT NOT NULL DEFAULT 0  -- loyalty points
);

-- ---------------------------------------------------------------------
-- 3. Supplier  and  4. Supplier_Phone
--    "phones" is a MULTI-VALUED attribute in the ER diagram,
--    so it gets its own table. Key = (supplier_id, phone).
-- ---------------------------------------------------------------------
CREATE TABLE Supplier (
    supplier_id   INT AUTO_INCREMENT PRIMARY KEY,
    supplier_name VARCHAR(100) NOT NULL
);

CREATE TABLE Supplier_Phone (
    supplier_id INT NOT NULL,
    phone       VARCHAR(20) NOT NULL,
    PRIMARY KEY (supplier_id, phone),
    FOREIGN KEY (supplier_id) REFERENCES Supplier(supplier_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 5. Product  (one medicine, for example "Napa 500")
--    total_stock is a DERIVED attribute, so it is NOT stored here.
--    We calculate it with SUM(qty_in_stock) from the Batch table.
-- ---------------------------------------------------------------------
CREATE TABLE Product (
    product_id     INT AUTO_INCREMENT PRIMARY KEY,
    brand_name     VARCHAR(100) NOT NULL,
    generic_name   VARCHAR(100) NOT NULL,
    unit_price     DECIMAL(10,2) NOT NULL,       -- selling price of 1 unit
    tax_rate       DECIMAL(5,2) NOT NULL DEFAULT 0, -- in percent, e.g. 5.00 = 5%
    is_rx_required TINYINT(1) NOT NULL DEFAULT 0 -- 1 = needs a prescription
);

-- ---------------------------------------------------------------------
-- 6. Supplies  (M:N relationship Supplier <-> Product)
--    wholesale_price is the attribute of the relationship.
-- ---------------------------------------------------------------------
CREATE TABLE Supplies (
    supplier_id     INT NOT NULL,
    product_id      INT NOT NULL,
    wholesale_price DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (supplier_id, product_id),
    FOREIGN KEY (supplier_id) REFERENCES Supplier(supplier_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id)  REFERENCES Product(product_id)  ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 7. Batch  (WEAK ENTITY of Product, identifying relationship has_batch)
--    batch_no is only a partial key, so the primary key is
--    (product_id, batch_no).
-- ---------------------------------------------------------------------
CREATE TABLE Batch (
    product_id   INT NOT NULL,
    batch_no     VARCHAR(30) NOT NULL,
    expiry_date  DATE NOT NULL,
    qty_in_stock INT NOT NULL DEFAULT 0,
    status       VARCHAR(20) NOT NULL DEFAULT 'Available', -- Available / Sold Out / Expired / Removed
    PRIMARY KEY (product_id, batch_no),
    FOREIGN KEY (product_id) REFERENCES Product(product_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 8. Substitutes  (recursive M:N relationship Product <-> Product)
--    brand_product_id  = the medicine the customer asked for
--    generic_product_id = a medicine that can replace it
-- ---------------------------------------------------------------------
CREATE TABLE Substitutes (
    brand_product_id   INT NOT NULL,
    generic_product_id INT NOT NULL,
    PRIMARY KEY (brand_product_id, generic_product_id),
    FOREIGN KEY (brand_product_id)   REFERENCES Product(product_id) ON DELETE CASCADE,
    FOREIGN KEY (generic_product_id) REFERENCES Product(product_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 9. Rider  (delivery man)
-- ---------------------------------------------------------------------
CREATE TABLE Rider (
    rider_id   INT AUTO_INCREMENT PRIMARY KEY,
    rider_name VARCHAR(100) NOT NULL,
    phone      VARCHAR(20),
    vehicle_no VARCHAR(30)
);

-- ---------------------------------------------------------------------
-- 10. Invoice  (one sale)
--     user_id     -> "processes" (1:N, every invoice MUST have a user,
--                    total participation, so NOT NULL)
--     customer_id -> "places" (1:N, NULL means a walk-in customer)
--     grand_total is DERIVED, so it is calculated, not stored.
-- ---------------------------------------------------------------------
CREATE TABLE Invoice (
    invoice_id   INT AUTO_INCREMENT PRIMARY KEY,
    invoice_date DATETIME NOT NULL,
    total_tax    DECIMAL(10,2) NOT NULL DEFAULT 0,
    user_id      INT NOT NULL,
    customer_id  INT NULL,
    FOREIGN KEY (user_id)     REFERENCES `User`(user_id),
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id) ON DELETE SET NULL
);

-- ---------------------------------------------------------------------
-- 11. Contains  (M:N relationship Invoice <-> Batch)
--     Which batch was sold in which invoice, and how many.
-- ---------------------------------------------------------------------
CREATE TABLE `Contains` (
    invoice_id INT NOT NULL,
    product_id INT NOT NULL,
    batch_no   VARCHAR(30) NOT NULL,
    qty_sold   INT NOT NULL,
    item_tax   DECIMAL(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (invoice_id, product_id, batch_no),
    FOREIGN KEY (invoice_id) REFERENCES Invoice(invoice_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id, batch_no) REFERENCES Batch(product_id, batch_no)
);

-- ---------------------------------------------------------------------
-- 12. Removes_Expired  (M:N relationship User <-> Batch)
--     Records which user removed which expired batch, and when.
-- ---------------------------------------------------------------------
CREATE TABLE Removes_Expired (
    user_id      INT NOT NULL,
    product_id   INT NOT NULL,
    batch_no     VARCHAR(30) NOT NULL,
    removal_date DATE NOT NULL,
    PRIMARY KEY (user_id, product_id, batch_no),
    FOREIGN KEY (user_id) REFERENCES `User`(user_id),
    FOREIGN KEY (product_id, batch_no) REFERENCES Batch(product_id, batch_no) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 13. Prescription  ("verifies", 1:1 with Invoice)
--     invoice_id is UNIQUE, so one invoice has at most one prescription.
-- ---------------------------------------------------------------------
CREATE TABLE Prescription (
    prescription_id INT AUTO_INCREMENT PRIMARY KEY,
    doctor_name     VARCHAR(100) NOT NULL,
    valid_until     DATE NOT NULL,
    invoice_id      INT NOT NULL UNIQUE,
    FOREIGN KEY (invoice_id) REFERENCES Invoice(invoice_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 14. Delivery  ("has_delivery" 1:1 with Invoice, "delivers" N:1 with Rider)
--     Delivery is optional for an invoice, but every delivery must
--     belong to one invoice (NOT NULL + UNIQUE).
--     rider_id can be NULL until a rider is assigned.
-- ---------------------------------------------------------------------
CREATE TABLE Delivery (
    delivery_id     INT AUTO_INCREMENT PRIMARY KEY,
    address         VARCHAR(255) NOT NULL,
    delivery_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
    delivery_status VARCHAR(20) NOT NULL DEFAULT 'Pending', -- Pending / On the way / Delivered
    delivery_date   DATE NULL,
    invoice_id      INT NOT NULL UNIQUE,
    rider_id        INT NULL,
    FOREIGN KEY (invoice_id) REFERENCES Invoice(invoice_id) ON DELETE CASCADE,
    FOREIGN KEY (rider_id)   REFERENCES Rider(rider_id) ON DELETE SET NULL
);

-- ---------------------------------------------------------------------
-- 15. Inside_Dhaka  and  16. Outside_Dhaka
--     Disjoint, total specialization of Delivery: every delivery is
--     EITHER inside Dhaka OR outside Dhaka (never both).
--     Their primary key is also a foreign key to Delivery.
-- ---------------------------------------------------------------------
CREATE TABLE Inside_Dhaka (
    delivery_id INT PRIMARY KEY,
    thana       VARCHAR(50) NOT NULL,
    FOREIGN KEY (delivery_id) REFERENCES Delivery(delivery_id) ON DELETE CASCADE
);

CREATE TABLE Outside_Dhaka (
    delivery_id INT PRIMARY KEY,
    district    VARCHAR(50) NOT NULL,
    upazila     VARCHAR(50) NOT NULL,
    FOREIGN KEY (delivery_id) REFERENCES Delivery(delivery_id) ON DELETE CASCADE
);


-- =====================================================================
--  SAMPLE DATA
-- =====================================================================

INSERT INTO `User` (first_name, last_name, role) VALUES
('Rahim',  'Ahmed',   'Admin'),
('Karim',  'Hossain', 'Pharmacist'),
('Nusrat', 'Jahan',   'Cashier');

INSERT INTO Customer (name, phone, points) VALUES
('Fahim Rahman',   '01711000001', 12),
('Sadia Islam',    '01811000002', 5),
('Tanvir Hasan',   '01911000003', 0);

INSERT INTO Supplier (supplier_name) VALUES
('Beximco Pharma Ltd'),
('Square Pharmaceuticals'),
('Incepta Pharmaceuticals');

INSERT INTO Supplier_Phone (supplier_id, phone) VALUES
(1, '01700111222'), (1, '02-9876543'),
(2, '01800333444'),
(3, '01900555666');

INSERT INTO Product (brand_name, generic_name, unit_price, tax_rate, is_rx_required) VALUES
('Napa 500',        'Paracetamol',  1.20, 5.00, 0),  -- 1
('Ace 500',         'Paracetamol',  1.10, 5.00, 0),  -- 2
('Seclo 20',        'Omeprazole',   6.00, 5.00, 0),  -- 3
('Losectil 20',     'Omeprazole',   5.50, 5.00, 0),  -- 4
('Azithrocin 500',  'Azithromycin', 40.00, 7.50, 1), -- 5
('Zimax 500',       'Azithromycin', 38.00, 7.50, 1), -- 6
('Fexo 120',        'Fexofenadine', 9.00, 5.00, 0),  -- 7
('Monas 10',        'Montelukast',  16.00, 7.50, 1); -- 8

INSERT INTO Supplies (supplier_id, product_id, wholesale_price) VALUES
(1, 1, 0.90), (1, 5, 32.00), (1, 3, 4.80),
(2, 2, 0.85), (2, 6, 30.00), (2, 7, 7.20),
(3, 4, 4.30), (3, 8, 12.50), (3, 1, 0.95);

-- Dates use CURDATE() so the sample data always looks "fresh"
-- (one batch already expired, one expiring soon, the rest are fine).
INSERT INTO Batch (product_id, batch_no, expiry_date, qty_in_stock, status) VALUES
(1, 'NP-2401', DATE_ADD(CURDATE(), INTERVAL 300 DAY), 500, 'Available'),
(1, 'NP-2312', DATE_SUB(CURDATE(), INTERVAL 10 DAY),   40, 'Available'), -- already expired
(2, 'AC-2405', DATE_ADD(CURDATE(), INTERVAL 250 DAY), 300, 'Available'),
(3, 'SC-2402', DATE_ADD(CURDATE(), INTERVAL 20 DAY),   60, 'Available'), -- expiring soon
(4, 'LS-2403', DATE_ADD(CURDATE(), INTERVAL 400 DAY), 150, 'Available'),
(5, 'AZ-2404', DATE_ADD(CURDATE(), INTERVAL 200 DAY),  30, 'Available'),
(6, 'ZM-2406', DATE_ADD(CURDATE(), INTERVAL 350 DAY),  25, 'Available'),
(7, 'FX-2407', DATE_ADD(CURDATE(), INTERVAL 180 DAY),  80, 'Available'),
(8, 'MN-2408', DATE_ADD(CURDATE(), INTERVAL 220 DAY),  20, 'Available');

INSERT INTO Substitutes (brand_product_id, generic_product_id) VALUES
(1, 2), (2, 1),   -- Napa  <-> Ace       (Paracetamol)
(3, 4), (4, 3),   -- Seclo <-> Losectil  (Omeprazole)
(5, 6), (6, 5);   -- Azithrocin <-> Zimax (Azithromycin)

INSERT INTO Rider (rider_name, phone, vehicle_no) VALUES
('Jamal Uddin', '01555000111', 'DHAKA-METRO-HA-12-3456'),
('Rubel Mia',   '01666000222', 'DHAKA-METRO-LA-45-6789');

-- Invoice 1: walk-in style sale by the cashier to Fahim, no delivery
INSERT INTO Invoice (invoice_date, total_tax, user_id, customer_id) VALUES
(DATE_SUB(NOW(), INTERVAL 2 DAY), 0.60, 3, 1);
INSERT INTO `Contains` (invoice_id, product_id, batch_no, qty_sold, item_tax) VALUES
(1, 1, 'NP-2401', 10, 0.60);

-- Invoice 2: Sadia buys an antibiotic (needs prescription) with home delivery inside Dhaka
INSERT INTO Invoice (invoice_date, total_tax, user_id, customer_id) VALUES
(DATE_SUB(NOW(), INTERVAL 1 DAY), 18.00, 2, 2);
INSERT INTO `Contains` (invoice_id, product_id, batch_no, qty_sold, item_tax) VALUES
(2, 5, 'AZ-2404', 6, 18.00);
INSERT INTO Prescription (doctor_name, valid_until, invoice_id) VALUES
('Dr. Ayesha Siddiqua', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 2);
INSERT INTO Delivery (address, delivery_charge, delivery_status, delivery_date, invoice_id, rider_id) VALUES
('House 12, Road 5, Mohammadpur', 60.00, 'Delivered', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 2, 1);
INSERT INTO Inside_Dhaka (delivery_id, thana) VALUES (1, 'Mohammadpur');

-- Invoice 3: Tanvir orders from outside Dhaka, delivery still pending
INSERT INTO Invoice (invoice_date, total_tax, user_id, customer_id) VALUES
(NOW(), 0.90, 3, 3);
INSERT INTO `Contains` (invoice_id, product_id, batch_no, qty_sold, item_tax) VALUES
(3, 7, 'FX-2407', 2, 0.90);
INSERT INTO Delivery (address, delivery_charge, delivery_status, delivery_date, invoice_id, rider_id) VALUES
('Bazar Road, Kaliakair', 120.00, 'Pending', NULL, 3, NULL);
INSERT INTO Outside_Dhaka (delivery_id, district, upazila) VALUES (2, 'Gazipur', 'Kaliakair');
