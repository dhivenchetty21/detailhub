<?php

function checkoutCalculateFees(float $subtotal): array
{
    $escrow = round($subtotal * 0.015, 2);
    $shipping = 12.00;
    return [
        'subtotal'     => $subtotal,
        'escrow_fee'   => $escrow,
        'shipping_fee' => $shipping,
        'total_due'    => round($subtotal + $escrow + $shipping, 2),
    ];
}

/** @return int[] */
function checkoutOrderGroupIds(PDO $db, int $primaryId): array
{
    $ids = [$primaryId];
    $stmt = $db->prepare("SELECT id FROM transactions WHERE notes = ?");
    $stmt->execute(['order_group:' . $primaryId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $ids[] = (int) $id;
    }
    return array_values(array_unique($ids));
}

function checkoutRevertCancelled(PDO $db, int $transactionId): void
{
    $groupIds = checkoutOrderGroupIds($db, $transactionId);
    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $stmt = $db->prepare("
        SELECT listing_id, quantity FROM transactions WHERE id IN ($placeholders)
    ");
    $stmt->execute($groupIds);
    foreach ($stmt->fetchAll() as $tx) {
        $db->prepare("UPDATE listings SET stock_qty = stock_qty + ? WHERE id = ?")
           ->execute([(int) $tx['quantity'], (int) $tx['listing_id']]);
    }
    $upd = $db->prepare("UPDATE transactions SET status = 'cancelled' WHERE id IN ($placeholders)");
    $upd->execute($groupIds);
}

function checkoutMarkGroupEscrow(PDO $db, int $primaryId, int $buyerId): void
{
    $groupIds = checkoutOrderGroupIds($db, $primaryId);
    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $params = $groupIds;
    $params[] = $buyerId;
    $db->prepare("
        UPDATE transactions SET status = 'escrow'
        WHERE id IN ($placeholders) AND buyer_id = ?
    ")->execute($params);
}
