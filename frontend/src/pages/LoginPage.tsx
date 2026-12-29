import { useState, type FormEvent } from 'react';
import { useNavigate, useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthCard from '../components/Auth/AuthCard';
import FormField from '../components/Common/FormField';
import PasswordField from '../components/Common/PasswordField';
import TextLink from '../components/Common/TextLink';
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
        <Alert role="status">{t('auth.sessionExpired')}</Alert>
      )}
      {error && (
        <Alert variant="destructive">
          {error}
          {emailNotVerified && (
            <TextLink to="/check-email" state={{ email }}>
              {t('auth.resendVerification')}
            </TextLink>
          )}
        </Alert>
      )}

      <form onSubmit={handleSubmit} noValidate className="space-y-4">
        <FormField
          label={t('auth.email')}
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          required
          autoComplete="email"
          autoFocus
        />
        <PasswordField
          label={t('auth.password')}
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          required
          autoComplete="current-password"
        />
        <Button
          type="submit"
          className="w-full"
          disabled={!email || !password}
          loading={loading}
        >
          {t('auth.signIn')}
        </Button>
      </form>

      <div className="flex flex-wrap justify-between gap-2 text-sm">
        <TextLink to="/forgot-password">{t('auth.forgotPassword')}</TextLink>
        <TextLink to="/register">{t('auth.signUp')}</TextLink>
      </div>
    </AuthCard>
  );
}
