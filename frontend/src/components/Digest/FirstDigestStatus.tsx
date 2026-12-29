import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { CheckIcon } from 'lucide-react';
import { cn } from 'cn';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Digest } from '../../lib/digest';

const SOURCE_ACTIONS: Record<string, string> = {
  empty: 'firstDigest.addSource',
  selection_required: 'firstDigest.chooseSources',
};

const STEPS = [
  { label: 'firstDigest.stepQueued', statuses: ['queued'] },
  { label: 'firstDigest.stepSummaries', statuses: ['generating'] },
  { label: 'firstDigest.stepSending', statuses: ['ready', 'sending'] },
];

/** Follows the first digest until there is something to read, always with a next step. */
export default function FirstDigestStatus({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const { status } = digest;

  if (digest.isInProgress) {
    return (
      <div className="space-y-3">
        <Progress status={status} />
        <div role="status">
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

function Progress({ status }: { status: string }) {
  const { t } = useTranslation();
  const current = STEPS.findIndex(({ statuses }) => statuses.includes(status));

  return (
    <ol className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
      {STEPS.map(({ label }, index) => (
        <li
          key={label}
          aria-current={index === current ? 'step' : undefined}
          className={cn(
            'flex items-center gap-2',
            index === current ? 'font-medium' : 'text-muted-foreground'
          )}
        >
          {index === current && <Spinner className="text-primary size-4" />}
          {index < current && <CheckIcon aria-hidden className="size-4 text-emerald-700" />}
          {t(label)}
          {index < current && <span className="sr-only">{` (${t('onboarding.stateDone')})`}</span>}
        </li>
      ))}
    </ol>
  );
}
