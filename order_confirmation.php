<?php
session_start();

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1 || empty($_SESSION['confirmed_orders'][$orderId])) {
    http_response_code(404);
    exit('Order not found or unavailable in this session.');
}

require __DIR__ . '/db.php';

$orderStmt = $conn->prepare(
    'SELECT customer_name, total_amount, order_date
     FROM orders
     WHERE id = ?'
);
$orderStmt->bind_param('i', $orderId);
$orderStmt->execute();
$orderStmt->bind_result($customerName, $totalAmount, $orderDate);

if (!$orderStmt->fetch()) {
    $orderStmt->close();
    $conn->close();
    http_response_code(404);
    exit('Order not found.');
}
$orderStmt->close();

$itemsStmt = $conn->prepare(
    'SELECT product_name, price, quantity, subtotal
     FROM order_items
     WHERE order_id = ?
     ORDER BY id'
);
$itemsStmt->bind_param('i', $orderId);
$itemsStmt->execute();
$itemsStmt->bind_result($productName, $price, $quantity, $subtotal);

$items = [];
while ($itemsStmt->fetch()) {
    $items[] = [
        'name' => $productName,
        'price' => (float) $price,
        'quantity' => (int) $quantity,
        'subtotal' => (float) $subtotal
    ];
}

$itemsStmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation | ShopEase</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 40px 8%;
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            color: #222;
        }

        .panel {
            max-width: 850px;
            margin: 0 auto;
            padding: 28px;
            border-radius: 10px;
            background: white;
            box-shadow: 0 3px 10px #ddd;
        }

        h1 {
            color: #087f5b;
        }

        table {
            width: 100%;
            margin-top: 20px;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px 8px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .total {
            text-align: right;
            font-size: 21px;
        }

        .home-link {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 20px;
            border-radius: 5px;
            background: #ff9900;
            color: #222;
            font-weight: bold;
            text-decoration: none;
        }

        @media (max-width: 600px) {
            body {
                padding: 24px 5%;
            }

            .panel {
                padding: 18px;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <main class="panel">
        <h1>Thank you for your order!</h1>
        <p>Your order has been placed successfully.</p>
        <p><strong>Order number:</strong> <?php echo $orderId; ?></p>
        <p><strong>Customer:</strong> <?php echo htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8'); ?></p>
        <p><strong>Order date:</strong> <?php echo htmlspecialchars($orderDate, ENT_QUOTES, 'UTF-8'); ?></p>

        <h2>Items ordered</h2>
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Price</th>
                    <th>Quantity</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>₹<?php echo number_format($item['price'], 2); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td>₹<?php echo number_format($item['subtotal'], 2); ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>

        <p class="total">
            <strong>Total: ₹<?php echo number_format((float) $totalAmount, 2); ?></strong>
        </p>
        <a class="home-link" href="index.php">Return to ShopEase</a>
    </main>
</body>
</html>
