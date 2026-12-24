<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let people and teams shape their digest in their own words, and try it before keeping it.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD digest_recipe JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE organization ADD digest_recipe JSON DEFAULT NULL');
        $this->addSql('CREATE TABLE recipe_draft (id UUID NOT NULL, owner_id UUID NOT NULL, organization_id UUID DEFAULT NULL, words TEXT NOT NULL, status VARCHAR(20) NOT NULL, recipe JSON DEFAULT NULL, preview JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_recipe_draft_owner ON recipe_draft (owner_id)');
        $this->addSql('CREATE INDEX idx_recipe_draft_organization ON recipe_draft (organization_id)');
        $this->addSql('ALTER TABLE recipe_draft ADD CONSTRAINT fk_recipe_draft_owner FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE recipe_draft ADD CONSTRAINT fk_recipe_draft_organization FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        foreach (['id' => 'uuid', 'owner_id' => 'uuid', 'organization_id' => 'uuid', 'created_at' => 'datetime_immutable'] as $column => $type) {
            $this->addSql("COMMENT ON COLUMN recipe_draft.{$column} IS '(DC2Type:{$type})'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recipe_draft');
        $this->addSql('ALTER TABLE organization DROP digest_recipe');
        $this->addSql('ALTER TABLE "user" DROP digest_recipe');
    }
}
