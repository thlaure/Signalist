import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { isInProgress, type Digest } from '../../lib/digest';

const SOURCE_ACTIONS: Record<string, string> = {
  empty: 'firstDigest.addSource',
  selection_required: 'firstDigest.chooseSources',
};

/** Follows the first digest until there is something to read, always with a next step. */
export default function FirstDigestStatus({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const { status } = digest;

  if (isInProgress(digest)) {
    return (
      <div role="status" className="flex gap-3">
        <Spinner className="text-primary mt-0.5 size-5" />
        <div>
          <p>{t(`firstDigest.${status}`)}</p>
          <p className="text-muted-foreground text-sm">{t('firstDigest.canLeave')}</p>
        </div>
      </div>
    );
  }

  return (
    <Alert variant={status === 'failed' ? 'destructive' : 'warning'} role="status">
      {t(`firstDigest.${status}`)}
      {status in SOURCE_ACTIONS && (
        <Button asChild variant="outline" size="sm">
          <Link to="/sources">{t(SOURCE_ACTIONS[status])}</Link>
        </Button>
      )}
    </Alert>
  );
}
