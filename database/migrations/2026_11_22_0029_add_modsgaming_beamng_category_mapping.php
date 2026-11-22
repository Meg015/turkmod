<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    private const CATEGORY_URL = 'https://www.modsgaming.us/load/beamng/70';

    public function name(): string
    {
        return '2026_11_22_0029_add_modsgaming_beamng_category_mapping';
    }

    public function up(PDO $pdo): void
    {
        $siteId = (int) $pdo->query(
            "SELECT id FROM bot_sites
             WHERE TRIM(TRAILING '/' FROM base_url) IN (
                 'https://www.modsgaming.us', 'https://modsgaming.us', 'http://www.modsgaming.us', 'http://modsgaming.us'
             )
             ORDER BY (slug = 'modsgaming') DESC, id LIMIT 1 FOR UPDATE"
        )->fetchColumn();
        $categoryId = (int) $pdo->query(
            "SELECT id FROM categories WHERE slug = 'beamng-drive-modlari' AND status = 'active'"
        )->fetchColumn();
        if ($siteId <= 0 || $categoryId <= 0) {
            throw new RuntimeException('ModsGaming source or active BeamNG.drive category is missing.');
        }

        $existing = $pdo->prepare('SELECT id FROM bot_category_mappings WHERE bot_site_id = ? AND remote_category_url = ? LIMIT 1');
        $existing->execute([$siteId, self::CATEGORY_URL]);
        $mappingId = (int) $existing->fetchColumn();
        if ($mappingId > 0) {
            $pdo->prepare("UPDATE bot_category_mappings SET local_category_id = ?, status = 'active', updated_at = NOW() WHERE id = ?")
                ->execute([$categoryId, $mappingId]);
            return;
        }

        $pdo->prepare(
            "INSERT INTO bot_category_mappings
                (bot_site_id, remote_category_name, remote_category_url, local_category_id, status, created_at, updated_at)
             VALUES (?, 'BeamNG.drive', ?, ?, 'active', NOW(), NOW())"
        )->execute([$siteId, self::CATEGORY_URL, $categoryId]);
    }

    public function down(PDO $pdo): void
    {
        throw new RuntimeException('The ModsGaming BeamNG.drive mapping is not reverted automatically.');
    }
};
