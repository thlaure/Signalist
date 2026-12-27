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
import { useTeams } from '../hooks/useTeams';
import { isReadable, personalDigests } from '../lib/digest';
import { errorMessage } from '../lib/errors';

/** The emails of the user. Those of a team are on its page. */
export default function DigestsPage() {
  const { t } = useTranslation();
  const digests = useDigests();
  const teams = useTeams();
  const { list: sources } = useSources();
  const { profile, change } = usePrivacy();

  const queries = [digests, sources, profile];
  const failed = queries.filter((query) => query.isError);

  if (digests.data && sources.data && profile.data) {
    const { items, nextRunAt } = digests.data;
    const own = personalDigests(items);
    // The emails of a team one has left have no other page.
    const former = items.filter(
      ({ team }) => team && teams.data?.every(({ id }) => id !== team.id)
    );
    const hasSomethingToRead = own.some(isReadable);
    const isPaused = profile.data.processingRestricted;

    return (
      <div className="space-y-6">
        <PageTitle title={t('digest.title')} />
        <PendingInvitations />
        {(hasSomethingToRead || isPaused) && <MailNotice />}
        {hasSomethingToRead && (
          <DigestReader digests={[...own, ...former]} nextRunAt={nextRunAt} />
        )}
        {!hasSomethingToRead && !isPaused && (
          <GettingStarted
            digests={digests.data}
            sources={sources.data}
            profile={profile.data}
            change={change}
          />
        )}
        {!hasSomethingToRead && <OtherDigests digests={former} />}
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
