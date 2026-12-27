import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useTeamFirstDigest } from '../../hooks/useTeams';
import { errorMessage } from '../../lib/errors';

const BLOCKERS: Record<string, string> = {
  'no-active-source': 'teams.blocked_noSource',
  'source-not-read-yet': 'teams.blocked_notRead',
  'source-selection-required': 'teams.blocked_selection',
  'consent-required': 'teams.blocked_consent',
};
const SOURCE_BLOCKERS = ['no-active-source', 'source-selection-required'];

/** Sends the first email of a team without waiting for Monday. */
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
  const blocker = BLOCKERS[reason ?? ''];

  return (
    <div className="space-y-3">
      {request.isError && (
        <Alert variant="destructive">{errorMessage(request.error, t)}</Alert>
      )}
      <div className="flex flex-wrap gap-2">
        {reason && SOURCE_BLOCKERS.includes(reason) && (
          <Button asChild>
            <Link to={`/teams/${teamId}/sources`}>{t('teams.openSources')}</Link>
          </Button>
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
      </div>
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
