<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    private const BASE_URL = 'https://www.modsgaming.us';

    public function name(): string
    {
        return '2026_11_22_0026_add_modsgaming_scraper_source';
    }

    public function up(PDO $pdo): void
    {
        $siteId = $this->siteId($pdo);
        $insertMapping = $pdo->prepare(
            "INSERT INTO bot_category_mappings
                (bot_site_id, remote_category_name, remote_category_url, local_category_id, status, created_at, updated_at)
             SELECT ?, ?, ?, c.id, 'active', NOW(), NOW()
             FROM categories c
             WHERE c.slug = ? AND c.status = 'active'
               AND NOT EXISTS (
                   SELECT 1 FROM bot_category_mappings
                   WHERE bot_site_id = ? AND remote_category_url = ?
               )"
        );

        $mappings = [
            ['BeamNG.drive', '/load/beamng/70', 'beamng-drive-modlari'],
            ['Euro Truck Simulator 2', '/load/ets2/50', 'ets-2-modlari'],
            ['American Truck Simulator', '/load/ats/60', 'american-truck-simulator-modlari'],
            ['City Car Driving', '/load/city_car_driving/97', 'city-car-driving-modlari'],
            ['SpinTires', '/load/spintires/1', 'spintires-modlari'],
            ['SpinTires: MudRunner', '/load/mudrunner/85', 'spintires-mudrunner-modlari'],
        ];

        foreach ($mappings as [$name, $path, $categorySlug]) {
            $url = self::BASE_URL . $path;
            $insertMapping->execute([$siteId, $name, $url, $categorySlug, $siteId, $url]);
        }
    }

    public function down(PDO $pdo): void
    {
        throw new RuntimeException('ModsGaming source and its import history are not reverted automatically.');
    }

    private function siteId(PDO $pdo): int
    {
        $findSite = $pdo->prepare(
            "SELECT id FROM bot_sites
             WHERE TRIM(TRAILING '/' FROM base_url) IN (?, ?, ?, ?)
             ORDER BY id LIMIT 1 FOR UPDATE"
        );
        $findSite->execute([self::BASE_URL, 'https://modsgaming.us', 'http://www.modsgaming.us', 'http://modsgaming.us']);
        $siteId = $findSite->fetchColumn();
        if ($siteId !== false) {
            return (int) $siteId;
        }

        $selectors = [
            'topic_list' => '#content table.vidmattable',
            'topic_link' => 'a.vidmattit',
            'title' => '#content .dervice-dir-raz-1',
            'content' => '#content table.eBlock td.eText, #content table.eBlock td.eMessage',
            'images' => '#content table.screened a.ulightbox, #content table.eBlock td.eText img, #content table.eBlock td.eMessage img',
            'download_links' => '#content a.filedowl-a',
            'pagination' => '#content a.swchItem-next',
        ];
        $settings = [
            'max_images' => 8,
            'translate' => true,
            'source_lang' => 'EN',
            'target_lang' => 'TR',
            'site_default_status' => 'draft',
            'detect_author_enabled' => true,
            'allowed_image_domains' => 'modsgaming.us',
        ];

        $insertSite = $pdo->prepare(
            "INSERT INTO bot_sites (name, slug, base_url, status, selectors, settings, created_at, updated_at)
             VALUES (?, ?, ?, 'active', ?, ?, NOW(), NOW())"
        );
        $insertSite->execute([
            'ModsGaming.us',
            'modsgaming',
            self::BASE_URL,
            json_encode($selectors, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            json_encode($settings, JSON_THROW_ON_ERROR),
        ]);

        return (int) $pdo->lastInsertId();
    }
};
