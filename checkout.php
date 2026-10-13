<?php
session_start();
require __DIR__ . '/db.php';

if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}

$stmt = $conn->prepare(
    'SELECT products.id, products.name, products.price, products.stock,
            SUM(cart.quantity) AS quantity
     FROM cart
     JOIN products ON cart.product_id = products.id
     GROUP BY products.id, products.name, products.price, products.stock
     ORDER BY products.name'
);
$stmt->execute();
$stmt->bind_result($productId, $productName, $price, $stock, $quantity);

$items = [];
$total = 0;
$stockIssue = false;
while ($stmt->fetch()) {
    $item = [
        'product_id' => (int) $productId,
        'name' => $productName,
        'price' => (float) $price,
        'stock' => (int) $stock,
        'quantity' => (int) $quantity
    ];
    $item['subtotal'] = $item['price'] * $item['quantity'];
    $total += $item['subtotal'];
    if ($item['quantity'] > $item['stock']) {
        $stockIssue = true;
    }
    $items[] = $item;
}

$stmt->close();
$conn->close();

$checkoutError = $_SESSION['checkout_error'] ?? '';
unset($_SESSION['checkout_error']);
$customer = $_SESSION['checkout_customer'] ?? [];
unset($_SESSION['checkout_customer']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | ShopEase</title>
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

        h1 {
            text-align: center;
        }

        .checkout-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.8fr);
            gap: 25px;
            align-items: start;
        }

        .panel {
            padding: 24px;
            border-radius: 10px;
            background: white;
            box-shadow: 0 3px 10px #ddd;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px 8px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .total {
            margin-top: 20px;
            text-align: right;
            font-size: 21px;
        }

        label {
            display: block;
            margin: 16px 0 6px;
            font-weight: bold;
        }

        input, textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #bbb;
            border-radius: 5px;
            font: inherit;
        }

        textarea {
            min-height: 110px;
            resize: vertical;
        }

        button, .link-button {
            display: inline-block;
            margin-top: 18px;
            padding: 12px 20px;
            border: 0;
            border-radius: 5px;
            background: #ff9900;
            color: #222;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        button:hover, .link-button:hover {
            background: #e68a00;
        }

        .message {
            margin: 15px 0;
            padding: 12px;
            border-radius: 5px;
            background: #fff1f0;
            color: #a61b1b;
        }

        .notice {
            margin-top: 16px;
            color: #a61b1b;
        }

        @media (max-width: 700px) {
            body {
                padding: 24px 5%;
            }

            .checkout-layout {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 18px;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <h1>Checkout</h1>

    <?php if ($checkoutError !== '') { ?>
        <p class="message" role="alert"><?php echo htmlspecialchars($checkoutError, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php } ?>

    <?php if (!$items) { ?>
        <section class="panel">
            <p>Your cart is empty. Add products before checking out.</p>
            <a class="link-button" href="index.php">Continue Shopping</a>
        </section>
    <?php } else { ?>
        <div class="checkout-layout">
            <section class="panel">
                <h2>Order Summary</h2>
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
                <div class="total">
                    <strong>Grand total: ₹<?php echo number_format($total, 2); ?></strong>
                </div>
                <?php if ($stockIssue) { ?>
                    <p class="notice">One or more quantities exceed available stock. Update your cart before ordering.</p>
                <?php } ?>
                <a class="link-button" href="view_cart.php">Return to Cart</a>
            </section>

            <section class="panel">
                <h2>Delivery Details</h2>
                <form action="place_order.php" method="POST">
                    <input type="hidden" name="csrf_token"
                           value="<?php echo htmlspecialchars($_SESSION['checkout_csrf'], ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="customer_name">Full name</label>
                    <input id="customer_name" name="customer_name" type="text"
                           maxlength="150" autocomplete="name" required
                           value="<?php echo htmlspecialchars($customer['customer_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="customer_email">Email address</label>
                    <input id="customer_email" name="customer_email" type="email"
                           maxlength="254" autocomplete="email" required
                           value="<?php echo htmlspecialchars($customer['customer_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="delivery_address">Delivery address</label>
                    <textarea id="delivery_address" name="delivery_address"
                              maxlength="2000" autocomplete="street-address"
                              required><?php echo htmlspecialchars($customer['delivery_address'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>

                    <button type="submit" <?php echo $stockIssue ? 'disabled' : ''; ?>>
                        Place Order
                    </button>
                </form>
            </section>
        </div>
    <?php } ?>
</body>
</html>
