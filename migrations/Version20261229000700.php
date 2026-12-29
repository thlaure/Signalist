<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember when an account was last used, to erase those left for two years.';
    }

    public function up(Schema $schema): void
    {
        // Nobody knows when the existing accounts were last used: their two years start now.
        $this->addSql('ALTER TABLE "user" ADD last_active_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE "user" ADD inactivity_warned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP last_active_at, DROP inactivity_warned_at');
    }
}
