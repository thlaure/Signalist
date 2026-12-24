<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let people and teams change their reading screen in their own words, and try it before keeping it.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE screen (id UUID NOT NULL, owner_id UUID DEFAULT NULL, organization_id UUID DEFAULT NULL, words TEXT NOT NULL, base TEXT DEFAULT NULL, code TEXT DEFAULT NULL, error VARCHAR(300) DEFAULT NULL, status VARCHAR(20) NOT NULL, attempts INT NOT NULL, requested_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_screen_owner ON screen (owner_id)');
        $this->addSql('CREATE INDEX idx_screen_organization ON screen (organization_id)');
        $this->addSql('ALTER TABLE screen ADD CONSTRAINT fk_screen_owner FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE screen ADD CONSTRAINT fk_screen_organization FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        foreach (['id' => 'uuid', 'owner_id' => 'uuid', 'organization_id' => 'uuid', 'requested_at' => 'datetime_immutable'] as $column => $type) {
            $this->addSql("COMMENT ON COLUMN screen.{$column} IS '(DC2Type:{$type})'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE screen');
    }
}
