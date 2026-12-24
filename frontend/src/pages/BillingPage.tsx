import { Alert, Button, Paper, Stack, Typography } from '@mui/material';
import { useTranslation } from 'react-i18next';
import PageTitle from '../components/Common/PageTitle';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import { useBilling, type BillingStatus } from '../hooks/useBilling';

const SUBSCRIBED_STATUSES = ['active', 'trialing'];

export default function BillingPage() {
  const { t } = useTranslation();
  const { status, create, link } = useBilling(null);
  const linkStatus = link.data?.status;
  const hasFailed =
    status.isError ||
    create.isError ||
    link.isError ||
    linkStatus === 'failed';

  return (
    <Stack spacing={3} sx={{ maxWidth: 800, mx: 'auto' }}>
      <PageTitle title={t('mvp.billing')} />
      <Typography variant="h4" component="h1">
        {t('mvp.billing')}
      </Typography>
      {status.isPending && <LoadingSpinner />}
      {hasFailed && <Alert severity="error">{t('billing.failed')}</Alert>}
      {status.data && (
        <PlanDetails
          billing={status.data}
          isBusy={create.isPending}
          onOpen={create.mutate}
        />
      )}
      {(create.isPending || linkStatus === 'pending') && (
        <Alert severity="info" role="status">
          {t('billing.preparing')}
        </Alert>
      )}
      {linkStatus === 'complete' && link.data?.url && (
        <Button component="a" href={link.data.url} variant="contained">
          {t('billing.continue')}
        </Button>
      )}
      {linkStatus === 'expired' && (
        <Alert severity="warning">{t('billing.expired')}</Alert>
      )}
    </Stack>
  );
}

interface PlanDetailsProps {
  billing: BillingStatus;
  isBusy: boolean;
  onOpen: (kind: 'checkout' | 'portal') => void;
}

function PlanDetails({ billing, isBusy, onOpen }: PlanDetailsProps) {
  const { t } = useTranslation();
  const { configured, limits, offers, plan } = billing;
  const isSubscribed = SUBSCRIBED_STATUSES.includes(billing.status);

  return (
    <Paper variant="outlined" sx={{ p: { xs: 2, sm: 3 } }}>
      <Stack spacing={2}>
        <Typography variant="h6" component="h2">
          {t(plan === 'free' ? 'mvp.free' : 'mvp.paid')}
        </Typography>
        <Typography>{t('mvp.sourceLimit', { limit: limits.feeds })}</Typography>
        <Typography>
          {t('mvp.offer', { free: offers.free, paid: offers.paid })}
        </Typography>
        <Typography>{t('mvp.sameQuality')}</Typography>
        {configured ? (
          <Typography color="text.secondary">{t('mvp.priceHelp')}</Typography>
        ) : (
          <Alert severity="info" role="note">
            {t('billing.setupPending')}
          </Alert>
        )}
        <Typography variant="body2">{t('mvp.downgrade')}</Typography>
        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
          <Button
            variant="contained"
            disabled={!configured || isBusy || isSubscribed}
            onClick={() => onOpen('checkout')}
          >
            {t('billing.upgrade')}
          </Button>
          <Button
            variant="outlined"
            disabled={!configured || isBusy || !billing.canManage}
            onClick={() => onOpen('portal')}
          >
            {t('billing.manage')}
          </Button>
        </Stack>
      </Stack>
    </Paper>
  );
}
