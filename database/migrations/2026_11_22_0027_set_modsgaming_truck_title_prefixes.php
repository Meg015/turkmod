<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    public function name(): string
    {
        return '2026_11_22_0027_set_modsgaming_truck_title_prefixes';
    }

    public function up(PDO $pdo): void
    {
        $update = $pdo->prepare(
            "UPDATE bot_category_mappings m
             JOIN bot_sites s ON s.id = m.bot_site_id
             SET m.title_prefix = ?, m.updated_at = NOW()
             WHERE TRIM(TRAILING '/' FROM s.base_url) IN (
                 'https://www.modsgaming.us', 'https://modsgaming.us', 'http://www.modsgaming.us', 'http://modsgaming.us'
             ) AND m.remote_category_url = ? AND TRIM(m.title_prefix) = ''"
        );
        $update->execute(['ETS2 -', 'https://www.modsgaming.us/load/ets2/50']);
        $update->execute(['ATS -', 'https://www.modsgaming.us/load/ats/60']);
    }

    public function down(PDO $pdo): void
    {
        throw new RuntimeException('ModsGaming title prefix settings are not reverted automatically.');
    }
};
