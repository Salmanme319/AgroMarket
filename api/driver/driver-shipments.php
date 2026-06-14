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
    if ($role === 'customer') {
        $role = 'consumer';
    }

    $input = json_decode((string)file_get_contents('php://input'), true) ?? [];
    $action = strtolower(trim((string)($input['action'] ?? '')));

    // Enforce driver role for actions other than get_shipment
    if ($action !== 'get_shipment' && $role !== 'driver') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Only drivers can perform this action']);
        exit;
    }

    $driverName = (string)($user['full_name'] ?? 'Driver');

    if ($action === 'list_available') {
        // List shipments where driver_id IS NULL and status is 'preparing'
        $stmt = $pdo->prepare(
            'SELECT 
                s.id AS shipment_id, s.tracking_code, s.status AS shipment_status, s.created_at AS shipment_created_at,
                o.id AS order_id, o.order_code, o.total_amount, o.shipping_fee, o.shipping_address, o.placed_at,
                f.full_name AS farmer_name, f.phone AS farmer_phone, f.address_line AS farmer_address, f.district AS farmer_district, f.division AS farmer_division,
                c.full_name AS consumer_name, c.phone AS consumer_phone
             FROM shipments s
             INNER JOIN orders o ON o.id = s.order_id
             INNER JOIN users f ON f.id = o.farmer_id
             INNER JOIN users c ON c.id = o.consumer_id
             WHERE s.driver_id IS NULL 
               AND s.status = "preparing"
               AND o.status = "pending"
             ORDER BY s.created_at DESC'
        );
        $stmt->execute();
        $rows = $stmt->fetchAll() ?: [];

        $items = [];
        foreach ($rows as $row) {
            // Fetch order items for this order
            $itemsStmt = $pdo->prepare('SELECT product_name_snapshot, qty FROM order_items WHERE order_id = :order_id');
            $itemsStmt->execute([':order_id' => (int)$row['order_id']]);
            $orderItems = $itemsStmt->fetchAll() ?: [];

            $farmerFullAddress = implode(', ', array_filter([
                $row['farmer_address'],
                $row['farmer_district'],
                $row['farmer_division']
            ], static function ($v) { return trim((string)$v) !== ''; }));

            $items[] = [
                'shipment_id' => (int)$row['shipment_id'],
                'tracking_code' => (string)$row['tracking_code'],
                'shipment_status' => (string)$row['shipment_status'],
                'order_id' => (int)$row['order_id'],
                'order_code' => (string)$row['order_code'],
                'total_amount' => (float)$row['total_amount'],
                'shipping_fee' => (float)$row['shipping_fee'],
                'shipping_address' => (string)$row['shipping_address'],
                'placed_at' => (string)$row['placed_at'],
                'farmer_name' => (string)$row['farmer_name'],
                'farmer_phone' => (string)$row['farmer_phone'],
                'farmer_address' => $farmerFullAddress ?: 'Not set',
                'consumer_name' => (string)$row['consumer_name'],
                'consumer_phone' => (string)$row['consumer_phone'],
                'products' => $orderItems,
            ];
        }

        echo json_encode(['ok' => true, 'items' => $items]);
        exit;
    }

    if ($action === 'list_my_shipments') {
        // List shipments assigned to the current driver
        $stmt = $pdo->prepare(
            'SELECT 
                s.id AS shipment_id, s.tracking_code, s.status AS shipment_status, s.created_at AS shipment_created_at,
                o.id AS order_id, o.order_code, o.total_amount, o.shipping_fee, o.shipping_address, o.placed_at,
                f.full_name AS farmer_name, f.phone AS farmer_phone, f.address_line AS farmer_address, f.district AS farmer_district, f.division AS farmer_division,
                c.full_name AS consumer_name, c.phone AS consumer_phone
             FROM shipments s
             INNER JOIN orders o ON o.id = s.order_id
             INNER JOIN users f ON f.id = o.farmer_id
             INNER JOIN users c ON c.id = o.consumer_id
             WHERE s.driver_id = :driver_id
             ORDER BY s.updated_at DESC'
        );
        $stmt->execute([':driver_id' => $userId]);
        $rows = $stmt->fetchAll() ?: [];

        $items = [];
        foreach ($rows as $row) {
            $itemsStmt = $pdo->prepare('SELECT product_name_snapshot, qty FROM order_items WHERE order_id = :order_id');
            $itemsStmt->execute([':order_id' => (int)$row['order_id']]);
            $orderItems = $itemsStmt->fetchAll() ?: [];

            $farmerFullAddress = implode(', ', array_filter([
                $row['farmer_address'],
                $row['farmer_district'],
                $row['farmer_division']
            ], static function ($v) { return trim((string)$v) !== ''; }));

            $items[] = [
                'shipment_id' => (int)$row['shipment_id'],
                'tracking_code' => (string)$row['tracking_code'],
                'shipment_status' => (string)$row['shipment_status'],
                'order_id' => (int)$row['order_id'],
                'order_code' => (string)$row['order_code'],
                'total_amount' => (float)$row['total_amount'],
                'shipping_fee' => (float)$row['shipping_fee'],
                'shipping_address' => (string)$row['shipping_address'],
                'placed_at' => (string)$row['placed_at'],
                'farmer_name' => (string)$row['farmer_name'],
                'farmer_phone' => (string)$row['farmer_phone'],
                'farmer_address' => $farmerFullAddress ?: 'Not set',
                'consumer_name' => (string)$row['consumer_name'],
                'consumer_phone' => (string)$row['consumer_phone'],
                'products' => $orderItems,
            ];
        }

        echo json_encode(['ok' => true, 'items' => $items]);
        exit;
    }

    if ($action === 'claim_shipment') {
        $shipmentId = (int)($input['shipment_id'] ?? 0);
        if ($shipmentId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid shipment ID']);
            exit;
        }

        $pdo->beginTransaction();

        // Check if shipment is unclaimed and exists
        $stmt = $pdo->prepare('SELECT driver_id, status FROM shipments WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $shipmentId]);
        $shipment = $stmt->fetch();

        if (!$shipment) {
            throw new RuntimeException('Shipment not found');
        }

        if ($shipment['driver_id'] !== null) {
            throw new RuntimeException('This shipment has already been claimed by another driver');
        }

        // Claim shipment
        $updateStmt = $pdo->prepare(
            'UPDATE shipments 
             SET driver_id = :driver_id, updated_at = NOW() 
             WHERE id = :id'
        );
        $updateStmt->execute([
            ':driver_id' => $userId,
            ':id' => $shipmentId
        ]);

        // Insert event logging driver assignment
        $eventStmt = $pdo->prepare(
            'INSERT INTO shipment_events (shipment_id, status, location, description) 
             VALUES (:shipment_id, "preparing", "Farmer Shop", :description)'
        );
        $description = "Driver " . $driverName . " accepted delivery request and is routing to farmer pickup location.";
        $eventStmt->execute([
            ':shipment_id' => $shipmentId,
            ':description' => $description
        ]);

        $pdo->commit();

        echo json_encode(['ok' => true, 'message' => 'Delivery request claimed successfully!']);
        exit;
    }

    if ($action === 'get_shipment') {
        $shipmentId = (int)($input['shipment_id'] ?? 0);
        if ($shipmentId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid shipment ID']);
            exit;
        }

        $stmt = $pdo->prepare(
            'SELECT 
                s.id AS shipment_id, s.tracking_code, s.status AS shipment_status, s.created_at AS shipment_created_at,
                s.estimated_delivery, s.shipped_at, s.delivered_at, s.current_location, s.notes, s.driver_id,
                o.id AS order_id, o.order_code, o.total_amount, o.shipping_fee, o.shipping_address, o.placed_at,
                o.consumer_id, o.farmer_id,
                f.full_name AS farmer_name, f.phone AS farmer_phone, f.address_line AS farmer_address, f.district AS farmer_district, f.division AS farmer_division,
                c.full_name AS consumer_name, c.phone AS consumer_phone, c.id AS consumer_id
             FROM shipments s
             INNER JOIN orders o ON o.id = s.order_id
             INNER JOIN users f ON f.id = o.farmer_id
             INNER JOIN users c ON c.id = o.consumer_id
             WHERE s.id = :id 
             LIMIT 1'
        );
        $stmt->execute([':id' => $shipmentId]);
        $row = $stmt->fetch();

        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'Shipment not found']);
            exit;
        }

        // Verify role-based association
        $isDriverOrUnassigned = ($role === 'driver' && ($row['driver_id'] === null || (int)$row['driver_id'] === $userId));
        $isCustomer = ($role === 'consumer' && (int)$row['consumer_id'] === $userId);
        $isFarmer = ($role === 'farmer' && (int)$row['farmer_id'] === $userId);
        $isAdmin = ($role === 'admin');

        if (!$isDriverOrUnassigned && !$isCustomer && !$isFarmer && !$isAdmin) {
            echo json_encode(['ok' => false, 'message' => 'Access denied']);
            exit;
        }

        // Get order items
        $itemsStmt = $pdo->prepare('SELECT product_name_snapshot, qty, unit_price, line_total FROM order_items WHERE order_id = :order_id');
        $itemsStmt->execute([':order_id' => (int)$row['order_id']]);
        $orderItems = $itemsStmt->fetchAll() ?: [];

        // Get shipment timeline events
        $eventsStmt = $pdo->prepare('SELECT status, location, description, event_at FROM shipment_events WHERE shipment_id = :sid ORDER BY event_at DESC');
        $eventsStmt->execute([':sid' => $shipmentId]);
        $events = $eventsStmt->fetchAll() ?: [];

        $farmerFullAddress = implode(', ', array_filter([
            $row['farmer_address'],
            $row['farmer_district'],
            $row['farmer_division']
        ], static function ($v) { return trim((string)$v) !== ''; }));

        echo json_encode([
            'ok' => true,
            'shipment' => [
                'shipment_id' => (int)$row['shipment_id'],
                'tracking_code' => (string)$row['tracking_code'],
                'shipment_status' => (string)$row['shipment_status'],
                'estimated_delivery' => (string)($row['estimated_delivery'] ?? ''),
                'shipped_at' => (string)($row['shipped_at'] ?? ''),
                'delivered_at' => (string)($row['delivered_at'] ?? ''),
                'current_location' => (string)($row['current_location'] ?? ''),
                'notes' => (string)($row['notes'] ?? ''),
                'created_at' => (string)$row['shipment_created_at'],
                'order_id' => (int)$row['order_id'],
                'order_code' => (string)$row['order_code'],
                'total_amount' => (float)$row['total_amount'],
                'shipping_fee' => (float)$row['shipping_fee'],
                'shipping_address' => (string)$row['shipping_address'],
                'placed_at' => (string)$row['placed_at'],
                'farmer_name' => (string)$row['farmer_name'],
                'farmer_phone' => (string)$row['farmer_phone'],
                'farmer_address' => $farmerFullAddress ?: 'Not set',
                'consumer_name' => (string)$row['consumer_name'],
                'consumer_phone' => (string)$row['consumer_phone'],
                'consumer_id' => (int)$row['consumer_id'],
                'products' => $orderItems,
                'events' => $events,
            ]
        ]);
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
