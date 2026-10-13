<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use a POST request to remove a cart item.');
}

$cartId = filter_input(INPUT_POST, 'cart_id', FILTER_VALIDATE_INT);
if (!$cartId || $cartId < 1) {
    http_response_code(400);
    exit('A valid cart item is required.');
}

require __DIR__ . '/db.php';
$stmt = $conn->prepare('DELETE FROM cart WHERE id = ?');
$stmt->bind_param('i', $cartId);
$stmt->execute();
$stmt->close();
$conn->close();

header('Location: view_cart.php', true, 303);
exit;
?>
