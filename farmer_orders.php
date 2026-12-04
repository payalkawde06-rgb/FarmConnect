
<?php
session_start();
include "db.php";

if (!isset($_SESSION["farmer_id"])) {
    header("Location: login.php");
    exit();
}

$farmer_id = (int)$_SESSION["farmer_id"];
$message = "";
$message_type = "success";

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Process order actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $order_id = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } elseif (!$order_id || $order_id <= 0) {
        $message = "Invalid order selected.";
        $message_type = "error";

    } elseif (!in_array($action, ["accept", "reject", "complete"], true)) {
        $message = "Invalid action.";
        $message_type = "error";

    } else {

        try {
            // Start transaction
            $conn->begin_transaction();

            // Lock the order row
            $stmt = $conn->prepare(
                "SELECT id, product_id, quantity, status
                 FROM orders
                 WHERE id = ? AND farmer_id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("ii", $order_id, $farmer_id);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new Exception("Order not found.");
            }

            // Accept order and deduct stock
            if ($action === "accept") {

                if ($order["status"] !== "Pending") {
                    throw new Exception("Only pending orders can be accepted.");
                }

                // Lock product row
                $stmt = $conn->prepare(
                    "SELECT quantity
                     FROM marketplace
                     WHERE id = ? AND farmer_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param(
                    "ii",
                    $order["product_id"],
                    $farmer_id
                );

                $stmt->execute();
                $product = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$product) {
                    throw new Exception("Product not found.");
                }

                $ordered_quantity = (float)$order["quantity"];
                $available_quantity = (float)$product["quantity"];

                if ($ordered_quantity <= 0 ||
                    $available_quantity < $ordered_quantity) {
                    throw new Exception(
                        "Insufficient stock. Available quantity: " .
                        $available_quantity
                    );
                }

                // Deduct stock
                $stmt = $conn->prepare(
                    "UPDATE marketplace
                     SET quantity = quantity - ?
                     WHERE id = ? AND farmer_id = ?
                     AND quantity >= ?"
                );

                $stmt->bind_param(
                    "diid",
                    $ordered_quantity,
                    $order["product_id"],
                    $farmer_id,
                    $ordered_quantity
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    $stmt->close();
                    throw new Exception("Stock could not be updated.");
                }

                $stmt->close();

                // Update order status
                $new_status = "Accepted";

                $stmt = $conn->prepare(
                    "UPDATE orders
                     SET status = ?
                     WHERE id = ? AND farmer_id = ?
                     AND status = 'Pending'"
                );

                $stmt->bind_param(
                    "sii",
                    $new_status,
                    $order_id,
                    $farmer_id
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    $stmt->close();
                    throw new Exception("Order status could not be updated.");
                }

                $stmt->close();

                $conn->commit();

                $message = "Order accepted successfully! Stock has been deducted.";

            }

            // Reject order without deducting stock
            elseif ($action === "reject") {

                if ($order["status"] !== "Pending") {
                    throw new Exception("Only pending orders can be rejected.");
                }

                $new_status = "Rejected";

                $stmt = $conn->prepare(
                    "UPDATE orders
                     SET status = ?
                     WHERE id = ? AND farmer_id = ?
                     AND status = 'Pending'"
                );

                $stmt->bind_param(
                    "sii",
                    $new_status,
                    $order_id,
                    $farmer_id
                );

                $stmt->execute();
                $updated = $stmt->affected_rows;
                $stmt->close();

                if ($updated !== 1) {
                    throw new Exception("Order could not be rejected.");
                }

                $conn->commit();

                $message = "Order rejected successfully. Stock remains unchanged.";
            }

            // Complete accepted order
            elseif ($action === "complete") {

                if ($order["status"] !== "Accepted") {
                    throw new Exception("Only accepted orders can be completed.");
                }

                $new_status = "Completed";

                $stmt = $conn->prepare(
                    "UPDATE orders
                     SET status = ?
                     WHERE id = ? AND farmer_id = ?
                     AND status = 'Accepted'"
                );

                $stmt->bind_param(
                    "sii",
                    $new_status,
                    $order_id,
                    $farmer_id
                );

                $stmt->execute();
                $updated = $stmt->affected_rows;
                $stmt->close();

                if ($updated !== 1) {
                    throw new Exception("Order could not be completed.");
                }

                $conn->commit();

                $message = "Order marked as completed successfully.";
            }

        } catch (Throwable $e) {

            $conn->rollback();

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}

// Fetch farmer orders
$stmt = $conn->prepare(
    "SELECT
        o.id,
        o.quantity,
        o.total_price,
        o.status,
        o.order_date,
        m.product_name,
        m.unit,
        c.full_name AS customer_name,
        c.mobile AS customer_mobile,
        c.address AS customer_address
     FROM orders o
     JOIN marketplace m ON o.product_id = m.id
     JOIN customers c ON o.customer_id = c.id
     WHERE o.farmer_id = ?
     ORDER BY o.order_date DESC"
);

$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Farmer Orders - FarmConnect</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f1f8e9;
    color: #333;
}

header {
    background: linear-gradient(135deg, #1b5e20, #43a047);
    color: white;
    text-align: center;
    padding: 25px;
}

nav {
    background: #1b5e20;
    padding: 15px;
    text-align: center;
}

nav a {
    color: white;
    text-decoration: none;
    margin: 0 10px;
    font-weight: bold;
}

nav a:hover {
    color: #c8e6c9;
}

.container {
    width: 92%;
    max-width: 1100px;
    margin: 35px auto;
}

h2 {
    color: #2e7d32;
    text-align: center;
    margin-bottom: 25px;
}

.message {
    padding: 14px;
    border-radius: 7px;
    text-align: center;
    margin-bottom: 20px;
}

.success {
    background: #e8f5e9;
    color: #1b5e20;
}

.error {
    background: #ffebee;
    color: #c62828;
}

.order-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
}

.order-card h3 {
    color: #2e7d32;
    margin-bottom: 15px;
}

.order-details {
    line-height: 2;
    overflow-wrap: anywhere;
}

.order-details strong {
    color: #1b5e20;
}

.status {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-weight: bold;
}

.Pending {
    background: #fff3cd;
    color: #856404;
}

.Accepted {
    background: #d1ecf1;
    color: #0c5460;
}

.Rejected {
    background: #f8d7da;
    color: #721c24;
}

.Completed {
    background: #d4edda;
    color: #155724;
}

.buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
}

button {
    border: none;
    padding: 11px 18px;
    border-radius: 6px;
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.accept {
    background: #2e7d32;
}

.reject {
    background: #c62828;
}

.complete {
    background: #1565c0;
}

button:hover {
    opacity: 0.85;
}

.empty {
    background: white;
    text-align: center;
    padding: 40px;
    border-radius: 10px;
}

.back-btn {
    display: inline-block;
    background: #2e7d32;
    color: white;
    padding: 12px 20px;
    text-decoration: none;
    border-radius: 6px;
    margin-top: 20px;
}

footer {
    background: #1b5e20;
    color: white;
    text-align: center;
    padding: 18px;
    margin-top: 40px;
}

@media(max-width: 600px) {
    nav a {
        display: inline-block;
        margin: 6px;
    }
}
</style>

</head>

<body>

<header>
    <h1>🌾 FarmConnect</h1>
    <p>Farmer Order Management</p>
</header>

<nav>
    <a href="dashboard.php">Dashboard</a>
    <a href="marketplace.php">Upload Products</a>
    <a href="manage_products.php">Manage Products</a>
    <a href="farmer_profile.php">My Profile</a>
    <a href="logout.php">Logout</a>
</nav>

<div class="container">

    <h2>📦 Customer Orders</h2>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($result->num_rows > 0): ?>

        <?php while ($order = $result->fetch_assoc()): ?>

            <?php
            $status = $order["status"];
            $status_class = in_array(
                $status,
                ["Pending", "Accepted", "Rejected", "Completed"],
                true
            ) ? $status : "Pending";
            ?>

            <div class="order-card">

                <h3>
                    Order #<?php echo (int)$order["id"]; ?>
                    - <?php echo htmlspecialchars($order["product_name"]); ?>
                </h3>

                <div class="order-details">

                    <p><strong>Customer:</strong>
                        <?php echo htmlspecialchars($order["customer_name"]); ?>
                    </p>

                    <p><strong>Mobile:</strong>
                        <?php echo htmlspecialchars($order["customer_mobile"]); ?>
                    </p>

                    <p><strong>Address:</strong>
                        <?php echo htmlspecialchars($order["customer_address"]); ?>
                    </p>

                    <p><strong>Quantity:</strong>
                        <?php echo htmlspecialchars($order["quantity"]); ?>
                        <?php echo htmlspecialchars($order["unit"]); ?>
                    </p>

                    <p><strong>Total Price:</strong>
                        ₹<?php echo number_format((float)$order["total_price"], 2); ?>
                    </p>

                    <p><strong>Order Date:</strong>
                        <?php echo htmlspecialchars($order["order_date"]); ?>
                    </p>

                    <p><strong>Status:</strong>
                        <span class="status <?php echo $status_class; ?>">
                            <?php echo htmlspecialchars($status); ?>
                        </span>
                    </p>

                </div>

                <?php if ($status === "Pending"): ?>

                    <div class="buttons">

                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                            <input type="hidden" name="order_id"
                                   value="<?php echo (int)$order["id"]; ?>">
                            <input type="hidden" name="action" value="accept">

                            <button type="submit" class="accept">
                                Accept Order
                            </button>
                        </form>

                        <form method="POST"
                              onsubmit="return confirm('Are you sure you want to reject this order?');">

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                            <input type="hidden" name="order_id"
                                   value="<?php echo (int)$order["id"]; ?>">
                            <input type="hidden" name="action" value="reject">

                            <button type="submit" class="reject">
                                Reject Order
                            </button>
                        </form>

                    </div>

                <?php elseif ($status === "Accepted"): ?>

                    <form method="POST"
                          onsubmit="return confirm('Mark this order as completed?');">

                        <input type="hidden" name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                        <input type="hidden" name="order_id"
                               value="<?php echo (int)$order["id"]; ?>">
                        <input type="hidden" name="action" value="complete">

                        <div class="buttons">
                            <button type="submit" class="complete">
                                Mark as Completed
                            </button>
                        </div>

                    </form>

                <?php endif; ?>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Orders Yet</h3>
            <p>Customer orders will appear here when customers purchase your products.</p>
        </div>

    <?php endif; ?>

    <center>
        <a href="dashboard.php" class="back-btn">
            ← Back to Dashboard
        </a>
    </center>

</div>

<footer>
    <p>© 2026 FarmConnect | Connecting Farmers and Customers</p>
</footer>

</body>
</html>

<?php
$stmt->close();
?>
