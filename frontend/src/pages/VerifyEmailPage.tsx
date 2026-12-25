import { useEffect, useState } from 'react';
import { useSearchParams, Link as RouterLink } from 'react-router-dom';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import CircularProgress from '@mui/material/CircularProgress';
import Button from '@mui/material/Button';
import Link from '@mui/material/Link';
import { useTranslation } from 'react-i18next';
import { verifyEmail, resendVerification } from '../api/auth';
import AuthCard from '../components/Auth/AuthCard';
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
        <>
          <CircularProgress sx={{ display: 'block', mx: 'auto', mb: 2 }} />
          <Typography role="status" textAlign="center">
            {t('verifyEmail.verifying')}
          </Typography>
        </>
      )}

      {status === 'success' && (
        <>
          <Alert severity="success" role="status" sx={{ mb: 3 }}>
            {t('verifyEmail.success')}
          </Alert>
          <Button
            component={RouterLink}
            to="/login"
            variant="contained"
            fullWidth
            size="large"
          >
            {t('auth.signIn')}
          </Button>
        </>
      )}

      {status === 'error' && (
        <>
          <Alert severity="error" sx={{ mb: 3 }}>
            {errorText}
          </Alert>
          {email && !resent && (
            <Button
              variant="outlined"
              onClick={handleResend}
              fullWidth
              loading={resending}
              sx={{ mb: 2 }}
            >
              {t('verifyEmail.resendButton')}
            </Button>
          )}
          {resent && (
            <Alert severity="info" role="status" sx={{ mb: 2 }}>
              {t('verifyEmail.resent')}
            </Alert>
          )}
          <Typography variant="body2" textAlign="center">
            <Link component={RouterLink} to="/login">
              {t('verifyEmail.backToSignIn')}
            </Link>
          </Typography>
        </>
      )}
    </AuthCard>
  );
}
