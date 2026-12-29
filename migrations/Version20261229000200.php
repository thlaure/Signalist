<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the articles people have read with their account, not only in their browser.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE weekly_digest ADD read_urls JSON DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE weekly_digest DROP read_urls');
    }
}
