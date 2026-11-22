<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    public function name(): string
    {
        return '2026_11_22_0030_add_scraper_source_publish_date';
    }

    public function up(PDO $pdo): void
    {
        $column = $pdo->query("SHOW COLUMNS FROM bot_imports WHERE Field = 'source_published_at'");
        if (!$column->fetch()) {
            $pdo->exec('ALTER TABLE bot_imports ADD COLUMN source_published_at DATETIME NULL');
        }
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('ALTER TABLE bot_imports DROP COLUMN source_published_at');
    }
};
