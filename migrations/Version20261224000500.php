<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keys that let the AI agents of a user read their digests. Only a hash of each key is stored.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE agent_key (id UUID NOT NULL, owner_id UUID NOT NULL, name VARCHAR(60) NOT NULL, token_hash VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_agent_key_token_hash ON agent_key (token_hash)');
        $this->addSql('CREATE INDEX idx_agent_key_owner ON agent_key (owner_id)');
        $this->addSql('ALTER TABLE agent_key ADD CONSTRAINT fk_agent_key_owner FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        foreach (['id' => 'uuid', 'owner_id' => 'uuid', 'created_at' => 'datetime_immutable', 'expires_at' => 'datetime_immutable', 'last_used_at' => 'datetime_immutable'] as $column => $type) {
            $this->addSql("COMMENT ON COLUMN agent_key.{$column} IS '(DC2Type:{$type})'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE agent_key');
    }
}
