<?php

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'message' => 'Please login first',
    ]);
    exit;
}

try {
    // Verify user is driver
    $userStmt = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $userId]);
    $user = $userStmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'message' => 'User not found or inactive',
        ]);
        exit;
    }

    $role = strtolower(trim((string)($user['role'] ?? '')));
    if ($role !== 'driver') {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'message' => 'Only drivers can access this data',
        ]);
        exit;
    }

    // Get active assignments (assigned, claimed, but not yet delivered)
    $activeStmt = $pdo->prepare(
        'SELECT COUNT(*) AS active_count
         FROM shipments
         WHERE driver_id = :driver_id
           AND status <> "delivered"'
    );
    $activeStmt->execute([':driver_id' => $userId]);
    $activeCount = (int)($activeStmt->fetch()['active_count'] ?? 0);

    // Get completed deliveries
    $completedStmt = $pdo->prepare(
        'SELECT COUNT(*) AS completed_count
         FROM shipments
         WHERE driver_id = :driver_id
           AND status = "delivered"'
    );
    $completedStmt->execute([':driver_id' => $userId]);
    $completedCount = (int)($completedStmt->fetch()['completed_count'] ?? 0);

    // Get transit earnings (sum of shipping fees for all delivered shipments by this driver)
    $earningsStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(o.shipping_fee), 0) AS total_earnings
         FROM shipments s
         INNER JOIN orders o ON o.id = s.order_id
         WHERE s.driver_id = :driver_id
           AND s.status = "delivered"'
    );
    $earningsStmt->execute([':driver_id' => $userId]);
    $totalEarnings = (float)($earningsStmt->fetch()['total_earnings'] ?? 0.0);

    echo json_encode([
        'ok' => true,
        'stats' => [
            'active_assignments' => $activeCount,
            'completed_trips' => $completedCount,
            'transit_earnings' => $totalEarnings,
            'rating' => 5.0,
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Failed to load driver stats: ' . $e->getMessage(),
    ]);
}
