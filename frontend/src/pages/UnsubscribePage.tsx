import { Link as RouterLink, useSearchParams } from 'react-router-dom';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import AuthCard from '../components/Auth/AuthCard';
import { isProblemError } from '../api/client';
import { useUnsubscribe } from '../hooks/useAccountRecovery';
import { errorMessage } from '../lib/errors';

export default function UnsubscribePage() {
  const { t } = useTranslation();
  const [searchParams] = useSearchParams();
  const stop = useUnsubscribe();

  const userId = searchParams.get('userId');
  const signature = searchParams.get('signature');
  const isLinkRefused =
    isProblemError(stop.error) && stop.error.problem.status === 400;

  if (stop.isSuccess) {
    return (
      <AuthCard title={t('unsubscribe.title')}>
        <Alert severity="success" role="status" sx={{ mb: 3 }}>
          {t('unsubscribe.success')}
        </Alert>
        <Typography color="text.secondary" mb={2}>
          {t('unsubscribe.comeBack')}
        </Typography>
        <Button component={RouterLink} to="/digests" variant="outlined" fullWidth>
          {t('unsubscribe.comeBackLink')}
        </Button>
      </AuthCard>
    );
  }

  if (!userId || !signature || isLinkRefused) {
    return (
      <AuthCard title={t('unsubscribe.title')}>
        <Alert severity="error" sx={{ mb: 3 }}>
          {t('unsubscribe.invalid')}
        </Alert>
        <Button component={RouterLink} to="/settings" variant="contained" fullWidth>
          {t('unsubscribe.settingsLink')}
        </Button>
      </AuthCard>
    );
  }

  return (
    <AuthCard title={t('unsubscribe.title')} help={t('unsubscribe.help')}>
      {stop.isError && (
        <Alert severity="error" sx={{ mb: 3 }}>
          {errorMessage(stop.error, t)}
        </Alert>
      )}
      <Button
        variant="contained"
        size="large"
        fullWidth
        loading={stop.isPending}
        onClick={() => stop.mutate({ userId, signature })}
      >
        {t('unsubscribe.confirm')}
      </Button>
    </AuthCard>
  );
}
