import type { ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../../api/client';
import { Alert } from '@/components/ui/alert';
import { useTeam } from '../../hooks/useTeams';
import { errorMessage } from '../../lib/errors';
import type { Team } from '../../lib/team';
import LoadingSpinner from '../Common/LoadingSpinner';
import PageTitle from '../Common/PageTitle';

/** Loads the team of the address, for each of its pages. */
export default function TeamLoader({ children }: { children: (team: Team) => ReactNode }) {
  const { t } = useTranslation();
  const { id = '' } = useParams();
  const { team } = useTeam(id);
  const isMissing = isProblemError(team.error) && team.error.problem.status === 404;

  return (
    <>
      <PageTitle title={team.data?.name ?? t('teams.title')} />
      {team.isPending && <LoadingSpinner />}
      {team.isError && (
        <Alert variant="destructive">
          {isMissing ? t('teams.notFound') : errorMessage(team.error, t)}
        </Alert>
      )}
      {/* A new team starts from scratch: nothing typed for the last one stays. */}
      {team.data && <div key={id}>{children(team.data)}</div>}
    </>
  );
}
