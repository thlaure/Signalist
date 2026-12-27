import { useState } from 'react';
import { useLocation } from 'react-router-dom';
import { Trans, useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthCard from '../components/Auth/AuthCard';
import TextLink from '../components/Common/TextLink';
import { resendVerification } from '../api/auth';
import { errorMessage } from '../lib/errors';

export default function CheckEmailPage() {
  const location = useLocation();
  const email = (location.state as { email?: string })?.email ?? '';
  const [resending, setResending] = useState(false);
  const [resent, setResent] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { t } = useTranslation();

  const handleResend = async () => {
    setResending(true);
    setError(null);
    try {
      await resendVerification({ email });
      setResent(true);
    } catch (err) {
      setError(errorMessage(err, t));
    } finally {
      setResending(false);
    }
  };

  const message = email ? (
    <Trans
      i18nKey="checkEmail.message"
      values={{ email }}
      components={{ strong: <strong /> }}
    />
  ) : (
    t('checkEmail.messageNoEmail')
  );

  return (
    <AuthCard title={t('checkEmail.title')} help={message}>
      <p className="text-muted-foreground">{t('checkEmail.spam')}</p>

      {error && <Alert variant="destructive">{error}</Alert>}
      {resent && <Alert role="status">{t('checkEmail.resent')}</Alert>}

      {email && (
        <Button
          variant="outline"
          className="w-full"
          onClick={() => void handleResend()}
          disabled={resent}
          loading={resending}
        >
          {t('checkEmail.resendButton')}
        </Button>
      )}

      <p className="text-muted-foreground text-sm">
        {t('checkEmail.alreadyVerified')}{' '}
        <TextLink to="/login">{t('auth.signIn')}</TextLink>
      </p>
    </AuthCard>
  );
}
