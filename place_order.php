
<?php
session_start();
include "db.php";

// Check customer login
if (!isset($_SESSION["customer_id"])) {
    header("Location: customer_login.php");
    exit();
}

$customer_id = $_SESSION["customer_id"];
$message = "";

// Get product ID
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid product selected.");
}

$product_id = (int) $_GET["id"];

// Fetch product details
$stmt = $conn->prepare(
    "SELECT id, farmer_id, product_name, quantity, unit, price
     FROM marketplace
     WHERE id = ?"
);

$stmt->bind_param("i", $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    die("Product not found.");
}

// Place order
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $quantity = filter_var(
        $_POST["quantity"] ?? "",
        FILTER_VALIDATE_FLOAT
    );

    if ($quantity === false || $quantity <= 0) {
        $message = "Please enter a valid quantity.";
    } elseif ($quantity > (float)$product["quantity"]) {
        $message = "Requested quantity is not available.";
    } else {

        $total_price = $quantity * (float)$product["price"];
        $farmer_id = (int)$product["farmer_id"];

        $insert = $conn->prepare(
            "INSERT INTO orders
            (customer_id, farmer_id, product_id, quantity, total_price, status)
            VALUES (?, ?, ?, ?, ?, 'Pending')"
        );

        $insert->bind_param(
            "iiidd",
            $customer_id,
            $farmer_id,
            $product_id,
            $quantity,
            $total_price
        );

        if ($insert->execute()) {
            $insert->close();
            header("Location: customer_orders.php?ordered=1");
            exit();
        } else {
            $message = "Unable to place order. Please try again.";
            $insert->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Place Order - FarmConnect</title>

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            margin: 0;
            background: #f1f8e9;
            color: #333;
        }

        header {
            background: #2e7d32;
            color: white;
            padding: 22px;
            text-align: center;
        }

        .container {
            max-width: 500px;
            margin: 40px auto;
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.1);
        }

        h2 {
            color: #2e7d32;
            text-align: center;
        }

        .details {
            background: #f1f8e9;
            padding: 16px;
            border-radius: 8px;
            margin: 20px 0;
            line-height: 1.8;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 16px;
        }

        button {
            width: 100%;
            padding: 13px;
            background: #2e7d32;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #1b5e20;
        }

        .message {
            background: #ffebee;
            color: #c62828;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
        }

        .back {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #2e7d32;
            text-decoration: none;
        }
    </style>
</head>

<body>

<header>
    <h1>🌾 FarmConnect</h1>
    <p>Place Your Product Order</p>
</header>

<div class="container">

    <h2>Confirm Your Order</h2>

    <?php if ($message !== ""): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="details">
        <strong>Product:</strong>
        <?php echo htmlspecialchars($product["product_name"]); ?><br>

        <strong>Available Quantity:</strong>
        <?php echo htmlspecialchars($product["quantity"]); ?>
        <?php echo htmlspecialchars($product["unit"]); ?><br>

        <strong>Price per unit:</strong>
        ₹<?php echo number_format((float)$product["price"], 2); ?>
    </div>

    <form method="POST">

        <label for="quantity">
            Enter Required Quantity
            (<?php echo htmlspecialchars($product["unit"]); ?>)
        </label>

        <input
            type="number"
            id="quantity"
            name="quantity"
            min="0.01"
            max="<?php echo htmlspecialchars($product["quantity"]); ?>"
            step="0.01"
            placeholder="Enter quantity"
            required
        >

        <button type="submit">Place Order</button>

    </form>

    <a class="back" href="customer_products.php">
        ← Back to Products
    </a>

</div>

</body>
</html>
