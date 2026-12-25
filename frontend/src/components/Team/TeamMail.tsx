import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { usePrivacy } from '../../hooks/usePrivacy';
import { useTeamFirstDigest } from '../../hooks/useTeams';
import { hasDigestConsents } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import { canEditSources, type Team } from '../../lib/team';
import DigestConsents from '../Digest/DigestConsents';
import PausedNotice from '../Digest/PausedNotice';

const BLOCKERS: Record<string, string> = {
  'no-active-source': 'teams.blocked_noSource',
  'source-not-read-yet': 'teams.blocked_notRead',
  'source-selection-required': 'teams.blocked_selection',
  'consent-required': 'teams.blocked_consent',
};

export default function TeamMail({ team }: { team: Team }) {
  const { t } = useTranslation();
  const { profile, change } = usePrivacy();

  return (
    <Stack spacing={2}>
      {profile.data?.processingRestricted && <PausedNotice />}
      {profile.data && !profile.data.processingRestricted && (
        <>
          {!hasDigestConsents(profile.data) && (
            <Alert severity="warning" role="status">
              {t('teams.mailOff')}
            </Alert>
          )}
          <DigestConsents profile={profile.data} change={change} />
        </>
      )}
      {canEditSources(team) && <FirstTeamDigest teamId={team.id} />}
    </Stack>
  );
}

function FirstTeamDigest({ teamId }: { teamId: string }) {
  const { t } = useTranslation();
  const { state, request } = useTeamFirstDigest(teamId);

  if (request.isSuccess) {
    return (
      <Alert
        severity="success"
        role="status"
        action={
          <Button component={RouterLink} to="/digests" color="inherit">
            {t('teams.seeMails')}
          </Button>
        }
      >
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
    <div>
      {request.isError && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {errorMessage(request.error, t)}
        </Alert>
      )}
      <Button
        variant="contained"
        disabled={!canRequest}
        loading={request.isPending}
        onClick={() => request.mutate()}
        aria-describedby="team-digest-help"
      >
        {t('teams.sendFirst')}
      </Button>
      <Typography
        id="team-digest-help"
        role="status"
        variant="body2"
        color="text.secondary"
        mt={1}
      >
        {blocker ? t(blocker) : t('teams.sendHelp', { count: recipients })}
      </Typography>
    </div>
  );
}
