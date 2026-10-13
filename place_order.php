<?php
session_start();

function redirectToCheckout($message, $customer = [])
{
    $_SESSION['checkout_error'] = $message;
    $_SESSION['checkout_customer'] = $customer;
    header('Location: checkout.php', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the checkout form to place an order.');
}

$customer = [
    'customer_name' => trim((string) ($_POST['customer_name'] ?? '')),
    'customer_email' => trim((string) ($_POST['customer_email'] ?? '')),
    'delivery_address' => trim((string) ($_POST['delivery_address'] ?? ''))
];
$csrfToken = (string) ($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['checkout_csrf'])
    || !hash_equals($_SESSION['checkout_csrf'], $csrfToken)
) {
    redirectToCheckout('Your checkout session expired. Please submit your details again.', $customer);
}

if (
    $customer['customer_name'] === ''
    || strlen($customer['customer_name']) > 150
    || $customer['customer_email'] === ''
    || strlen($customer['customer_email']) > 254
    || !filter_var($customer['customer_email'], FILTER_VALIDATE_EMAIL)
    || $customer['delivery_address'] === ''
    || strlen($customer['delivery_address']) > 2000
) {
    redirectToCheckout('Enter a valid name, email address, and delivery address.', $customer);
}

$conn = null;
$transactionStarted = false;

try {
    require __DIR__ . '/db.php';
    $conn->begin_transaction();
    $transactionStarted = true;

    $cartStmt = $conn->prepare(
        'SELECT cart.id, cart.product_id, cart.quantity,
                products.name, products.price, products.stock
         FROM cart
         JOIN products ON products.id = cart.product_id
         ORDER BY cart.product_id, cart.id
         FOR UPDATE'
    );
    $cartStmt->execute();
    $cartStmt->bind_result(
        $cartId,
        $productId,
        $quantity,
        $productName,
        $price,
        $stock
    );

    $itemsByProduct = [];
    while ($cartStmt->fetch()) {
        $productId = (int) $productId;
        if (!isset($itemsByProduct[$productId])) {
            $itemsByProduct[$productId] = [
                'product_id' => $productId,
                'name' => $productName,
                'price' => (float) $price,
                'stock' => (int) $stock,
                'quantity' => 0
            ];
        }
        $itemsByProduct[$productId]['quantity'] += (int) $quantity;
    }
    $cartStmt->close();

    if (!$itemsByProduct) {
        $conn->rollback();
        $transactionStarted = false;
        redirectToCheckout('Your cart is empty. Add products before placing an order.', $customer);
    }

    $totalAmount = 0;
    foreach ($itemsByProduct as $item) {
        if ($item['quantity'] < 1 || $item['quantity'] > $item['stock']) {
            $conn->rollback();
            $transactionStarted = false;
            redirectToCheckout(
                'There is not enough stock for ' . $item['name'] . '. Update your cart and try again.',
                $customer
            );
        }

        $totalAmount += $item['price'] * $item['quantity'];
    }

    $orderStmt = $conn->prepare(
        'INSERT INTO orders
            (customer_name, customer_email, delivery_address, total_amount)
         VALUES (?, ?, ?, ?)'
    );
    $orderStmt->bind_param(
        'sssd',
        $customer['customer_name'],
        $customer['customer_email'],
        $customer['delivery_address'],
        $totalAmount
    );
    $orderStmt->execute();
    $orderId = (int) $conn->insert_id;
    $orderStmt->close();

    $itemStmt = $conn->prepare(
        'INSERT INTO order_items
            (order_id, product_id, product_name, price, quantity, subtotal)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stockStmt = $conn->prepare(
        'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
    );

    foreach ($itemsByProduct as $item) {
        $quantity = $item['quantity'];
        $price = $item['price'];
        $subtotal = $price * $quantity;
        $itemStmt->bind_param(
            'iisdid',
            $orderId,
            $item['product_id'],
            $item['name'],
            $price,
            $quantity,
            $subtotal
        );
        $itemStmt->execute();

        $stockStmt->bind_param(
            'iii',
            $quantity,
            $item['product_id'],
            $quantity
        );
        $stockStmt->execute();
        if ($stockStmt->affected_rows !== 1) {
            throw new RuntimeException('Stock changed while placing the order.');
        }
    }

    $itemStmt->close();
    $stockStmt->close();

    $clearCartStmt = $conn->prepare('DELETE FROM cart');
    $clearCartStmt->execute();
    $clearCartStmt->close();

    $conn->commit();
    $transactionStarted = false;
    $conn->close();

    $_SESSION['confirmed_orders'][$orderId] = true;
    unset(
        $_SESSION['checkout_csrf'],
        $_SESSION['checkout_error'],
        $_SESSION['checkout_customer']
    );
    header('Location: order_confirmation.php?order_id=' . $orderId, true, 303);
    exit;
} catch (Throwable $exception) {
    if ($transactionStarted && $conn instanceof mysqli) {
        $conn->rollback();
    }
    if ($conn instanceof mysqli) {
        $conn->close();
    }

    error_log('Order placement failed: ' . $exception->getMessage());
    redirectToCheckout(
        'We could not place your order. No changes were saved. Please try again.',
        $customer
    );
}
?>
