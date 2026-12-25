<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000350 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Find an account by its email address, whatever the case, without reading the whole table.';
    }

    public function up(Schema $schema): void
    {
        // Not unique: older accounts may differ by case only.
        $this->addSql('CREATE INDEX idx_user_email_lower ON "user" (LOWER(email))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_user_email_lower');
    }
}
