<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if (!isLoggedIn()) {
    $_SESSION['login_error'] = 'Please sign in to manage listings.';
    header('Location: ../index.php?prompt=login');
    exit;
}

if (isAdmin()) {
    $_SESSION['listing_error'] = 'Admins manage listings in the Admin Panel.';
    header('Location: ../admin/admdashboard.php');
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db     = getDB();
$user   = currentUser();

function listingSaveError(string $message): void
{
    $_SESSION['listing_error'] = $message;
    header('Location: ../dashboard.php#my-listings');
    exit;
}

switch ($action) {

    case 'create':
        $title    = trim($_POST['title']       ?? '');
        $category = trim($_POST['category']    ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $price    = floatval($_POST['price']   ?? 0);
        $qty      = intval($_POST['stock_qty'] ?? 0);
        $status   = ($_POST['status'] ?? '') === 'live' ? 'live' : 'draft';

        if (empty($title) || $price <= 0) {
            listingSaveError('Title and valid price are required.');
        }

        $uploadError = '';
        $imageUrl    = handleImageUpload($uploadError);
        if ($uploadError !== '') {
            listingSaveError($uploadError);
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO listings (user_id, title, category, description, price, stock_qty, status, image_url)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $user['id'], $title, $category, $desc, $price, $qty, $status,
                $imageUrl !== '' ? $imageUrl : null,
            ]);
        } catch (PDOException $e) {
            if (stripos($e->getMessage(), 'image_url') !== false) {
                listingSaveError('Missing image_url column. Run fix_database.sql in phpMyAdmin, then try again.');
            }
            listingSaveError('Could not save listing: ' . $e->getMessage());
        }

        $_SESSION['listing_success'] = $imageUrl !== ''
            ? 'Listing posted with image.'
            : 'Listing posted successfully.';
        header('Location: ../dashboard.php#my-listings');
        exit;

    case 'update':
        $id = intval($_POST['id'] ?? 0);
        $ownerCheck = 'AND user_id = ' . intval($user['id']);

        $uploadError = '';
        $imageUrl    = handleImageUpload($uploadError);
        if ($uploadError !== '') {
            listingSaveError($uploadError);
        }

        try {
            if ($imageUrl !== '') {
                $stmt = $db->prepare("
                    UPDATE listings
                    SET title=?, category=?, description=?, price=?, stock_qty=?, status=?, image_url=?
                    WHERE id=? $ownerCheck
                ");
                $stmt->execute([
                    trim($_POST['title']),
                    trim($_POST['category']),
                    trim($_POST['description']),
                    floatval($_POST['price']),
                    intval($_POST['stock_qty']),
                    $_POST['status'],
                    $imageUrl,
                    $id,
                ]);
            } else {
                $stmt = $db->prepare("
                    UPDATE listings
                    SET title=?, category=?, description=?, price=?, stock_qty=?, status=?
                    WHERE id=? $ownerCheck
                ");
                $stmt->execute([
                    trim($_POST['title']),
                    trim($_POST['category']),
                    trim($_POST['description']),
                    floatval($_POST['price']),
                    intval($_POST['stock_qty']),
                    $_POST['status'],
                    $id,
                ]);
            }
        } catch (PDOException $e) {
            if (stripos($e->getMessage(), 'image_url') !== false) {
                listingSaveError('Missing image_url column. Run fix_database.sql in phpMyAdmin.');
            }
            listingSaveError('Could not update listing: ' . $e->getMessage());
        }

        $_SESSION['listing_success'] = 'Listing updated.';
        header('Location: ../dashboard.php#my-listings');
        exit;

    case 'delete':
        $id = intval($_POST['id'] ?? 0);
        if ($id < 1) {
            listingSaveError('Invalid listing.');
        }
        $stmt = $db->prepare('DELETE FROM listings WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $user['id']]);
        $_SESSION['listing_success'] = $stmt->rowCount()
            ? 'Listing deleted.'
            : 'Listing not found or access denied.';
        header('Location: ../dashboard.php#my-listings');
        exit;

    default:
        header('Location: ../dashboard.php');
        exit;
}
