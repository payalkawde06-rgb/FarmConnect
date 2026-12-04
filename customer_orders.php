
<?php
session_start();
include "db.php";

// Check customer login
if (!isset($_SESSION["customer_id"])) {
    header("Location: customer_login.php");
    exit();
}

$customer_id = $_SESSION["customer_id"];

// Fetch customer's orders
$stmt = $conn->prepare(
    "SELECT
        o.id,
        o.quantity,
        o.total_price,
        o.status,
        o.order_date,
        m.product_name,
        m.unit,
        f.full_name AS farmer_name,
        f.mobile AS farmer_mobile
     FROM orders o
     JOIN marketplace m ON o.product_id = m.id
     JOIN farmers f ON o.farmer_id = f.id
     WHERE o.customer_id = ?
     ORDER BY o.order_date DESC"
);

$stmt->bind_param("i", $customer_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Orders - FarmConnect</title>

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
            margin: 0 12px;
            font-weight: bold;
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

        .success {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }

        .order-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
        }

        .order-card h3 {
            color: #2e7d32;
            margin-bottom: 15px;
        }

        .order-card p {
            margin: 10px 0;
            line-height: 1.5;
        }

        .status {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 20px;
            background: #fff3cd;
            color: #856404;
            font-weight: bold;
        }

        .status.accepted {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .status.rejected {
            background: #ffebee;
            color: #c62828;
        }

        .status.completed {
            background: #e3f2fd;
            color: #1565c0;
        }

        .contact-btn {
            display: inline-block;
            background: #1976d2;
            color: white;
            padding: 10px 16px;
            border-radius: 6px;
            text-decoration: none;
            margin-top: 10px;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
        }

        .back-btn {
            display: inline-block;
            background: #2e7d32;
            color: white;
            text-decoration: none;
            padding: 12px 20px;
            border-radius: 6px;
            margin-top: 15px;
        }

        footer {
            background: #1b5e20;
            color: white;
            text-align: center;
            padding: 18px;
            margin-top: 45px;
        }
    </style>
</head>

<body>

<header>
    <h1>🌾 FarmConnect</h1>
    <p>My Orders</p>
</header>

<nav>
    <a href="customer_dashboard.php">Dashboard</a>
    <a href="customer_products.php">Fresh Products</a>
    <a href="customer_orders.php">My Orders</a>
    <a href="customer_logout.php">Logout</a>
</nav>

<div class="container">

    <h2>📦 My Orders</h2>

    <?php if (isset($_GET["ordered"])): ?>
        <div class="success">
            Your order has been placed successfully!
        </div>
    <?php endif; ?>

    <?php if ($result && $result->num_rows > 0): ?>

        <?php while ($order = $result->fetch_assoc()): ?>

            <?php
                $status = strtolower(trim($order["status"]));
                $status_class = "";

                if ($status === "accepted") {
                    $status_class = "accepted";
                } elseif ($status === "rejected") {
                    $status_class = "rejected";
                } elseif ($status === "completed") {
                    $status_class = "completed";
                }
            ?>

            <div class="order-card">

                <h3>
                    Order #<?php echo (int)$order["id"]; ?>
                </h3>

                <p>
                    <strong>Product:</strong>
                    <?php echo htmlspecialchars($order["product_name"]); ?>
                </p>

                <p>
                    <strong>Quantity:</strong>
                    <?php echo htmlspecialchars($order["quantity"]); ?>
                    <?php echo htmlspecialchars($order["unit"]); ?>
                </p>

                <p>
                    <strong>Total Price:</strong>
                    ₹<?php echo number_format((float)$order["total_price"], 2); ?>
                </p>

                <p>
                    <strong>Farmer:</strong>
                    <?php echo htmlspecialchars($order["farmer_name"]); ?>
                </p>

                <p>
                    <strong>Order Date:</strong>
                    <?php echo htmlspecialchars($order["order_date"]); ?>
                </p>

                <p>
                    <strong>Status:</strong>
                    <span class="status <?php echo $status_class; ?>">
                        <?php echo htmlspecialchars($order["status"]); ?>
                    </span>
                </p>

                <a class="contact-btn"
                   href="tel:<?php echo htmlspecialchars($order["farmer_mobile"]); ?>">
                    Contact Farmer
                </a>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Orders Yet</h3>
            <p>You have not placed any orders.</p>

            <a href="customer_products.php" class="back-btn">
                Explore Products
            </a>
        </div>

    <?php endif; ?>

</div>

<footer>
    <p>© 2026 FarmConnect | Connecting Farmers and Customers</p>
</footer>

</body>
</html>

<?php
$stmt->close();
?>

</body>
</html>
