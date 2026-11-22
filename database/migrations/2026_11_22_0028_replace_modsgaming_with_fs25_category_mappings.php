<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    private const BASE_URL = 'https://www.modsgaming.us';
    private const MAPPINGS = [
        181 => ['Tractors', 'fs25-traktor-modlari'],
        182 => ['Combines', 'fs25-bicerdover-modlari'],
        183 => ['Cutters', 'fs25-bicerdover-modlari'],
        184 => ['Trucks', 'fs-25-kamyon-araba-modlari'],
        185 => ['Cars', 'fs-25-kamyon-araba-modlari'],
        186 => ['Forklifts & Excavators', 'fs-25-arac-modlari'],
        187 => ['Forestry Equipment', 'fs-25-arac-modlari'],
        188 => ['Trailers', 'fs25-romork-modlari'],
        189 => ['Seeders', 'fs-25-arac-modlari'],
        190 => ['Cultivators', 'fs-25-arac-modlari'],
        191 => ['Plow', 'fs-25-arac-modlari'],
        192 => ['Balers', 'fs-25-arac-modlari'],
        193 => ['Mowers', 'fs-25-arac-modlari'],
        194 => ['Tedders', 'fs-25-arac-modlari'],
        195 => ['Manure Spreader', 'fs-25-arac-modlari'],
        196 => ['Sprayers', 'fs-25-arac-modlari'],
        197 => ['Feeding Technology', 'fs-25-arac-modlari'],
        198 => ['Objects', 'fs-25-bina-obje-nesne-modlari'],
        200 => ['Maps', 'fs-25-harita-modlari'],
        201 => ['Others Modifications', 'fs-25-diger-modlar'],
    ];

    public function name(): string
    {
        return '2026_11_22_0028_replace_modsgaming_with_fs25_category_mappings';
    }

    public function up(PDO $pdo): void
    {
        $siteQuery = $pdo->prepare(
            "SELECT id FROM bot_sites
             WHERE TRIM(TRAILING '/' FROM base_url) IN (?, ?, ?, ?)
             ORDER BY (slug = 'modsgaming') DESC, id LIMIT 1 FOR UPDATE"
        );
        $siteQuery->execute([self::BASE_URL, 'https://modsgaming.us', 'http://www.modsgaming.us', 'http://modsgaming.us']);
        $siteId = (int) $siteQuery->fetchColumn();
        if ($siteId <= 0) {
            throw new RuntimeException('ModsGaming scraper source is missing.');
        }

        $categoryIds = $pdo->query(
            "SELECT c.slug, c.id FROM categories c
             JOIN categories p ON p.id = c.parent_id
             WHERE p.slug = 'farming-simulator-2025' AND c.status = 'active'"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (self::MAPPINGS as [, $slug]) {
            if (!isset($categoryIds[$slug])) {
                throw new RuntimeException('Active local FS25 category is missing: ' . $slug);
            }
        }

        $existingQuery = $pdo->prepare(
            'SELECT remote_category_url, id FROM bot_category_mappings WHERE bot_site_id = ? ORDER BY id DESC FOR UPDATE'
        );
        $existingQuery->execute([$siteId]);
        $existingByUrl = $existingQuery->fetchAll(PDO::FETCH_KEY_PAIR);
        $insert = $pdo->prepare(
            "INSERT INTO bot_category_mappings
                (bot_site_id, remote_category_name, remote_category_url, local_category_id, title_prefix, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'FS25 -', 'active', NOW(), NOW())"
        );
        $update = $pdo->prepare(
            "UPDATE bot_category_mappings
             SET remote_category_name = ?, local_category_id = ?, title_prefix = 'FS25 -', status = 'active', updated_at = NOW()
             WHERE id = ?"
        );

        $keepIds = [];
        foreach (self::MAPPINGS as $remoteId => [$name, $slug]) {
            $url = self::BASE_URL . '/load/' . $remoteId;
            if (isset($existingByUrl[$url])) {
                $id = (int) $existingByUrl[$url];
                $update->execute([$name, $categoryIds[$slug], $id]);
            } else {
                $insert->execute([$siteId, $name, $url, $categoryIds[$slug]]);
                $id = (int) $pdo->lastInsertId();
            }
            $keepIds[] = $id;
        }

        $placeholders = implode(', ', array_fill(0, count($keepIds), '?'));
        $delete = $pdo->prepare("DELETE FROM bot_category_mappings WHERE bot_site_id = ? AND id NOT IN ($placeholders)");
        $delete->execute([$siteId, ...$keepIds]);
    }

    public function down(PDO $pdo): void
    {
        throw new RuntimeException('Previous ModsGaming category mappings are not restored automatically.');
    }
};
