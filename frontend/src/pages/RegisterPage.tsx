import { useState, type FormEvent } from 'react';
import { useNavigate, Link as RouterLink } from 'react-router-dom';
import Box from '@mui/material/Box';
import TextField from '@mui/material/TextField';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import Link from '@mui/material/Link';
import { useTranslation } from 'react-i18next';
import { register } from '../api/auth';
import AuthCard from '../components/Auth/AuthCard';
import NewPasswordFields from '../components/Auth/NewPasswordFields';
import { errorMessage } from '../lib/errors';
import { toLocale } from '../lib/locale';
import { newPasswordProblem } from '../lib/password';

export default function RegisterPage() {
  const navigate = useNavigate();
  const { t, i18n } = useTranslation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);

    const problem = newPasswordProblem(password, confirmPassword);
    if (problem) {
      setError(t(problem));
      return;
    }

    setLoading(true);

    try {
      await register({
        email,
        password,
        locale: toLocale(i18n.language) ?? 'en',
      });
      navigate('/check-email', { replace: true, state: { email } });
    } catch (err) {
      setError(errorMessage(err, t, 'auth.checkFields'));
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthCard title={t('auth.createAccount')}>
      {error && (
        <Alert severity="error" sx={{ mb: 3 }}>
          {error}
        </Alert>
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
        <NewPasswordFields
          label={t('auth.password')}
          password={password}
          confirmation={confirmPassword}
          onPasswordChange={setPassword}
          onConfirmationChange={setConfirmPassword}
        />
        <Button
          type="submit"
          variant="contained"
          fullWidth
          size="large"
          disabled={!email || !password || !confirmPassword}
          loading={loading}
        >
          {t('auth.signUp')}
        </Button>
      </Box>

      <Typography
        variant="body2"
        color="text.secondary"
        textAlign="center"
        mt={3}
      >
        {t('auth.haveAccount')}{' '}
        <Link component={RouterLink} to="/login">
          {t('auth.signIn')}
        </Link>
      </Typography>
    </AuthCard>
  );
}
