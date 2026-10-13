<?php
require __DIR__ . '/db.php';

$stmt = $conn->prepare(
    'SELECT cart.id, cart.product_id, products.name, products.price,
            products.stock, cart.quantity,
            (SELECT COALESCE(SUM(other_cart.quantity), 0)
             FROM cart AS other_cart
             WHERE other_cart.product_id = cart.product_id) AS product_quantity
     FROM cart
     JOIN products ON cart.product_id = products.id
     ORDER BY cart.added_at, cart.id'
);
$stmt->execute();
$stmt->bind_result($cartId, $productId, $productName, $price, $stock, $quantity, $productQuantity);

$items = [];
$total = 0;
while ($stmt->fetch()) {
    $item = [
        'cart_id' => (int) $cartId,
        'product_id' => (int) $productId,
        'name' => $productName,
        'price' => (float) $price,
        'stock' => (int) $stock,
        'quantity' => (int) $quantity
    ];
    $item['product_quantity'] = (int) $productQuantity;
    $item['subtotal'] = $item['price'] * $item['quantity'];
    $total += $item['subtotal'];
    $items[] = $item;
}

$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | ShopEase</title>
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

        table {
            width: 100%;
            margin-top: 25px;
            background: white;
            border-collapse: collapse;
        }

        th, td {
            padding: 15px;
            border: 1px solid #ddd;
            text-align: center;
        }

        th {
            background: #232f3e;
            color: white;
        }

        .total {
            margin-top: 20px;
            text-align: right;
            font-size: 22px;
        }

        .continue-shopping {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 20px;
            border-radius: 5px;
            background: #ff9900;
            color: #222;
            font-weight: bold;
            text-decoration: none;
        }

        .continue-shopping:hover {
            background: #e68a00;
        }

        .checkout-link {
            display: inline-block;
            margin: 20px 0 0 10px;
            padding: 12px 20px;
            border-radius: 5px;
            background: #232f3e;
            color: white;
            font-weight: bold;
            text-decoration: none;
        }

        .quantity-controls {
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .quantity-form {
            display: inline;
            margin: 0;
        }

        .quantity-form button {
            min-width: 38px;
            padding: 8px 12px;
        }

        .quantity-value {
            min-width: 24px;
            font-weight: bold;
        }

        #cart-update-message {
            margin-top: 15px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <h1>Your Shopping Cart 🛒</h1>

    <?php if (!$items) { ?>
        <p>Your cart is empty.</p>
    <?php } else { ?>
        <table>
            <thead>
                <tr>
    <th>Product</th>
    <th>Price</th>
    <th>Quantity</th>
    <th>Subtotal</th>
    <th>Action</th>
</tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>₹<?php echo number_format($item['price'], 2); ?></td>
                        <td>
                            <div class="quantity-controls">
                                <form class="quantity-form" action="update_cart.php" method="POST">
                                    <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                    <input type="hidden" name="action" value="decrease">
                                    <input type="hidden" name="quantity" value="<?php echo $item['quantity'] - 1; ?>">
                                    <button type="submit" aria-label="Decrease quantity"
                                        <?php echo $item['quantity'] <= 1 ? 'disabled' : ''; ?>>−</button>
                                </form>
                                <span class="quantity-value" id="quantity-<?php echo $item['cart_id']; ?>">
                                    <?php echo $item['quantity']; ?>
                                </span>
                                <form class="quantity-form" action="update_cart.php" method="POST">
                                    <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                    <input type="hidden" name="action" value="increase">
                                    <input type="hidden" name="quantity" value="<?php echo $item['quantity'] + 1; ?>">
                                    <button type="submit" aria-label="Increase quantity"
                                        <?php echo $item['product_quantity'] >= $item['stock'] ? 'disabled' : ''; ?>>+</button>
                                </form>
                            </div>
                        </td>
                        <td id="subtotal-<?php echo $item['cart_id']; ?>">
                            ₹<?php echo number_format($item['subtotal'], 2); ?>
                        </td>
                        <td>
                            <form action="remove_from_cart.php" method="POST">
                                <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                <button type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>

        <div class="total">
            <strong>Grand total: ₹<span id="grand-total"><?php echo number_format($total, 2); ?></span></strong>
        </div>
        <p id="cart-update-message" role="status" aria-live="polite"></p>
    <?php } ?>

    <a class="continue-shopping" href="index.php">Continue Shopping</a>
    <?php if ($items) { ?>
        <a class="checkout-link" href="checkout.php">Proceed to Checkout</a>
    <?php } ?>
    <script>
        const updateMessage = document.getElementById("cart-update-message");

        document.querySelectorAll(".quantity-form").forEach(form => {
            form.addEventListener("submit", async event => {
                event.preventDefault();

                const button = form.querySelector("button");
                button.disabled = true;
                updateMessage.textContent = "";

                try {
                    const response = await fetch(form.getAttribute("action"), {
                        method: "POST",
                        body: new FormData(form),
                        headers: { "Accept": "application/json" }
                    });
                    const result = await response.json();

                    if (!response.ok || !result || !result.success) {
                        throw new Error(
                            result && result.message
                                ? result.message
                                : "Could not update the quantity."
                        );
                    }

                    const cartId = result.cart_id;
                    const forms = document.querySelectorAll(
                        `.quantity-form input[name="cart_id"][value="${cartId}"]`
                    );
                    document.getElementById(`quantity-${cartId}`).textContent = result.quantity;
                    document.getElementById(`subtotal-${cartId}`).textContent =
                        "₹" + Number(result.subtotal).toLocaleString("en-IN", {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    document.getElementById("grand-total").textContent =
                        Number(result.grand_total).toLocaleString("en-IN", {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });

                    forms.forEach(input => {
                        const quantityForm = input.closest("form");
                        const action = quantityForm.querySelector('input[name="action"]').value;
                        quantityForm.querySelector('input[name="quantity"]').value =
                            result.quantity + (action === "increase" ? 1 : -1);
                        quantityForm.querySelector("button").disabled =
                            action === "decrease"
                                ? result.quantity <= 1
                                : result.product_quantity >= result.stock;
                    });

                    updateMessage.textContent = result.message;
                    updateMessage.style.color = "#087f5b";
                } catch (error) {
                    updateMessage.textContent =
                        error.message || "A network error occurred. Please try again.";
                    updateMessage.style.color = "#b00020";
                    button.disabled = false;
                }
            });
        });
    </script>
</body>
</html>
