<?php

declare(strict_types=1);

function eventsRewardTypeLabels(): array
{
    return [
        'points' => 'Etkinlik Puanı',
        'coupon' => 'Kupon Kodu',
        'discount' => 'İndirim',
        'custom' => 'Özel Ödül',
        'wheel_spin' => 'Çark Hakkı',
        'raffle_entry' => 'Çekiliş Bileti',
    ];
}

function eventsPublicRewardSources(PDO $pdo, array $config, int $userId, array $taskData): array
{
    $sources = array_fill_keys(array_keys(eventsRewardTypeLabels()), []);
    if (!eventsTablesReady($pdo)) {
        return $sources;
    }

    $now = date('Y-m-d H:i:s');
    $balance = (int)$taskData['balance'];
    $wheelEnabled = eventsFeatureGate($config, 'wheel')['enabled'];
    $raffleEnabled = eventsFeatureGate($config, 'raffle')['enabled'];

    if ($wheelEnabled) {
        $wheelRewards = $pdo->query('SELECT name, type, min_user_points, probability, remaining_quantity, is_active
            FROM events_wheel_rewards WHERE is_active = 1 ORDER BY display_order, id')->fetchAll(PDO::FETCH_ASSOC);
        $wheelUrl = eventsPublicUrl('wheel');
        foreach (eventsEligibleWheelRewards($wheelRewards, PHP_INT_MAX) as $reward) {
            $minimum = max((int)$config['wheel_min_points'], (int)$reward['min_user_points']);
            $requirements = ['Çark hakkını kullan. Ödülü çark sonucu belirler.'];
            if ($minimum > 0) {
                $requirements[] = "En az {$minimum} etkinlik puanın olmalı. Mevcut bakiyen {$balance} puan.";
            }
            $sources[$reward['type']][] = [
                'name' => (string)$reward['name'], 'action' => 'Şans Çarkı', 'url' => $wheelUrl,
                'status' => $balance >= $minimum ? 'Aktif' : 'Puan gerekli', 'requirements' => $requirements,
            ];
        }
    }

    if ($raffleEnabled) {
        $raffleItems = $pdo->prepare("SELECT r.name AS raffle_name, r.start_date, r.end_date, r.max_entries_per_user,
            r.status, r.is_active,
            p.name, p.type
            FROM events_raffles r
            JOIN events_raffle_items ri ON ri.raffle_id = r.id
            JOIN events_prize_pool_items p ON p.id = ri.item_id
            WHERE r.is_active = 1 AND r.status = 'active' AND r.end_date >= ?
              AND p.is_active = 1 AND p.remaining_quantity > 0 AND p.weight > 0
            ORDER BY r.start_date, r.end_date, r.id, p.id");
        $raffleItems->execute([$now]);
        $raffleUrl = eventsPublicUrl('raffle');
        foreach ($raffleItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $sources[$item['type']][] = [
                'name' => $item['name'] . ' · ' . $item['raffle_name'], 'action' => 'Çekilişler', 'url' => $raffleUrl,
                'status' => eventsRaffleIsOpen($item, $now) ? 'Aktif' : 'Yakında',
                'requirements' => [
                    'Katılım ' . eventsFormatDateTime($item['start_date']) . ' ile ' . eventsFormatDateTime($item['end_date']) . ' arasında açık.',
                    'En fazla ' . (int)$item['max_entries_per_user'] . ' kez katılabilirsin. Ödül için çekilişte kazanman gerekir.',
                ],
            ];
        }
    }

    if (eventsFeatureGate($config, 'tasks')['enabled']) {
        $taskUrl = eventsPublicUrl('tasks');
        foreach ($taskData['groups'] as $tasks) {
            foreach ($tasks as $task) {
                if ($task['is_claimed']) {
                    continue;
                }
                $amount = in_array($task['reward_type'], ['points', 'wheel_spin', 'raffle_entry'], true) ? ' · ' . $task['reward_label'] : '';
                $requirements = array_map(static fn(array $requirement): string => $requirement['activity_label'] . ' ('
                    . $requirement['progress_count'] . '/' . $requirement['target_count'] . ')', $task['requirements']);
                $requirements[] = 'Tüm hedefler tamamlandığında Görevler sayfasından ödülü al.';
                $sources[$task['reward_type']][] = [
                    'name' => $task['title'] . $amount, 'action' => 'Görevler', 'url' => $taskUrl,
                    'status' => $task['is_completed'] ? 'Teslim alınabilir' : 'Hedef gerekli', 'requirements' => $requirements,
                ];
            }
        }
    }

    if (eventsTasksTablesReady($pdo) && eventsActivityPointsEnabled($config)) {
        $activityRules = $pdo->query('SELECT ar.*, ug.name AS group_name FROM events_activity_rules ar
            LEFT JOIN user_groups ug ON ug.id = ar.required_group_id
            WHERE ar.is_active = 1 AND ar.points > 0 ORDER BY ar.id')->fetchAll(PDO::FETCH_ASSOC);
        $userCreated = $pdo->prepare('SELECT created_at FROM users WHERE id = ?');
        $userCreated->execute([$userId]);
        $account = eventsUserScope($pdo, $userId) + ['created_at' => $userCreated->fetchColumn()];
        $pointsUrl = eventsPublicUrl() . '?tab=points';
        foreach ($activityRules as $rule) {
            if (eventsActivityRuleWindowSkipReason($rule, $now) !== null) {
                continue;
            }
            $sources['points'][] = [
                'name' => $rule['label'] . ' · +' . (int)$rule['points'] . ' puan',
                'action' => 'Puan kazanma yolları', 'url' => $pointsUrl,
                'status' => eventsActivityUserGateSkipReason($rule, $account, $now) === null ? 'Aktif' : 'Hesap koşulu gerekli',
                'requirements' => eventsRewardActivityRequirements($rule),
            ];
        }
    }

    if (eventsTasksTablesReady($pdo) && eventsConfigBool($config, 'events_login_streak_enabled')) {
        $type = $config['events_login_streak_reward_type'];
        if (in_array($type, ['points', 'wheel_spin'], true)) {
            $target = (int)$config['events_login_streak_days'];
            $amount = eventsRewardLabel($type, $config['events_login_streak_reward_value'], (int)$config['events_login_streak_reward_value']);
            $sources[$type][] = [
                'name' => 'Giriş Serisi · ' . $amount, 'action' => 'Genel Bakış', 'url' => eventsPublicUrl(), 'status' => 'Hedef gerekli',
                'requirements' => ["{$target} gün üst üste giriş yap ve her gün Etkinlikler genel bakışını aç."],
            ];
        }
    }

    return $sources;
}

function eventsRewardActivityRequirements(array $rule): array
{
    $requirements = [];
    foreach (['daily_limit' => 'Günlük', 'weekly_limit' => 'Haftalık', 'monthly_limit' => 'Aylık'] as $key => $label) {
        if ((int)$rule[$key] > 0) {
            $requirements[] = "{$label} en fazla " . (int)$rule[$key] . ' kez puan alabilirsin.';
        }
    }
    if ((int)$rule['min_length'] > 0) {
        $requirements[] = 'En az ' . (int)$rule['min_length'] . ' karakter yaz.';
    }
    if ((int)$rule['min_account_age_days'] > 0) {
        $requirements[] = 'Hesabın en az ' . (int)$rule['min_account_age_days'] . ' günlük olmalı.';
    }
    if ((int)$rule['required_group_id'] > 0) {
        $group = (string)$rule['group_name'];
        $requirements[] = $group === '' ? 'Bu işlem için gereken üye grubunda olmalısın.' : "{$group} grubunda olmalısın.";
    }
    if ((int)$rule['requires_approved_subject'] === 1) {
        $requirements[] = 'İçeriğin onaylanmış olması gerekir.';
    }
    if ((int)$rule['allow_self_subject'] === 0) {
        $requirements[] = 'İşlemi başka bir üyenin içeriğinde yap.';
    }
    if ((int)$rule['cooldown_minutes'] > 0) {
        $requirements[] = 'Puan kazandıran işlemler arasında en az ' . (int)$rule['cooldown_minutes'] . ' dakika bekle.';
    }

    $requirements[] = eventsActivityRepeatPolicyDescription($rule['repeat_policy']);
    return $requirements;
}
