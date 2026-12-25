import { useState } from 'react';
import { useLocation, Link as RouterLink } from 'react-router-dom';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Link from '@mui/material/Link';
import Typography from '@mui/material/Typography';
import { Trans, useTranslation } from 'react-i18next';
import AuthCard from '../components/Auth/AuthCard';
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
      <Typography color="text.secondary" textAlign="center" mb={3}>
        {t('checkEmail.spam')}
      </Typography>

      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}
      {resent && (
        <Alert severity="info" role="status" sx={{ mb: 2 }}>
          {t('checkEmail.resent')}
        </Alert>
      )}

      {email && (
        <Button
          variant="outlined"
          fullWidth
          onClick={() => void handleResend()}
          disabled={resent}
          loading={resending}
          sx={{ mb: 3 }}
        >
          {t('checkEmail.resendButton')}
        </Button>
      )}

      <Typography variant="body2" color="text.secondary" textAlign="center">
        {t('checkEmail.alreadyVerified')}{' '}
        <Link component={RouterLink} to="/login">
          {t('auth.signIn')}
        </Link>
      </Typography>
    </AuthCard>
  );
}
