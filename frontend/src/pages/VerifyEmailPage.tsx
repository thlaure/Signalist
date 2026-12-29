import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { verifyEmail, resendVerification } from '../api/auth';
import AuthCard from '../components/Auth/AuthCard';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import TextLink from '../components/Common/TextLink';
import { errorMessage } from '../lib/errors';

export default function VerifyEmailPage() {
  const [searchParams] = useSearchParams();
  const [status, setStatus] = useState<'loading' | 'success' | 'error'>(
    'loading'
  );
  const [errorText, setErrorText] = useState('');
  const [resending, setResending] = useState(false);
  const [resent, setResent] = useState(false);
  const { t } = useTranslation();

  const email = searchParams.get('email') ?? '';

  useEffect(() => {
    const userId = searchParams.get('userId');
    const expiresAtParam = searchParams.get('expiresAt');
    const signature = searchParams.get('signature');

    if (!userId || !email || !expiresAtParam || !signature) {
      setStatus('error');
      setErrorText(t('verifyEmail.invalidLink'));
      return;
    }

    const expiresAt = parseInt(expiresAtParam, 10);
    if (isNaN(expiresAt)) {
      setStatus('error');
      setErrorText(t('verifyEmail.invalidLink'));
      return;
    }

    verifyEmail({ userId, email, expiresAt, signature })
      .then(() => setStatus('success'))
      .catch((err) => {
        setStatus('error');
        setErrorText(errorMessage(err, t, 'verifyEmail.failed'));
      });
  }, [searchParams, email]); // eslint-disable-line react-hooks/exhaustive-deps

  const handleResend = async () => {
    if (!email) return;
    setResending(true);
    try {
      await resendVerification({ email });
      setResent(true);
    } catch (err) {
      setErrorText(errorMessage(err, t));
    } finally {
      setResending(false);
    }
  };

  return (
    <AuthCard title={t('verifyEmail.title')}>
      {status === 'loading' && (
        <LoadingSpinner message={t('verifyEmail.verifying')} />
      )}

      {status === 'success' && (
        <>
          <Alert variant="success" role="status">
            {t('verifyEmail.success')}
          </Alert>
          <Button asChild className="w-full">
            <Link to="/login">{t('auth.signIn')}</Link>
          </Button>
        </>
      )}

      {status === 'error' && (
        <>
          {!resent && <Alert variant="destructive">{errorText}</Alert>}
          {email && !resent && (
            <Button
              variant="outline"
              className="w-full"
              onClick={handleResend}
              loading={resending}
            >
              {t('verifyEmail.resendButton')}
            </Button>
          )}
          {resent && <Alert role="status">{t('verifyEmail.resent')}</Alert>}
          <TextLink to="/login" className="text-sm">
            {t('auth.backToSignIn')}
          </TextLink>
        </>
      )}
    </AuthCard>
  );
}
