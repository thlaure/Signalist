import { ArrowLeftIcon } from 'lucide-react';
import { useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../api/client';
import { Alert } from '@/components/ui/alert';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import TextLink from '../components/Common/TextLink';
import ArticleList from '../components/Digest/ArticleList';
import DiscardedArticles from '../components/Digest/DiscardedArticles';
import { useDigest } from '../hooks/useDigestMvp';
import { useDigestTitle } from '../hooks/useDigestTitle';
import { useTeams } from '../hooks/useTeams';
import type { Digest } from '../lib/digest';
import { errorMessage } from '../lib/errors';

/** One email, opened from its link or from the older ones. */
export default function DigestPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const digest = useDigest(id);
  const teams = useTeams();
  const team = teams.data?.find((other) => other.id === digest.data?.team?.id);
  const isMissing =
    isProblemError(digest.error) && digest.error.problem.status === 404;

  return (
    <div className="space-y-6">
      {!digest.data && <PageTitle title={t('digest.title')} />}
      <TextLink
        to={team ? `/teams/${team.id}` : '/digests'}
        className="inline-flex items-center gap-1 text-sm"
      >
        <ArrowLeftIcon aria-hidden className="size-4" />
        {t('digest.backToList')}
      </TextLink>
      {digest.isPending && <LoadingSpinner />}
      {digest.isError && (
        <Alert variant="destructive">
          {isMissing ? t('digest.notFound') : errorMessage(digest.error, t)}
        </Alert>
      )}
      {digest.data && <DigestContent digest={digest.data} />}
    </div>
  );
}

function DigestContent({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const title = useDigestTitle()(digest);
  const { items, status } = digest;

  return (
    <>
      <PageTitle title={title} />
      <div className="space-y-1">
        <h1>{title}</h1>
        <p className="text-muted-foreground text-sm">
          {items.length > 0 && t('digest.articles', { count: items.length })}{' '}
          {status !== 'sent' && t(`digest.status.${status}`)}
        </p>
      </div>
      {items.length > 0 && <ArticleList digest={digest} />}
      <DiscardedArticles digest={digest} />
    </>
  );
}
