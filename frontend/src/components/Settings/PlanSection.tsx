import { useEffect, useRef } from 'react';
import { useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useBilling, type BillingStatus } from '../../hooks/useBilling';

const SUBSCRIBED_STATUSES = ['active', 'trialing'];

export default function PlanSection() {
  const { t } = useTranslation();
  const { hash } = useLocation();
  const section = useRef<HTMLElement>(null);
  const { status, create, link } = useBilling(null);
  const linkStatus = link.data?.status;
  const hasFailed =
    status.isError ||
    create.isError ||
    link.isError ||
    linkStatus === 'failed';

  useEffect(() => {
    if (hash === '#plan') section.current?.scrollIntoView();
  }, [hash]);

  return (
    <section ref={section} className="space-y-4">
      <h2>{t('billing.title')}</h2>
      {hasFailed && <Alert variant="destructive">{t('billing.failed')}</Alert>}
      {status.data && (
        <PlanDetails
          billing={status.data}
          isBusy={create.isPending || linkStatus === 'pending'}
          onOpen={create.mutate}
        />
      )}
      {linkStatus === 'complete' && link.data?.url && (
        <Button asChild>
          <a href={link.data.url}>{t('billing.continue')}</a>
        </Button>
      )}
      {linkStatus === 'expired' && (
        <Alert variant="warning">{t('billing.expired')}</Alert>
      )}
    </section>
  );
}

interface PlanDetailsProps {
  billing: BillingStatus;
  isBusy: boolean;
  onOpen: (kind: 'checkout' | 'portal') => void;
}

function PlanDetails({ billing, isBusy, onOpen }: PlanDetailsProps) {
  const { t } = useTranslation();
  const { configured, limits, offers, plan, canManage } = billing;
  const isSubscribed = SUBSCRIBED_STATUSES.includes(billing.status);

  return (
    <>
      <p>
        {t(plan === 'free' ? 'billing.free' : 'billing.paid', { limit: limits.feeds })}
      </p>
      {/* No offer to show as long as it cannot be bought. */}
      {configured && !isSubscribed && (
        <p className="text-muted-foreground text-sm">
          {t('billing.offer', { limit: offers.paid })}
        </p>
      )}
      {configured && (
        <div className="flex flex-wrap gap-2">
          {!isSubscribed && (
            <Button loading={isBusy} onClick={() => onOpen('checkout')}>
              {t('billing.upgrade')}
            </Button>
          )}
          {canManage && (
            <Button variant="outline" loading={isBusy} onClick={() => onOpen('portal')}>
              {t('billing.manage')}
            </Button>
          )}
        </div>
      )}
    </>
  );
}
