import { useTranslation } from 'react-i18next';
import { Navigate } from 'react-router-dom';
import { Alert } from '@/components/ui/alert';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import TextLink from '../components/Common/TextLink';
import MailScheduleForm from '../components/Digest/MailScheduleForm';
import MailThemeForm from '../components/MailTheme/MailThemeForm';
import TeamLoader from '../components/Team/TeamLoader';
import { useMailTheme } from '../hooks/useMailTheme';
import { useTeams } from '../hooks/useTeams';
import { errorMessage } from '../lib/errors';
import type { Team } from '../lib/team';

export default function MailThemePage() {
  return <MailThemeEditor />;
}

export function TeamMailThemePage() {
  return (
    <TeamLoader>
      {(team) =>
        team.canManage ? (
          <MailThemeEditor team={team} />
        ) : (
          <Navigate to={`/teams/${team.id}`} replace />
        )
      }
    </TeamLoader>
  );
}

function MailThemeEditor({ team }: { team?: Team }) {
  const { t } = useTranslation();
  const { theme, save, reset } = useMailTheme(team?.id);
  const teams = useTeams();
  const managed = teams.data?.filter(({ canManage }) => canManage) ?? [];

  return (
    <div className="space-y-6">
      {!team && <PageTitle title={t('mailTheme.title')} />}
      <div className="space-y-1">
        <TextLink to={team ? `/teams/${team.id}` : '/settings'}>{t('digest.backToList')}</TextLink>
        <h1>{t('mailTheme.title')}</h1>
        {(team || Boolean(teams.data?.length)) && (
          <p className="text-muted-foreground">
            {team ? t('mailTheme.team', { team: team.name }) : t('mailTheme.own')}
          </p>
        )}
      </div>
      {team && <MailScheduleForm schedule={team.schedule} teamId={team.id} />}
      {theme.isPending && <LoadingSpinner />}
      {theme.isError && (
        <Alert variant="destructive">{errorMessage(theme.error, t)}</Alert>
      )}
      {theme.data && (
        <MailThemeForm
          initial={theme.data}
          teamId={team?.id}
          hasOtherTeams={team !== undefined && managed.length > 1}
          save={save}
          reset={reset}
        />
      )}
    </div>
  );
}
