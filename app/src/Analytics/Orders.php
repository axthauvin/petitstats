<?php

declare(strict_types=1);

namespace Petitstats\Analytics;

use Petitstats\Database\DatabaseConnection;

/** Orders sent with `petitstats.revenue()`, which the dashboard can take back (a test purchase, a refund). */
final class Orders
{
    /**
     * Deletes an order: the event with this id, and the copies of it sent
     * with the same `order_id` (when the confirmation page was reloaded),
     * which would otherwise count in its place. The rest of the visit stays.
     *
     * @return int the number of events deleted, 0 when no order has this id
     */
    public static function delete(DatabaseConnection $db, int $id): int
    {
        $find = $db->prepare("SELECT action FROM user_activity WHERE id = :id AND json_extract(action, '$.data._ml_revenue') IS NOT NULL");
        if (!$find) {
            return 0;
        }
        $find->bindValue(':id', $id, SQLITE3_INTEGER);
        $result = $find->execute();
        $row = $result ? $result->fetchArray(SQLITE3_ASSOC) : false;
        if (!$row) {
            return 0;
        }
        $data = json_decode((string) $row['action'], true)['data'] ?? [];
        $orderId = is_array($data) && is_scalar($data['order_id'] ?? null) ? (string) $data['order_id'] : '';

        if ($orderId === '') {
            $delete = $db->prepare('DELETE FROM user_activity WHERE id = :id');
            $delete->bindValue(':id', $id, SQLITE3_INTEGER);
        } else {
            $delete = $db->prepare("DELETE FROM user_activity WHERE json_extract(action, '$.data._ml_revenue') IS NOT NULL
                AND CAST(json_extract(action, '$.data.order_id') AS TEXT) = :order_id");
            $delete->bindValue(':order_id', $orderId, SQLITE3_TEXT);
        }
        if (!$delete || !$delete->execute()) {
            return 0;
        }
        return $db->changes();
    }
}
