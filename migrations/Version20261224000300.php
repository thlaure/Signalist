<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Queue each source at most once per crawl window, and store why a source failed as a code.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed ADD error_code VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE feed ADD crawl_dispatched_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN feed.crawl_dispatched_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("UPDATE feed SET error_code = 'unreachable' WHERE status = 'error'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed DROP crawl_dispatched_at');
        $this->addSql('ALTER TABLE feed DROP error_code');
    }
}
