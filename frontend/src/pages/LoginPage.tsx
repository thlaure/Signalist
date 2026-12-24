import { useState, type FormEvent } from 'react';
import { useNavigate, useLocation, Link as RouterLink } from 'react-router-dom';
import Box from '@mui/material/Box';
import TextField from '@mui/material/TextField';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import Link from '@mui/material/Link';
import { useTranslation } from 'react-i18next';
import AuthCard from '../components/Auth/AuthCard';
import { useAuth } from '../hooks/useAuth';
import { errorMessage, problemSlug } from '../lib/errors';

/** Only follow paths inside the app, never an address someone slipped into the link. */
function safeReturnPath(state: unknown): string {
  const target =
    typeof state === 'object' && state !== null && 'returnTo' in state
      ? state.returnTo
      : null;
  const isInternalPath =
    typeof target === 'string' &&
    target.startsWith('/') &&
    !target.startsWith('//') &&
    !target.includes('\\');

  return isInternalPath ? target : '/';
}

export default function LoginPage() {
  const { login, hasSessionExpired } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const { t } = useTranslation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [emailNotVerified, setEmailNotVerified] = useState(false);
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setEmailNotVerified(false);
    setLoading(true);

    try {
      await login({ email, password });
      navigate(safeReturnPath(location.state), { replace: true });
    } catch (err) {
      setEmailNotVerified(problemSlug(err) === 'email-not-verified');
      setError(errorMessage(err, t));
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthCard title={t('auth.signInToAccount')}>
      {hasSessionExpired && !error && (
        <Alert severity="info" role="status" sx={{ mb: 3 }}>
          {t('auth.sessionExpired')}
        </Alert>
      )}
      {error && (
        <Alert severity="error" sx={{ mb: emailNotVerified ? 1 : 3 }}>
          {error}
        </Alert>
      )}

      {emailNotVerified && (
        <Typography variant="body2" sx={{ mb: 3 }}>
          <Link
            component={RouterLink}
            to="/check-email"
            state={{ email }}
          >
            {t('auth.resendVerification')}
          </Link>
        </Typography>
      )}

      <Box component="form" onSubmit={handleSubmit} noValidate>
        <TextField
          label={t('auth.email')}
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          fullWidth
          required
          autoComplete="email"
          autoFocus
          sx={{ mb: 2 }}
        />
        <TextField
          label={t('auth.password')}
          type="password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          fullWidth
          required
          autoComplete="current-password"
          sx={{ mb: 1 }}
        />
        <Typography variant="body2" textAlign="right" mb={2}>
          <Link component={RouterLink} to="/forgot-password">
            {t('auth.forgotPassword')}
          </Link>
        </Typography>
        <Button
          type="submit"
          variant="contained"
          fullWidth
          size="large"
          disabled={!email || !password}
          loading={loading}
        >
          {t('auth.signIn')}
        </Button>
      </Box>

      <Typography
        variant="body2"
        color="text.secondary"
        textAlign="center"
        mt={3}
      >
        {t('auth.noAccount')}{' '}
        <Link component={RouterLink} to="/register">
          {t('auth.signUp')}
        </Link>
      </Typography>
    </AuthCard>
  );
}
