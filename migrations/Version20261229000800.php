<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Goal of the readers, and the articles left out of each email';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD reading_goal VARCHAR(300) DEFAULT NULL');
        $this->addSql('ALTER TABLE organization ADD reading_goal VARCHAR(300) DEFAULT NULL');
        $this->addSql("ALTER TABLE weekly_digest ADD discarded JSON DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE weekly_digest DROP discarded');
        $this->addSql('ALTER TABLE organization DROP reading_goal');
        $this->addSql('ALTER TABLE "user" DROP reading_goal');
    }
}
