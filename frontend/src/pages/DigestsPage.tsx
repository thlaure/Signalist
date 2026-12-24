import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import type { PrivacyProfile } from '../api/privacy';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import DigestConsents from '../components/Digest/DigestConsents';
import DigestHistory from '../components/Digest/DigestHistory';
import FirstDigestStatus from '../components/Digest/FirstDigestStatus';
import GettingStarted from '../components/Digest/GettingStarted';
import PendingInvitations from '../components/Team/PendingInvitations';
import PausedNotice from '../components/Digest/PausedNotice';
import RecipeEditor from '../components/Digest/RecipeEditor';
import RequestFirstDigest from '../components/Digest/RequestFirstDigest';
import { useDigests, useSources } from '../hooks/useDigestMvp';
import { usePrivacy } from '../hooks/usePrivacy';
import { formatDateTime } from '../lib/dates';
import {
  hasDigestConsents,
  hasReadableDigest,
  onlyFirstDigest,
  personalDigests,
  type Digest,
  type Digests,
} from '../lib/digest';
import { errorMessage } from '../lib/errors';

export default function DigestsPage() {
  const { t } = useTranslation();
  const digests = useDigests();
  const { list: sources } = useSources();
  const { profile, change } = usePrivacy();

  const queries = [digests, sources, profile];
  const failed = queries.filter((query) => query.isError);

  if (digests.data && sources.data && profile.data) {
    const first = onlyFirstDigest(personalDigests(digests.data.items));
    const isPaused = profile.data.processingRestricted;
    const isGettingStarted = !hasReadableDigest(digests.data.items);

    return (
      <Box sx={{ maxWidth: 850, mx: 'auto' }}>
        <PageTitle title={t('digest.title')} />
        <PendingInvitations />
        {isGettingStarted && isPaused && (
          <>
            <Typography variant="h4" component="h1" gutterBottom>
              {t('digest.title')}
            </Typography>
            <PausedNotice />
          </>
        )}
        {isGettingStarted && !isPaused && (
          <GettingStarted
            digests={digests.data}
            sources={sources.data}
            profile={profile.data}
            change={change}
          />
        )}
        {!isGettingStarted && (
          <DigestOverview
            digests={digests.data}
            first={first}
            profile={profile.data}
            change={change}
          />
        )}
      </Box>
    );
  }

  if (failed.length > 0) {
    const retry = () => failed.forEach((query) => void query.refetch());

    return (
      <Alert
        severity="error"
        action={
          <Button color="inherit" onClick={retry}>
            {t('common.retry')}
          </Button>
        }
      >
        {errorMessage(failed[0].error, t)}
      </Alert>
    );
  }

  return <LoadingSpinner />;
}

interface DigestOverviewProps {
  digests: Digests;
  first: Digest | null;
  profile: PrivacyProfile;
  change: ReturnType<typeof usePrivacy>['change'];
}

function DigestOverview({
  digests,
  first,
  profile,
  change,
}: DigestOverviewProps) {
  const { t, i18n } = useTranslation();
  const isPaused = profile.processingRestricted;
  const nextRun = formatDateTime(digests.nextRunAt, i18n.language);

  return (
    <Stack spacing={3}>
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {t('digest.title')}
        </Typography>
        {isPaused ? (
          <PausedNotice />
        ) : (
          <NextRun isActivated={hasDigestConsents(profile)} date={nextRun} />
        )}
      </div>

      {!digests.configured && (
        <Alert severity="info" role="status">
          {t('digest.aiPending')}
        </Alert>
      )}

      {!isPaused && (
        <>
          {first && <FirstDigestStatus digest={first} />}
          {digests.canRequestFirst && (
            <RequestFirstDigest
              label={t(
                personalDigests(digests.items).length > 0
                  ? 'firstDigest.retry'
                  : 'onboarding.firstButton'
              )}
            />
          )}
          <Paper variant="outlined" sx={{ p: { xs: 2, sm: 3 } }}>
            <Typography variant="h6" component="h2" gutterBottom>
              {t('digest.delivery')}
            </Typography>
            <DigestConsents profile={profile} change={change} />
          </Paper>
          <Paper
            component="section"
            variant="outlined"
            sx={{ p: { xs: 2, sm: 3 } }}
          >
            <Typography variant="h6" component="h2">
              {t('recipe.title')}
            </Typography>
            <RecipeEditor />
          </Paper>
        </>
      )}

      <DigestHistory digests={digests.items} />
    </Stack>
  );
}

function NextRun({ isActivated, date }: { isActivated: boolean; date: string }) {
  const { t } = useTranslation();

  return isActivated ? (
    <Typography>{t('digest.nextRun', { date })}</Typography>
  ) : (
    <Alert severity="warning" role="status">
      {t('digest.nextRunOff', { date })}
    </Alert>
  );
}
