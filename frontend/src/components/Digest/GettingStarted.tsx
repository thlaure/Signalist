import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import type { PrivacyProfile } from '../../api/privacy';
import type { usePrivacy } from '../../hooks/usePrivacy';
import type { Setup, SetupBlocker, Source, Sources } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import TextLink from '../Common/TextLink';
import AddSourceForm from '../Source/AddSourceForm';
import SourceHelp from '../Source/SourceHelp';
import SourceStatus from '../Source/SourceStatus';
import FirstDigestStatus from './FirstDigestStatus';
import MailSwitches from './MailSwitches';
import RequestFirstDigest from './RequestFirstDigest';
import ExampleMail from './ExampleMail';
import OnboardingStep from './OnboardingStep';

const BLOCKERS: Record<SetupBlocker, string> = {
  source: 'onboarding.needSource',
  readable_source: 'onboarding.needReadableSource',
  consent: 'onboarding.needConsent',
  reading: 'onboarding.readingSource',
  soon: 'onboarding.almostReady',
};

interface GettingStartedProps {
  setup: Setup;
  sources: Sources;
  profile: PrivacyProfile;
  change: ReturnType<typeof usePrivacy>['change'];
}

export default function GettingStarted({
  setup,
  sources,
  profile,
  change,
}: GettingStartedProps) {
  const { t } = useTranslation();
  const { isAiReady, isMailOn, digest, canRequest, blocker } = setup;
  const readyStep = blocker ? 'locked' : 'todo';

  return (
    <div className="space-y-6">
      <h1>{t('onboarding.title')}</h1>

      {/* Step 3 says it once a first email was asked for. */}
      {!isAiReady && digest?.status !== 'setup_pending' && (
        <Alert role="status">{t('digest.aiPending')}</Alert>
      )}

      <ol className="space-y-4">
        <OnboardingStep
          number={1}
          title={t('onboarding.sourceTitle')}
          help={t('onboarding.sourceHelp')}
          state={setup.sources}
        >
          <AddSourceForm sources={sources} />
          <SourceSummary sources={sources.items} />
        </OnboardingStep>

        <OnboardingStep
          number={2}
          title={t('onboarding.consentTitle')}
          help={t('onboarding.consentHelp')}
          state={isMailOn ? 'done' : 'todo'}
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
          state={digest?.isInProgress ? 'waiting' : readyStep}
        >
          {digest && <FirstDigestStatus digest={digest} />}
          {/* After an email that was not sent, only the server knows if another try is allowed. */}
          {(!digest || canRequest) && (
            <RequestFirstDigest
              label={t(digest ? 'firstDigest.retry' : 'onboarding.firstButton')}
              blocker={blocker && t(BLOCKERS[blocker])}
            />
          )}
        </OnboardingStep>
      </ol>

      {!digest && <ExampleMail />}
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
