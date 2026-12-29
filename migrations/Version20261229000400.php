<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let people and teams choose the day and hour of their email, and say which articles were useful.';
    }

    public function up(Schema $schema): void
    {
        foreach (['"user"' => 'user', 'organization' => 'organization'] as $table => $name) {
            $this->addSql("ALTER TABLE {$table} ADD delivery_day SMALLINT DEFAULT 1 NOT NULL");
            $this->addSql("ALTER TABLE {$table} ADD delivery_hour SMALLINT DEFAULT 8 NOT NULL");
            $this->addSql("ALTER TABLE {$table} ADD delivery_timezone VARCHAR(64) DEFAULT 'Europe/Paris' NOT NULL");
            $this->addSql("ALTER TABLE {$table} ADD next_digest_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL");
            // Next Monday, 8:00 in Paris.
            $this->addSql("UPDATE {$table} SET next_digest_at = (date_trunc('week', NOW() AT TIME ZONE 'Europe/Paris' - INTERVAL '8 hours') + INTERVAL '7 days 8 hours') AT TIME ZONE 'Europe/Paris' AT TIME ZONE 'UTC'");
            $this->addSql("ALTER TABLE {$table} ALTER next_digest_at DROP DEFAULT");
            $this->addSql("ALTER TABLE {$table} ALTER next_digest_at SET NOT NULL");
            $this->addSql("CREATE INDEX idx_{$name}_next_digest ON {$table} (next_digest_at)");
        }
        $this->addSql('ALTER TABLE weekly_digest ADD cutoff_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("UPDATE weekly_digest SET cutoff_at = period::date + INTERVAL '8 hours' WHERE kind = 'weekly'");
        $this->addSql("ALTER TABLE weekly_digest ADD useful_urls JSON DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE weekly_digest ADD useless_urls JSON DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE weekly_digest DROP cutoff_at, DROP useful_urls, DROP useless_urls');
        foreach (['"user"', 'organization'] as $table) {
            $this->addSql("ALTER TABLE {$table} DROP delivery_day, DROP delivery_hour, DROP delivery_timezone, DROP next_digest_at");
        }
    }
}
