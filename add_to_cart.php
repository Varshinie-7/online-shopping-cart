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
        'message' => 'Use a POST request to add a product to the cart.'
    ]);
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
if (!$productId || $productId < 1) {
    sendJsonResponse(400, [
        'success' => false,
        'message' => 'A valid product is required.'
    ]);
}

$conn = null;
$transactionStarted = false;

try {
    require __DIR__ . '/db.php';
    $conn->begin_transaction();
    $transactionStarted = true;

    $productStmt = $conn->prepare(
        'SELECT id, stock FROM products WHERE id = ? FOR UPDATE'
    );
    $productStmt->bind_param('i', $productId);
    $productStmt->execute();
    $productStmt->bind_result($lockedProductId, $stock);

    if (!$productStmt->fetch()) {
        $productStmt->close();
        $conn->rollback();
        sendJsonResponse(404, [
            'success' => false,
            'message' => 'That product could not be found.'
        ]);
    }
    $productStmt->close();
    $stock = (int) $stock;

    $cartStmt = $conn->prepare(
        'SELECT id, quantity FROM cart WHERE product_id = ? ORDER BY id FOR UPDATE'
    );
    $cartStmt->bind_param('i', $productId);
    $cartStmt->execute();
    $cartStmt->bind_result($cartItemId, $quantity);

    $existingCartIds = [];
    $quantityTotal = 0;
    while ($cartStmt->fetch()) {
        $existingCartIds[] = (int) $cartItemId;
        $quantityTotal += (int) $quantity;
    }
    $cartStmt->close();

    if ($quantityTotal >= $stock) {
        $conn->rollback();
        sendJsonResponse(409, [
            'success' => false,
            'message' => $stock > 0
                ? 'There is no more stock available for this product.'
                : 'This product is currently out of stock.'
        ]);
    }

    if ($existingCartIds) {
        $keepCartId = $existingCartIds[0];
        $newQuantity = $quantityTotal + 1;

        $updateStmt = $conn->prepare('UPDATE cart SET quantity = ? WHERE id = ?');
        $updateStmt->bind_param('ii', $newQuantity, $keepCartId);
        $updateStmt->execute();
        $updateStmt->close();

        if (count($existingCartIds) > 1) {
            $deleteStmt = $conn->prepare(
                'DELETE FROM cart WHERE product_id = ? AND id <> ?'
            );
            $deleteStmt->bind_param('ii', $productId, $keepCartId);
            $deleteStmt->execute();
            $deleteStmt->close();
        }
    } else {
        $insertStmt = $conn->prepare(
            'INSERT INTO cart (product_id, quantity) VALUES (?, 1)'
        );
        $insertStmt->bind_param('i', $productId);
        $insertStmt->execute();
        $insertStmt->close();
    }

    $countStmt = $conn->prepare(
        'SELECT COALESCE(SUM(quantity), 0) FROM cart'
    );
    $countStmt->execute();
    $countStmt->bind_result($cartCount);
    $countStmt->fetch();
    $countStmt->close();

    $conn->commit();
    $transactionStarted = false;
    sendJsonResponse(200, [
        'success' => true,
        'message' => 'Product added to your cart.',
        'cart_count' => (int) $cartCount
    ]);
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted && $conn instanceof mysqli) {
        $conn->rollback();
    }

    error_log('Add to cart failed: ' . $exception->getMessage());
    sendJsonResponse(500, [
        'success' => false,
        'message' => 'The product could not be added. Please try again.'
    ]);
}
?>
