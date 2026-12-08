<?php
/**
 * PRODUCT CATALOG
 *
 * The bags now live in the `products` table so the admin can add items
 * and edit their details (price, name, photo, ...) from the dashboard.
 *
 * shop.php displays this list, and checkout.php looks products up here by id.
 * That means the price saved with an order always comes from the database,
 * never from the browser cart (which a customer could edit).
 *
 * Each bag is keyed by its id: $products[4]['name'], $products[4]['price'], ...
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('products.php needs the database connection: include db.php before it.');
}

/**
 * Read every bag from the database, keyed by product id.
 */
function azulis_load_products(mysqli $conn): array
{
    $products = [];

    $result = $conn->query(
        'SELECT id, name, category, tag, price, image, dimensions, material, description
         FROM products
         ORDER BY id'
    );

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row['id']    = (int) $row['id'];
            $row['price'] = (float) $row['price'];

            $products[$row['id']] = $row;
        }
    }

    return $products;
}

$products = azulis_load_products($conn);
