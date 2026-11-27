<?php

declare(strict_types=1);

use App\Core\Database\Migration;

return new class implements Migration
{
    public function name(): string
    {
        return '2026_11_23_0002_allow_event_reward_sources';
    }

    public function up(PDO $pdo): void
    {
        $ledgerSource = $pdo->query("SHOW COLUMNS FROM events_point_ledger WHERE Field = 'source_type'")->fetch(PDO::FETCH_ASSOC);
        if (!str_contains((string)($ledgerSource['Type'] ?? ''), "'wheel'")) {
            $pdo->exec("ALTER TABLE events_point_ledger
                MODIFY COLUMN source_type ENUM('activity','task','admin','reversal','wheel') NOT NULL DEFAULT 'activity'");
        }

        $entryType = $pdo->query("SHOW COLUMNS FROM events_raffle_entries WHERE Field = 'entry_type'")->fetch(PDO::FETCH_ASSOC);
        if (!str_contains((string)($entryType['Type'] ?? ''), "'automatic'")) {
            $pdo->exec("ALTER TABLE events_raffle_entries
                MODIFY COLUMN entry_type ENUM('manual','admin','automatic') NOT NULL DEFAULT 'manual'");
        }
    }

    public function down(PDO $pdo): void
    {
        throw new RuntimeException('Çark puan kayıtları ve otomatik çekiliş biletleri korunur.');
    }
};
