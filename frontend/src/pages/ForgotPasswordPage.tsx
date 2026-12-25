import { useState, type FormEvent } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Link from '@mui/material/Link';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import AuthCard from '../components/Auth/AuthCard';
import { useForgotPassword } from '../hooks/useAccountRecovery';
import { errorMessage } from '../lib/errors';

export default function ForgotPasswordPage() {
  const { t } = useTranslation();
  const request = useForgotPassword();
  const [email, setEmail] = useState('');

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    request.mutate({ email: email.trim() });
  };

  return (
    <AuthCard
      title={t('forgotPassword.title')}
      help={request.isSuccess ? undefined : t('forgotPassword.help')}
    >
      {request.isError && (
        <Alert severity="error" sx={{ mb: 3 }}>
          {errorMessage(request.error, t)}
        </Alert>
      )}

      {request.isSuccess ? (
        <>
          <Alert severity="success" role="status" sx={{ mb: 2 }}>
            {t('forgotPassword.sent', { email: request.variables.email })}
          </Alert>
          <Button fullWidth onClick={() => request.reset()}>
            {t('forgotPassword.again')}
          </Button>
        </>
      ) : (
        <Box component="form" onSubmit={handleSubmit}>
          <TextField
            label={t('auth.email')}
            type="email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            fullWidth
            required
            autoFocus
            autoComplete="email"
            sx={{ mb: 3 }}
          />
          <Button
            type="submit"
            variant="contained"
            size="large"
            fullWidth
            disabled={!email.trim()}
            loading={request.isPending}
          >
            {t('forgotPassword.submit')}
          </Button>
        </Box>
      )}

      <Typography variant="body2" textAlign="center" mt={3}>
        <Link component={RouterLink} to="/login">
          {t('auth.backToSignIn')}
        </Link>
      </Typography>
    </AuthCard>
  );
}
