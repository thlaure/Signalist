import { useTranslation } from 'react-i18next';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import TextLink from '../components/Common/TextLink';
import DigestReader, { OtherDigests } from '../components/Digest/DigestReader';
import MailNotice from '../components/Digest/MailNotice';
import FirstTeamDigest from '../components/Team/FirstTeamDigest';
import TeamLoader from '../components/Team/TeamLoader';
import { useDigests } from '../hooks/useDigestMvp';
import { isReadable } from '../lib/digest';
import { canEditSources, memberName, type Team } from '../lib/team';

/** The emails of a team. */
export default function TeamPage() {
  return <TeamLoader>{(team) => <TeamEmails team={team} />}</TeamLoader>;
}

function TeamEmails({ team }: { team: Team }) {
  const { t } = useTranslation();
  const digests = useDigests();
  const canEdit = canEditSources(team);
  const names = team.members.map((member) => memberName(member) || t('teams.noName'));
  const own = digests.data?.items.filter((digest) => digest.team?.id === team.id) ?? [];

  if (digests.isPending) return <LoadingSpinner />;

  return (
    <div className="space-y-6">
      <MailNotice />
      {digests.data && own.some(isReadable) ? (
        <DigestReader
          digests={own}
          nextRunAt={digests.data.nextRunAt}
          teamId={team.id}
          canEdit={canEdit}
        />
      ) : (
        <>
          <div className="space-y-1">
            <h1>{team.name}</h1>
            <p className="text-muted-foreground">{t('teams.empty')}</p>
          </div>
          {canEdit && <FirstTeamDigest teamId={team.id} />}
          <OtherDigests digests={own} />
        </>
      )}
      <p className="text-muted-foreground border-t pt-4 text-sm">
        {names.join(', ')}
        {' · '}
        <TextLink to={`/teams/${team.id}/members`}>
          {t(team.role === 'admin' ? 'teams.manageMembers' : 'teams.seeMembers')}
        </TextLink>
        {team.role === 'admin' && (
          <>
            {' · '}
            <TextLink to={`/teams/${team.id}/mail-theme`}>{t('mailTheme.title')}</TextLink>
          </>
        )}
      </p>
    </div>
  );
}
