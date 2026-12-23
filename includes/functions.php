<?php
// =====================================================================
// functions.php
// Small helper functions used by many pages.
// =====================================================================

// Start the session once. A session remembers the logged-in user
// while they move from page to page.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// e() = "escape". Use it every time we print data from the database
// on the page. It stops HTML/JavaScript inside the data from running
// (this protects us from XSS attacks).
function e($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// Show money with 2 decimal places, for example 12.5 -> "Tk 12.50".
function money($amount)
{
    return "Tk " . number_format((float)$amount, 2);
}

// Save a one-time message (success or error) to show on the next page.
function set_message($type, $text)
{
    $_SESSION['message'] = ['type' => $type, 'text' => $text];
}

// Print the saved message (if any) and then delete it.
function show_message()
{
    if (isset($_SESSION['message'])) {
        $type = $_SESSION['message']['type'];   // "success" or "error"
        $text = $_SESSION['message']['text'];
        echo '<div class="message ' . e($type) . '">' . e($text) . '</div>';
        unset($_SESSION['message']);
    }
}

// Go to another page and stop running this one.
function go_to($page)
{
    header("Location: " . $page);
    exit;
}

// Table used: Batch.
// Any "Available" batch whose expiry_date has passed becomes "Expired".
// We call this before showing stock, so the status is always up to date.
function mark_expired_batches($conn)
{
    $conn->query("UPDATE Batch
                  SET status = 'Expired'
                  WHERE status = 'Available' AND expiry_date < CURDATE()");
}
