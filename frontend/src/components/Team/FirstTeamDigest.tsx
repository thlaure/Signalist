import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useTeamFirstDigest } from '../../hooks/useTeams';
import { errorMessage } from '../../lib/errors';

const BLOCKERS: Record<string, string> = {
  'source-not-read-yet': 'teams.blocked_notRead',
  'consent-required': 'teams.blocked_consent',
};

/** Sends the first email of a team without waiting for the weekly one. */
export default function FirstTeamDigest({ teamId }: { teamId: string }) {
  const { t } = useTranslation();
  const { state, request } = useTeamFirstDigest(teamId);

  if (request.isSuccess) {
    return (
      <Alert variant="success" role="status">
        {t('teams.sentFirst')}
      </Alert>
    );
  }

  // Nothing to offer once the team has had its first email.
  if (!state.data || state.data.reason === 'first-digest-already-exists') {
    return null;
  }

  const { canRequest, reason, recipients } = state.data;

  if (reason === 'no-active-source' || reason === 'source-selection-required') {
    const mustChoose = reason === 'source-selection-required';

    return (
      <div className="space-y-3">
        <Button asChild>
          <Link to={`/teams/${teamId}/sources`}>
            {t(mustChoose ? 'firstDigest.chooseSources' : 'firstDigest.addSource')}
          </Link>
        </Button>
        {mustChoose && (
          <p className="text-muted-foreground text-sm">{t('teams.blocked_selection')}</p>
        )}
      </div>
    );
  }

  const blocker = BLOCKERS[reason ?? ''];

  return (
    <div className="space-y-3">
      {request.isError && (
        <Alert variant="destructive">{errorMessage(request.error, t)}</Alert>
      )}
      <Button
        variant={canRequest ? 'default' : 'outline'}
        disabled={!canRequest}
        loading={request.isPending}
        onClick={() => request.mutate()}
        aria-describedby="team-digest-help"
      >
        {t('teams.sendFirst')}
      </Button>
      <p
        id="team-digest-help"
        role="status"
        className="text-muted-foreground text-sm"
      >
        {blocker ? t(blocker) : t('teams.sendHelp', { count: recipients })}
      </p>
    </div>
  );
}
