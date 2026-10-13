<?php
include 'db.php';

$sql = "SELECT * FROM products";
$result = $conn->query($sql);
$cartCountResult = $conn->query("SELECT COALESCE(SUM(quantity), 0) AS item_count FROM cart");
$cartCount = (int) $cartCountResult->fetch_assoc()['item_count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShopEase | Online Shopping</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            color: #222;
        }

        header {
            background: #232f3e;
            color: white;
            padding: 20px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        header h1 {
            font-size: 28px;
        }

        header a {
            color: white;
            text-decoration: none;
            font-weight: bold;
        }

        header .cart-link {
            display: inline-block;
            background: #ff9900;
            color: #222;
            padding: 12px 20px;
            border-radius: 5px;
        }

        header .cart-link:hover {
            background: #e68a00;
        }

        .hero {
            background: #dce9f7;
            text-align: center;
            padding: 60px 20px;
        }

        .hero h2 {
            font-size: 36px;
            margin-bottom: 15px;
        }

        .hero p {
            font-size: 18px;
            color: #555;
        }

        .products {
            padding: 40px 8%;
        }

        .products h2 {
            margin-bottom: 25px;
            font-size: 28px;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
        }

        .product {
            background: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 3px 10px #ddd;
        }

        .product img {
            width: 100%;
            height: 180px;
            object-fit: contain;
            margin-bottom: 15px;
        }

        .product h3 {
            margin-bottom: 10px;
        }

        .price {
            color: #087f5b;
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 15px;
        }

        button {
            background: #ff9900;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
        }

        button:hover {
            background: #e68a00;
        }

        button:disabled {
            cursor: wait;
            opacity: 0.7;
        }

        #cart-message {
            margin-top: 15px;
            font-weight: bold;
        }

        footer {
            background: #232f3e;
            color: white;
            text-align: center;
            padding: 20px;
            margin-top: 40px;
        }
    </style>
</head>

<body>

<header>
    <h1>ShopEase</h1>

    <div>
        <a href="#products">Explore Products</a>
        &nbsp;&nbsp;&nbsp;
        <a class="cart-link" href="view_cart.php">
            🛒 Cart (<span id="cart-count"><?php echo $cartCount; ?></span>)
        </a>
    </div>
</header>

<section class="hero">
    <h2>Welcome to ShopEase!</h2>
    <p>Discover great products at great prices.</p>
</section>

<section class="products" id="products">
    <h2>Featured Products</h2>

    <div class="product-grid">

    <?php while ($row = $result->fetch_assoc()) { ?>
        <div class="product">
            <h3><?php echo htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8'); ?></h3>

            <p>Price: ₹<?php echo number_format($row['price'], 2); ?></p>

            <form class="add-to-cart-form" action="add_to_cart.php" method="POST">
                <input type="hidden" name="product_id" value="<?php echo (int) $row['id']; ?>">
                <button type="submit" <?php echo (int) $row['stock'] < 1 ? 'disabled' : ''; ?>>
                    <?php echo (int) $row['stock'] < 1 ? 'Out of Stock' : 'Add to Cart'; ?>
                </button>
            </form>
        </div>
    <?php } ?>
    <p id="cart-message" role="status" aria-live="polite"></p>
</section>

<footer>
    <p>&copy; 2026 ShopEase. All rights reserved.</p>
</footer>


<script>
    const cartMessage = document.getElementById("cart-message");

    document.querySelectorAll(".add-to-cart-form").forEach(form => {
        form.addEventListener("submit", async event => {
            event.preventDefault();

            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            cartMessage.textContent = "";

            try {
                const response = await fetch(form.action, {
                    method: "POST",
                    body: new FormData(form),
                    headers: { "Accept": "application/json" }
                });
                let result;
                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error("The server returned an invalid response. Please try again.");
                }

                if (!response.ok || !result || !result.success) {
                    throw new Error(
                        result && result.message
                            ? result.message
                            : "Could not add the product to your cart."
                    );
                }

                document.getElementById("cart-count").textContent = result.cart_count;
                cartMessage.textContent = result.message;
                cartMessage.style.color = "#087f5b";
            } catch (error) {
                cartMessage.textContent = error.message || "A network error occurred. Please try again.";
                cartMessage.style.color = "#b00020";
            } finally {
                button.disabled = false;
            }
        });
    });
</script>

</body>
</html>