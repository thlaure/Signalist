import Alert from '@mui/material/Alert';
import Link from '@mui/material/Link';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import type { PrivacyProfile } from '../../api/privacy';
import type { usePrivacy } from '../../hooks/usePrivacy';
import {
  activeSources,
  hasDigestConsents,
  isInProgress,
  personalDigests,
  sourceState,
  type Digests,
  type Source,
  type Sources,
} from '../../lib/digest';
import AddSourceForm from '../Source/AddSourceForm';
import SourceHelp from '../Source/SourceHelp';
import SourceStatus from '../Source/SourceStatus';
import DigestConsents from './DigestConsents';
import FirstDigestStatus from './FirstDigestStatus';
import RequestFirstDigest from './RequestFirstDigest';
import OnboardingStep, { type StepState } from './OnboardingStep';

interface GettingStartedProps {
  digests: Digests;
  sources: Sources;
  profile: PrivacyProfile;
  change: ReturnType<typeof usePrivacy>['change'];
}

function sourceStepState(sources: Source[]): StepState {
  const states = activeSources(sources).map(sourceState);

  if (states.includes('read')) return 'done';
  if (states.includes('searching')) return 'waiting';

  return states.length > 0 ? 'problem' : 'todo';
}

/** What still prevents the first digest, as a translation key. */
function firstDigestBlocker(
  sourceStep: StepState,
  isActivated: boolean,
  canRequestFirst: boolean
): string | null {
  if (canRequestFirst) return null;
  if (sourceStep === 'todo') return 'onboarding.needSource';
  if (sourceStep === 'problem') return 'onboarding.needReadableSource';
  if (!isActivated) return 'onboarding.needConsent';

  return sourceStep === 'waiting'
    ? 'onboarding.readingSource'
    : 'onboarding.almostReady';
}

export default function GettingStarted({
  digests,
  sources,
  profile,
  change,
}: GettingStartedProps) {
  const { t } = useTranslation();
  // The email of a team is not the first email of this person.
  const own = personalDigests(digests.items);
  const digest = own.find(isInProgress) ?? own[0];
  const isWaiting = digest !== undefined && isInProgress(digest);
  const isActivated = hasDigestConsents(profile);
  const sourceStep = sourceStepState(sources.items);
  const blocker = firstDigestBlocker(
    sourceStep,
    isActivated,
    digests.canRequestFirst
  );
  const readyStep = blocker ? 'locked' : 'todo';

  // After a digest without content, only the server knows if another try is allowed.
  const showRequest = digest ? digests.canRequestFirst && !isWaiting : true;

  return (
    <Stack spacing={2}>
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {t('onboarding.title')}
        </Typography>
        <Typography color="text.secondary">{t('onboarding.intro')}</Typography>
      </div>

      {!digests.configured && (
        <Alert severity="info" role="status">
          {t('digest.aiPending')}
        </Alert>
      )}

      <Stack component="ol" spacing={2} sx={{ listStyle: 'none', p: 0, m: 0 }}>
        <OnboardingStep
          number={1}
          title={t('onboarding.sourceTitle')}
          help={t('onboarding.sourceHelp')}
          state={sourceStep}
        >
          <AddSourceForm sources={sources} />
          <SourceSummary sources={sources.items} />
        </OnboardingStep>

        <OnboardingStep
          number={2}
          title={t('onboarding.consentTitle')}
          help={t('onboarding.consentHelp')}
          state={isActivated ? 'done' : 'todo'}
        >
          <DigestConsents profile={profile} change={change} />
        </OnboardingStep>

        <OnboardingStep
          number={3}
          title={t('onboarding.firstTitle')}
          help={t('onboarding.firstHelp')}
          state={isWaiting ? 'waiting' : readyStep}
        >
          <Stack spacing={2}>
            {digest && <FirstDigestStatus digest={digest} />}
            {showRequest && (
              <RequestFirstDigest
                label={t(digest ? 'firstDigest.retry' : 'onboarding.firstButton')}
                blocker={blocker && t(blocker)}
              />
            )}
          </Stack>
        </OnboardingStep>
      </Stack>
    </Stack>
  );
}

function SourceSummary({ sources }: { sources: Source[] }) {
  const { t } = useTranslation();

  if (sources.length === 0) return null;

  return (
    <Stack spacing={1} mt={2}>
      {sources.map((source) => (
        <div key={source.id}>
          <Stack direction="row" flexWrap="wrap" alignItems="center" gap={1} mb={1}>
            <Typography sx={{ overflowWrap: 'anywhere' }}>
              {source.title}
            </Typography>
            <SourceStatus source={source} />
          </Stack>
          <SourceHelp source={source} />
        </div>
      ))}
      <Link component={RouterLink} to="/sources" alignSelf="flex-start">
        {t('onboarding.sourceManage')}
      </Link>
    </Stack>
  );
}
