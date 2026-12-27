import { Link, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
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
        <Alert variant="success" role="status">
          {t('unsubscribe.success')}
        </Alert>
        <p className="text-muted-foreground">{t('unsubscribe.comeBack')}</p>
        <Button asChild variant="outline" className="w-full">
          <Link to="/settings">{t('unsubscribe.settingsLink')}</Link>
        </Button>
      </AuthCard>
    );
  }

  if (!userId || !signature || isLinkRefused) {
    return (
      <AuthCard title={t('unsubscribe.title')}>
        <Alert variant="destructive">{t('unsubscribe.invalid')}</Alert>
        <Button asChild className="w-full">
          <Link to="/settings">{t('unsubscribe.settingsLink')}</Link>
        </Button>
      </AuthCard>
    );
  }

  return (
    <AuthCard title={t('unsubscribe.title')} help={t('unsubscribe.help')}>
      {stop.isError && (
        <Alert variant="destructive">{errorMessage(stop.error, t)}</Alert>
      )}
      <Button
        className="w-full"
        loading={stop.isPending}
        onClick={() => stop.mutate({ userId, signature })}
      >
        {t('unsubscribe.confirm')}
      </Button>
    </AuthCard>
  );
}
