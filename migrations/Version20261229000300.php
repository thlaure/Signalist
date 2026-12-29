<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record which texts people read when they agreed.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_consent ADD text_version VARCHAR(10) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_consent DROP text_version');
    }
}
