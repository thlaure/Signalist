<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Follow sites without a feed nor a dated sitemap from the links of a page.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed ADD is_read_from_links BOOLEAN DEFAULT FALSE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feed DROP is_read_from_links');
    }
}
