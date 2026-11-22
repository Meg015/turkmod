<?php

declare(strict_types=1);

use App\Engine\Scraper\Support\ScraperEngine;

require_once dirname(__DIR__) . '/includes/autoloader.php';

final class ScraperTitleFixture extends ScraperEngine
{
    public function __construct(private string $sourceTitle, private string $translatedTitle = '')
    {
        parent::__construct(['bot_request_delay' => 0, 'bot_deepl_api_key' => 'fixture'], []);
    }

    public function fetchPage(string $url, array $customHeaders = []): ?string
    {
        return '<div class="dervice-dir-raz-1">' . htmlspecialchars($this->sourceTitle, ENT_QUOTES, 'UTF-8') . '</div>';
    }

    public function translateText(string $text, string $sourceLang = 'EN', string $targetLang = 'TR', array $options = []): ?string
    {
        return $this->translatedTitle;
    }
}

$baseUrl = 'https://www.modsgaming.us';
$farmingPath = '/load/farming_simulator_25/objects/selling_buying_stations_v1_0_0_2_1_21_x/198-1-0-122101';
$cases = [
    'source page' => [$farmingPath, 'Selling Buying Stations v1.0.0.2 (1.21.x)', 'Selling Buying Stations'],
    'numeric model and descriptive parentheses' => [$farmingPath, 'John Deere 6030 (EU) V. 2,3,0 [1.21.X]', 'John Deere 6030 (EU)'],
    'unbracketed compatibility suffix' => [$farmingPath, 'Fendt 611/615/LS/LSA - v1.2.3 1.21.x', 'Fendt 611/615/LS/LSA'],
    'compatibility range' => [$farmingPath, 'Vehicle Pack (1.20.x – 1.21.x)', 'Vehicle Pack'],
    'model name without a version suffix' => [$farmingPath, 'Ford 7.3 V8 (EU) 25', 'Ford 7.3 V8 (EU) 25'],
    'translated title' => [$farmingPath, 'Selling Buying Stations v1.0.0.2 (1.21.x)', 'Selling Buying Stations', 'Alım Satım İstasyonları v1.0.0.2 (1.21.x)', 'Alım Satım İstasyonları'],
    'existing truck compatibility' => ['/load/ets2/trucks/example/82-1-0-123', 'Scania 143 v2.0 (1.60)', 'Scania 143 (1.60)'],
    'other ModsGaming games' => ['/load/beamng/vehicles/example/70-1-0-456', 'Vehicle v1.2 (0.38.x)', 'Vehicle v1.2 (0.38.x)'],
];

$failures = 0;
foreach ($cases as $label => $case) {
    [$path, $sourceTitle, $expectedTitle] = $case;
    $translatedTitle = $case[3] ?? '';
    $expectedTranslation = $case[4] ?? '';
    $engine = new ScraperTitleFixture($sourceTitle, $translatedTitle);
    $result = $engine->scrapeUrl($baseUrl . $path, [
        'base_url' => $baseUrl,
        'selectors' => ['title' => '.dervice-dir-raz-1'],
        'settings' => ['translate' => $translatedTitle !== ''],
    ], ['bot_download_images' => '0', 'bot_extract_download_links' => '0']);

    if (!$result['success'] || $result['title'] !== $expectedTitle || $result['translated_title'] !== $expectedTranslation) {
        $failures++;
        fwrite(STDERR, "FAIL {$label}: {$result['title']} | {$result['translated_title']} | {$result['error']}\n");
    }
}

printf("%d/%d scraper title checks passed.\n", count($cases) - $failures, count($cases));
exit($failures > 0 ? 1 : 0);
