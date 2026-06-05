<?php
// Guest must sign in before add to cart / buy now from the product page
require_once __DIR__ . '/cart_handler.php';

$listingId = (int) ($_GET['listing_id'] ?? 0);
$qty       = max(1, (int) ($_GET['quantity'] ?? 1));
$intent    = $_GET['intent'] ?? 'add';

if ($listingId < 1) {
    header('Location: ../index.php');
    exit;
}

if (isLoggedIn()) {
    $db = getDB();
    if (isAdmin()) {
        header('Location: ../admin/admdashboard.php');
        exit;
    }
    if ($intent === 'buy_now') {
        $_SESSION['instant_checkout'] = [
            'listing_id' => $listingId,
            'quantity'   => $qty,
        ];
        header('Location: ../checkout_now.php');
        exit;
    }

    $result = cartAddListing($db, $listingId, $qty);
    if ($result['ok']) {
        $_SESSION['cart_success'] = $result['message'];
    } else {
        $_SESSION['cart_error'] = $result['message'];
    }
    header('Location: ../product.php?id=' . $listingId);
    exit;
}

storePendingCartAndRedirectToLogin($listingId, $qty, $intent);
