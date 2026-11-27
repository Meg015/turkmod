<?php

declare(strict_types=1);

require_once __DIR__ . '/_api.php';
global $pdo, $baseUri;

eventsApiMethod(['GET']);
eventsApiRequireAuth();
eventsApiEnsureReady($pdo, 'events');

$sortBy = (string)($_GET['sort_by'] ?? 'total_spins');
if (!in_array($sortBy, ['total_spins', 'total_wins', 'total_points'], true)) {
    $sortBy = 'total_spins';
}

$orderExpr = match ($sortBy) {
    'total_wins' => 'total_wins DESC',
    'total_points' => 'total_points DESC',
    default => 'total_spins DESC',
};

$stmt = $pdo->query("SELECT u.id AS user_id, u.username AS username,
        COALESCE(spins.total_spins, 0) AS total_spins,
        COALESCE(rewards.total_wins, 0) AS total_wins,
        COALESCE(rewards.total_points, 0) AS total_points
    FROM users u
    LEFT JOIN (
        SELECT user_id, COUNT(*) AS total_spins
        FROM events_wheel_spins
        GROUP BY user_id
    ) spins ON spins.user_id = u.id
    LEFT JOIN (
        SELECT user_id, COUNT(*) AS total_wins,
            SUM(CASE WHEN reward_type = 'points' THEN CAST(reward_value AS UNSIGNED) ELSE 0 END) AS total_points
        FROM events_user_rewards
        GROUP BY user_id
    ) rewards ON rewards.user_id = u.id
    WHERE u.deleted_at IS NULL
    ORDER BY {$orderExpr}, u.id ASC
    LIMIT 50");

sendSuccess('Etkinlik leaderboard.', ['data' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []]);
