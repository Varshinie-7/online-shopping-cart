<?php
header('Content-Type: application/json; charset=utf-8');

function sendJsonResponse($statusCode, $data)
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(405, [
        'success' => false,
        'message' => 'Use a POST request to update a cart item.'
    ]);
}

$cartId = filter_input(INPUT_POST, 'cart_id', FILTER_VALIDATE_INT);
$requestedQuantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';

if (!$cartId || $cartId < 1) {
    sendJsonResponse(400, [
        'success' => false,
        'message' => 'A valid cart item is required.'
    ]);
}

if (!in_array($action, ['increase', 'decrease'], true)) {
    sendJsonResponse(400, [
        'success' => false,
        'message' => 'Choose a valid quantity action.'
    ]);
}

if ($requestedQuantity === false || $requestedQuantity < 1) {
    sendJsonResponse(400, [
        'success' => false,
        'message' => 'Quantity must be a positive whole number.'
    ]);
}

$conn = null;
$transactionStarted = false;

try {
    require __DIR__ . '/db.php';
    $conn->begin_transaction();
    $transactionStarted = true;

    $lookupStmt = $conn->prepare('SELECT product_id FROM cart WHERE id = ?');
    $lookupStmt->bind_param('i', $cartId);
    $lookupStmt->execute();
    $lookupStmt->bind_result($productId);

    if (!$lookupStmt->fetch()) {
        $lookupStmt->close();
        $conn->rollback();
        sendJsonResponse(404, [
            'success' => false,
            'message' => 'That cart item could not be found.'
        ]);
    }
    $lookupStmt->close();
    $productId = (int) $productId;

    $productStmt = $conn->prepare(
        'SELECT stock, price FROM products WHERE id = ? FOR UPDATE'
    );
    $productStmt->bind_param('i', $productId);
    $productStmt->execute();
    $productStmt->bind_result($stock, $productPrice);

    if (!$productStmt->fetch()) {
        $productStmt->close();
        $conn->rollback();
        sendJsonResponse(404, [
            'success' => false,
            'message' => 'The product for this cart item could not be found.'
        ]);
    }
    $productStmt->close();
    $stock = (int) $stock;
    $productPrice = (float) $productPrice;

    $itemStmt = $conn->prepare(
        'SELECT quantity FROM cart WHERE id = ? AND product_id = ? FOR UPDATE'
    );
    $itemStmt->bind_param('ii', $cartId, $productId);
    $itemStmt->execute();
    $itemStmt->bind_result($currentQuantity);

    if (!$itemStmt->fetch()) {
        $itemStmt->close();
        $conn->rollback();
        sendJsonResponse(404, [
            'success' => false,
            'message' => 'That cart item could not be found.'
        ]);
    }
    $itemStmt->close();
    $currentQuantity = (int) $currentQuantity;

    $expectedQuantity = $currentQuantity + ($action === 'increase' ? 1 : -1);
    if ($requestedQuantity !== $expectedQuantity) {
        $conn->rollback();
        sendJsonResponse(409, [
            'success' => false,
            'message' => 'The cart changed. Refresh the page and try again.'
        ]);
    }

    if ($requestedQuantity < 1) {
        $conn->rollback();
        sendJsonResponse(400, [
            'success' => false,
            'message' => 'Quantity cannot be less than 1. Use Remove to delete the item.'
        ]);
    }

    $sumStmt = $conn->prepare(
        'SELECT COALESCE(SUM(quantity), 0) FROM cart WHERE product_id = ?'
    );
    $sumStmt->bind_param('i', $productId);
    $sumStmt->execute();
    $sumStmt->bind_result($productQuantity);
    $sumStmt->fetch();
    $sumStmt->close();
    $productQuantity = (int) $productQuantity;

    $newProductQuantity = $productQuantity - $currentQuantity + $requestedQuantity;
    if ($action === 'increase' && $newProductQuantity > $stock) {
        $conn->rollback();
        sendJsonResponse(409, [
            'success' => false,
            'message' => 'The requested quantity exceeds the available stock.'
        ]);
    }

    $updateStmt = $conn->prepare('UPDATE cart SET quantity = ? WHERE id = ?');
    $updateStmt->bind_param('ii', $requestedQuantity, $cartId);
    $updateStmt->execute();
    $updateStmt->close();

    $totalStmt = $conn->prepare(
        'SELECT COALESCE(SUM(cart.quantity * products.price), 0),
                COALESCE(SUM(cart.quantity), 0)
         FROM cart
         JOIN products ON cart.product_id = products.id'
    );
    $totalStmt->execute();
    $totalStmt->bind_result($grandTotal, $cartCount);
    $totalStmt->fetch();
    $totalStmt->close();

    $conn->commit();
    $transactionStarted = false;

    sendJsonResponse(200, [
        'success' => true,
        'message' => 'Cart quantity updated.',
        'cart_id' => (int) $cartId,
        'quantity' => (int) $requestedQuantity,
        'product_quantity' => (int) $newProductQuantity,
        'stock' => $stock,
        'subtotal' => round((float) $requestedQuantity * $productPrice, 2),
        'grand_total' => (float) $grandTotal,
        'cart_count' => (int) $cartCount
    ]);
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted && $conn instanceof mysqli) {
        $conn->rollback();
    }

    error_log('Update cart failed: ' . $exception->getMessage());
    sendJsonResponse(500, [
        'success' => false,
        'message' => 'The cart quantity could not be updated. Please try again.'
    ]);
}
?>
