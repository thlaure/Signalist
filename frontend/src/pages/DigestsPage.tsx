import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import DigestReader, { OtherDigests } from '../components/Digest/DigestReader';
import GettingStarted from '../components/Digest/GettingStarted';
import MailNotice from '../components/Digest/MailNotice';
import PendingInvitations from '../components/Team/PendingInvitations';
import { useDigests, useSources } from '../hooks/useDigestMvp';
import { usePrivacy } from '../hooks/usePrivacy';
import { errorMessage } from '../lib/errors';

/** The emails of the user. Those of a team are on its page. */
export default function DigestsPage() {
  const { t } = useTranslation();
  const digests = useDigests();
  const setup = digests.data?.setup;
  const { list: sources } = useSources(undefined, Boolean(setup));
  const { profile, change } = usePrivacy();

  const queries = [digests, sources, profile];
  const failed = queries.filter((query) => query.isError);

  if (digests.data && profile.data && (!setup || sources.data)) {
    const { items, former, nextRunAt } = digests.data;
    const hasSomethingToRead = items.some(({ isReadable }) => isReadable);

    return (
      <div className="space-y-6">
        <PageTitle title={t('digest.title')} />
        <PendingInvitations />
        {!setup && <MailNotice />}
        {setup && sources.data && (
          <GettingStarted
            setup={setup}
            sources={sources.data}
            profile={profile.data}
            change={change}
          />
        )}
        {hasSomethingToRead ? (
          <DigestReader digests={[...items, ...former]} nextRunAt={nextRunAt} />
        ) : (
          <OtherDigests digests={former} />
        )}
      </div>
    );
  }

  if (failed.length > 0) {
    return (
      <Alert variant="destructive">
        {errorMessage(failed[0].error, t)}
        <Button
          variant="outline"
          size="sm"
          onClick={() => failed.forEach((query) => void query.refetch())}
        >
          {t('common.retry')}
        </Button>
      </Alert>
    );
  }

  return <LoadingSpinner />;
}
