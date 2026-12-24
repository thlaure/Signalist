<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember when a source was last quoted in a digest, and allow one first digest next to the weekly ones.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed ADD last_digest_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN feed.last_digest_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("ALTER TABLE weekly_digest ADD kind VARCHAR(10) DEFAULT 'weekly' NOT NULL");
        $this->addSql('CREATE UNIQUE INDEX uniq_digest_owner_kind_period ON weekly_digest (owner_id, kind, period)');
        $this->addSql('DROP INDEX uniq_digest_owner_period');
    }

    public function down(Schema $schema): void
    {
        // First digests did not exist before, and one may share its date with a weekly edition.
        $this->addSql("DELETE FROM weekly_digest WHERE kind = 'first'");
        $this->addSql('CREATE UNIQUE INDEX uniq_digest_owner_period ON weekly_digest (owner_id, period)');
        $this->addSql('DROP INDEX uniq_digest_owner_kind_period');
        $this->addSql('ALTER TABLE weekly_digest DROP kind');
        $this->addSql('ALTER TABLE feed DROP last_digest_at');
    }
}
