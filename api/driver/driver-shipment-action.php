<?php

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please login first']);
    exit;
}

try {
    // Verify user is driver
    $userStmt = $pdo->prepare('SELECT role, is_active, full_name FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $userId]);
    $user = $userStmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'User not found or inactive']);
        exit;
    }

    $role = strtolower(trim((string)($user['role'] ?? '')));
    if ($role !== 'driver') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Only drivers can perform this action']);
        exit;
    }

    $driverName = (string)($user['full_name'] ?? 'Driver');

    $input = json_decode((string)file_get_contents('php://input'), true) ?? [];
    $action = strtolower(trim((string)($input['action'] ?? '')));
    $shipmentId = (int)($input['shipment_id'] ?? 0);

    if ($shipmentId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid shipment ID']);
        exit;
    }

    // Verify driver owns the shipment
    $verifyStmt = $pdo->prepare('SELECT id, order_id, status FROM shipments WHERE id = :id AND driver_id = :driver_id LIMIT 1');
    $verifyStmt->execute([':id' => $shipmentId, ':driver_id' => $userId]);
    $shipment = $verifyStmt->fetch();

    if (!$shipment) {
        echo json_encode(['ok' => false, 'message' => 'Shipment not found or unauthorized']);
        exit;
    }

    $orderId = (int)$shipment['order_id'];

    if ($action === 'confirm_route') {
        $pdo->beginTransaction();

        $eventStmt = $pdo->prepare(
            'INSERT INTO shipment_events (shipment_id, status, location, description) 
             VALUES (:shipment_id, "preparing", "Farmer Shop", :description)'
        );
        $description = "Driver confirmed fastest delivery route to destination. Preparing package dispatch.";
        $eventStmt->execute([
            ':shipment_id' => $shipmentId,
            ':description' => $description
        ]);

        $pdo->commit();

        echo json_encode(['ok' => true, 'message' => 'Route confirmed and logged successfully!']);
        exit;
    }

    if ($action === 'confirm_pickup') {
        $estimatedDelivery = trim((string)($input['estimated_delivery'] ?? ''));
        if ($estimatedDelivery === '') {
            $estimatedDelivery = date('Y-m-d', strtotime('+2 days'));
        }

        $pdo->beginTransaction();

        // Update shipment status to in_transit
        $updateStmt = $pdo->prepare(
            'UPDATE shipments 
             SET status = "in_transit", shipped_at = NOW(), estimated_delivery = :estimated_delivery, current_location = "Farmer Shop", updated_at = NOW() 
             WHERE id = :id'
        );
        $updateStmt->execute([
            ':estimated_delivery' => $estimatedDelivery,
            ':id' => $shipmentId
        ]);

        // Log timeline event
        $eventStmt = $pdo->prepare(
            'INSERT INTO shipment_events (shipment_id, status, location, description) 
             VALUES (:shipment_id, "in_transit", "Farmer Shop", :description)'
        );
        $description = "Driver picked up goods from farmer location and is transit bound. Estimated Delivery: " . $estimatedDelivery;
        $eventStmt->execute([
            ':shipment_id' => $shipmentId,
            ':description' => $description
        ]);

        // Update order status to to_receive
        $orderStmt = $pdo->prepare('UPDATE orders SET status = "to_receive" WHERE id = :order_id');
        $orderStmt->execute([':order_id' => $orderId]);

        $pdo->commit();

        echo json_encode(['ok' => true, 'message' => 'Pickup confirmed! Shipment is now in transit.']);
        exit;
    }

    if ($action === 'update_status') {
        $newStatus = strtolower(trim((string)($input['status'] ?? '')));
        $location = trim((string)($input['location'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));

        $allowedStatuses = ['shipped', 'in_transit', 'sorting_center', 'on_the_way', 'delivered'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            echo json_encode(['ok' => false, 'message' => 'Invalid status code']);
            exit;
        }

        $pdo->beginTransaction();

        // Map status code for database ENUM compatibility
        $dbStatus = $newStatus;
        if ($newStatus === 'sorting_center') {
            $dbStatus = 'in_transit';
        } elseif ($newStatus === 'on_the_way') {
            $dbStatus = 'out_for_delivery';
        }

        // Update shipment
        $updateFields = ['status = :status', 'current_location = :location', 'updated_at = NOW()'];
        $params = [
            ':status' => $dbStatus,
            ':location' => $location ?: 'In Transit',
            ':id' => $shipmentId
        ];

        if ($notes !== '') {
            $updateFields[] = 'notes = :notes';
            $params[':notes'] = $notes;
        }

        if ($newStatus === 'delivered') {
            $updateFields[] = 'delivered_at = NOW()';
        }

        $updateQuery = 'UPDATE shipments SET ' . implode(', ', $updateFields) . ' WHERE id = :id';
        $updateShipStmt = $pdo->prepare($updateQuery);
        $updateShipStmt->execute($params);

        // Map event description
        $statusLabels = [
            'shipped' => 'Package shipped from hub',
            'in_transit' => 'Package in transit',
            'sorting_center' => 'Arrived at sorting facility center',
            'on_the_way' => 'Out for delivery, driver is on the way to recipient',
            'delivered' => 'Package delivered successfully to recipient'
        ];
        $description = $statusLabels[$newStatus] ?? 'Shipment status updated';
        if ($notes !== '') {
            $description .= ' — ' . $notes;
        }

        $eventStmt = $pdo->prepare(
            'INSERT INTO shipment_events (shipment_id, status, location, description) 
             VALUES (:shipment_id, :status, :location, :description)'
        );
        $eventStmt->execute([
            ':shipment_id' => $shipmentId,
            ':status' => $newStatus,
            ':location' => $location ?: 'Transit Hub',
            ':description' => $description
        ]);

        // If delivered, update order status to completed and payment to received
        if ($newStatus === 'delivered') {
            $orderStmt = $pdo->prepare(
                'UPDATE orders 
                 SET status = "completed", payment_status = "received", updated_at = NOW() 
                 WHERE id = :order_id'
            );
            $orderStmt->execute([':order_id' => $orderId]);
        }

        $pdo->commit();

        echo json_encode(['ok' => true, 'message' => 'Shipment status updated successfully!', 'status' => $newStatus]);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
