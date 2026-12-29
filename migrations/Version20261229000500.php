<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Follow sites without a feed from the pages they list.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed ADD is_read_from_pages BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql("ALTER TABLE feed ADD ignored_pages JSON DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed DROP is_read_from_pages, DROP ignored_pages');
    }
}
