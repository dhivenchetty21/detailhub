<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

function cartGetCount(?PDO $db = null): int {
    $cart = $_SESSION['cart'] ?? [];
    return (int) array_sum(array_map('intval', $cart));
}

function cartGetItems(PDO $db): array {
    $cart = $_SESSION['cart'] ?? [];
    if (empty($cart)) {
        return [];
    }

    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("
        SELECT l.*, u.username AS seller_name
        FROM listings l
        JOIN users u ON l.user_id = u.id
        WHERE l.id IN ($placeholders) AND l.status = 'live'
    ");
    $stmt->execute($ids);

    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $qty = (int) ($cart[$row['id']] ?? 0);
        if ($qty < 1) {
            continue;
        }
        $qty = min($qty, max(0, (int) $row['stock_qty']));
        if ($qty < 1) {
            unset($_SESSION['cart'][$row['id']]);
            continue;
        }
        $items[] = [
            'product'  => $row,
            'qty'      => $qty,
            'subtotal' => (float) $row['price'] * $qty,
        ];
    }
    return $items;
}

/** @return array{ok:bool,message:string} */
function cartAddListing(PDO $db, int $listingId, int $qty): array
{
    $stmt = $db->prepare("
        SELECT l.*, l.user_id AS seller_id
        FROM listings l
        WHERE l.id = ? AND l.status = 'live'
        LIMIT 1
    ");
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch();

    if (!$listing) {
        return ['ok' => false, 'message' => 'Product not available.'];
    }

    if (isLoggedIn() && (int) currentUser()['id'] === (int) $listing['user_id']) {
        return ['ok' => false, 'message' => 'You cannot add your own listing.'];
    }

    $stock = (int) $listing['stock_qty'];
    if ($stock < 1) {
        return ['ok' => false, 'message' => 'This product is out of stock.'];
    }

    $current = (int) ($_SESSION['cart'][$listingId] ?? 0);
    $_SESSION['cart'][$listingId] = min($stock, $current + max(1, $qty));

    return ['ok' => true, 'message' => 'Added to cart.'];
}

function storePendingCartAndRedirectToLogin(int $listingId, int $qty, string $intent): void
{
    $intent = in_array($intent, ['add', 'buy_now'], true) ? $intent : 'add';
    $return = '../product.php?id=' . $listingId;

    $_SESSION['pending_cart'] = [
        'listing_id' => $listingId,
        'quantity'   => max(1, $qty),
        'intent'     => $intent,
        'return'     => $return,
    ];
    $_SESSION['redirect_after_login'] = $return;

    header('Location: ../index.php?prompt=login&next=' . urlencode('product.php?id=' . $listingId));
    exit;
}

/** After login: add pending item to cart. Returns redirect path or null. */
function applyPendingCartAfterLogin(PDO $db): ?string
{
    if (empty($_SESSION['pending_cart']) || !isLoggedIn() || isAdmin()) {
        unset($_SESSION['pending_cart']);
        return null;
    }

    $pending   = $_SESSION['pending_cart'];
    $listingId = (int) ($pending['listing_id'] ?? 0);
    $qty       = max(1, (int) ($pending['quantity'] ?? 1));
    $intent    = $pending['intent'] ?? 'add';
    $return    = $pending['return'] ?? ('../product.php?id=' . $listingId);

    unset($_SESSION['pending_cart']);

    if ($intent === 'buy_now') {
        $_SESSION['instant_checkout'] = [
            'listing_id' => $listingId,
            'quantity'   => $qty,
        ];
        return '../checkout_now.php';
    }

    $result = cartAddListing($db, $listingId, $qty);
    if ($result['ok']) {
        $_SESSION['cart_success'] = $result['message'];
        return $return;
    }

    $_SESSION['cart_error'] = $result['message'];
    return $return;
}

function cartIsAjaxRequest(): bool
{
    $requestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    if (stripos($requestedWith, 'xmlhttprequest') === false) {
        return false;
    }
    return isset($_POST['ajax']) && (string) $_POST['ajax'] === '1';
}

function cartRespondJson(bool $success, string $message = '', int $count = 0): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'count'   => $count,
    ]);
    exit;
}

function cartHandleRequest(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ../cart.php');
        exit;
    }

    if (cartIsAjaxRequest()) {
        ob_start();
    }

    $db     = getDB();
    $action = $_POST['action'] ?? '';
    $isAjax = cartIsAjaxRequest();

    switch ($action) {

        case 'add': {
            $listingId = (int) ($_POST['listing_id'] ?? 0);
            $qty       = max(1, (int) ($_POST['quantity'] ?? 1));
            $redirect  = trim($_POST['redirect'] ?? '');

            if (!isLoggedIn()) {
                storePendingCartAndRedirectToLogin($listingId, $qty, 'add');
            }

            $result = cartAddListing($db, $listingId, $qty);

            if (!$result['ok']) {
                if ($isAjax) {
                    cartRespondJson(false, $result['message'], cartGetCount());
                }
                $_SESSION['cart_error'] = $result['message'];
                header('Location: ' . ($redirect ?: '../product.php?id=' . $listingId));
                exit;
            }

            if ($isAjax) {
                cartRespondJson(true, $result['message'], cartGetCount());
            }

            $_SESSION['cart_success'] = $result['message'];
            header('Location: ' . ($redirect ?: '../product.php?id=' . $listingId));
            exit;
        }

        case 'update': {
            $listingId = (int) ($_POST['listing_id'] ?? 0);
            $qty       = max(0, (int) ($_POST['qty'] ?? $_POST['quantity'] ?? 1));

            if ($qty < 1) {
                unset($_SESSION['cart'][$listingId]);
            } else {
                $stmt = $db->prepare("SELECT stock_qty FROM listings WHERE id = ? AND status = 'live' LIMIT 1");
                $stmt->execute([$listingId]);
                $stock = (int) $stmt->fetchColumn();
                if ($stock < 1) {
                    unset($_SESSION['cart'][$listingId]);
                } else {
                    $_SESSION['cart'][$listingId] = min($qty, $stock);
                }
            }

            header('Location: ../cart.php');
            exit;
        }

        case 'remove': {
            $listingId = (int) ($_POST['listing_id'] ?? 0);
            unset($_SESSION['cart'][$listingId]);
            header('Location: ../cart.php');
            exit;
        }

        case 'clear': {
            $_SESSION['cart'] = [];
            header('Location: ../cart.php');
            exit;
        }

        default:
            header('Location: ../cart.php');
            exit;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    cartHandleRequest();
}
