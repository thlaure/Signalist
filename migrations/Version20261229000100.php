<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let people and teams choose the look of their emails, open tickets and vote for them.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mail_theme (id UUID NOT NULL, owner_id UUID DEFAULT NULL, organization_id UUID DEFAULT NULL, color VARCHAR(7) NOT NULL, style VARCHAR(10) NOT NULL, name VARCHAR(60) NOT NULL, logo TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_mail_theme_owner ON mail_theme (owner_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_mail_theme_organization ON mail_theme (organization_id)');
        $this->addSql('ALTER TABLE mail_theme ADD CONSTRAINT fk_mail_theme_owner FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE mail_theme ADD CONSTRAINT fk_mail_theme_organization FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE ticket (id UUID NOT NULL, author_id UUID DEFAULT NULL, number INT DEFAULT NULL, url VARCHAR(255) DEFAULT NULL, is_open BOOLEAN NOT NULL, kind VARCHAR(10) NOT NULL, title VARCHAR(255) NOT NULL, body TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_ticket_number ON ticket (number)');
        $this->addSql('CREATE INDEX idx_ticket_author ON ticket (author_id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT fk_ticket_author FOREIGN KEY (author_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE ticket_vote (ticket_id UUID NOT NULL, voter_id UUID NOT NULL, PRIMARY KEY(ticket_id, voter_id))');
        $this->addSql('CREATE INDEX idx_ticket_vote_voter ON ticket_vote (voter_id)');
        $this->addSql('ALTER TABLE ticket_vote ADD CONSTRAINT fk_ticket_vote_ticket FOREIGN KEY (ticket_id) REFERENCES ticket (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE ticket_vote ADD CONSTRAINT fk_ticket_vote_voter FOREIGN KEY (voter_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        foreach (['mail_theme.id', 'mail_theme.owner_id', 'mail_theme.organization_id', 'ticket.id', 'ticket.author_id', 'ticket_vote.ticket_id', 'ticket_vote.voter_id'] as $column) {
            $this->addSql("COMMENT ON COLUMN {$column} IS '(DC2Type:uuid)'");
        }
        foreach (['ticket.created_at', 'ticket.published_at'] as $column) {
            $this->addSql("COMMENT ON COLUMN {$column} IS '(DC2Type:datetime_immutable)'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ticket_vote');
        $this->addSql('DROP TABLE ticket');
        $this->addSql('DROP TABLE mail_theme');
    }
}
