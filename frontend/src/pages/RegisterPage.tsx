import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { register } from '../api/auth';
import AuthCard from '../components/Auth/AuthCard';
import NewPasswordFields from '../components/Auth/NewPasswordFields';
import FormField from '../components/Common/FormField';
import TextLink from '../components/Common/TextLink';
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
    <AuthCard title={t('auth.createAccount')} help={t('auth.promise')}>
      {error && <Alert variant="destructive">{error}</Alert>}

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
        <NewPasswordFields
          label={t('auth.password')}
          password={password}
          confirmation={confirmPassword}
          onPasswordChange={setPassword}
          onConfirmationChange={setConfirmPassword}
        />
        <Button
          type="submit"
          className="w-full"
          disabled={!email || !password || !confirmPassword}
          loading={loading}
        >
          {t('auth.signUp')}
        </Button>
      </form>

      <p className="text-muted-foreground text-sm">
        {t('auth.haveAccount')}{' '}
        <TextLink to="/login">{t('auth.signIn')}</TextLink>
      </p>
    </AuthCard>
  );
}
