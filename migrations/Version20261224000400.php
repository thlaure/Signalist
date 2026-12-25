<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let a team have its own digest: one edition for each member, next to their personal ones.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE organization ADD locale VARCHAR(2) DEFAULT 'en' NOT NULL");
        $this->addSql('ALTER TABLE organization_member ADD joined_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE organization_member SET joined_at = organization.created_at FROM organization WHERE organization.id = organization_member.organization_id');
        $this->addSql('ALTER TABLE organization_member ALTER joined_at SET NOT NULL');
        $this->addSql("COMMENT ON COLUMN organization_member.joined_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql('ALTER TABLE organization_invitation ADD invited_by_id UUID DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN organization_invitation.invited_by_id IS '(DC2Type:uuid)'");
        $this->addSql('ALTER TABLE organization_invitation ADD CONSTRAINT fk_invitation_invited_by FOREIGN KEY (invited_by_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_invitation_invited_by ON organization_invitation (invited_by_id)');
        $this->addSql('ALTER TABLE weekly_digest ADD organization_id UUID DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN weekly_digest.organization_id IS '(DC2Type:uuid)'");
        $this->addSql('ALTER TABLE weekly_digest ADD CONSTRAINT fk_digest_organization FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_digest_organization ON weekly_digest (organization_id)');
        $this->addSql('DROP INDEX uniq_digest_owner_kind_period');
        $this->addSql('CREATE UNIQUE INDEX uniq_digest_owner_kind_period ON weekly_digest (owner_id, kind, period) WHERE organization_id IS NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_digest_organization_owner_kind_period ON weekly_digest (organization_id, owner_id, kind, period) WHERE organization_id IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Without the column a team edition would pass for a personal one of the same week.
        $this->addSql('DELETE FROM weekly_digest WHERE organization_id IS NOT NULL');
        $this->addSql('DROP INDEX uniq_digest_organization_owner_kind_period');
        $this->addSql('DROP INDEX uniq_digest_owner_kind_period');
        $this->addSql('CREATE UNIQUE INDEX uniq_digest_owner_kind_period ON weekly_digest (owner_id, kind, period)');
        $this->addSql('DROP INDEX idx_digest_organization');
        $this->addSql('ALTER TABLE weekly_digest DROP CONSTRAINT fk_digest_organization');
        $this->addSql('ALTER TABLE weekly_digest DROP organization_id');
        $this->addSql('ALTER TABLE organization_invitation DROP invited_by_id');
        $this->addSql('ALTER TABLE organization_member DROP joined_at');
        $this->addSql('ALTER TABLE organization DROP locale');
    }
}
