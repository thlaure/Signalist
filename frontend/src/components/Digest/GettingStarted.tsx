import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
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
import { errorMessage } from '../../lib/errors';
import TextLink from '../Common/TextLink';
import AddSourceForm from '../Source/AddSourceForm';
import SourceHelp from '../Source/SourceHelp';
import SourceStatus from '../Source/SourceStatus';
import FirstDigestStatus from './FirstDigestStatus';
import MailSwitches from './MailSwitches';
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
    <div className="space-y-6">
      <div className="space-y-1">
        <h1>{t('onboarding.title')}</h1>
        <p className="text-muted-foreground">{t('onboarding.intro')}</p>
      </div>

      {!digests.configured && <Alert role="status">{t('digest.aiPending')}</Alert>}

      <ol className="space-y-4">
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
          <MailSwitches profile={profile} change={change} />
          {change.isError && (
            <Alert variant="destructive">{errorMessage(change.error, t)}</Alert>
          )}
        </OnboardingStep>

        <OnboardingStep
          number={3}
          title={t('onboarding.firstTitle')}
          help={t('onboarding.firstHelp')}
          state={isWaiting ? 'waiting' : readyStep}
        >
          {digest && <FirstDigestStatus digest={digest} />}
          {showRequest && (
            <RequestFirstDigest
              label={t(digest ? 'firstDigest.retry' : 'onboarding.firstButton')}
              blocker={blocker && t(blocker)}
            />
          )}
        </OnboardingStep>
      </ol>
    </div>
  );
}

function SourceSummary({ sources }: { sources: Source[] }) {
  const { t } = useTranslation();

  if (sources.length === 0) return null;

  return (
    <div className="space-y-3">
      <ul className="space-y-3">
        {sources.map((source) => (
          <li key={source.id} className="space-y-2">
            <div className="flex flex-wrap items-center gap-2">
              <span className="min-w-0">{source.title}</span>
              <SourceStatus source={source} />
            </div>
            <SourceHelp source={source} />
          </li>
        ))}
      </ul>
      <TextLink to="/sources" className="text-sm">
        {t('onboarding.sourceManage')}
      </TextLink>
    </div>
  );
}
