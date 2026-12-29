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
import { isProblemError } from '../api/client';
import { errorMessage } from '../lib/errors';
import { toLocale } from '../lib/locale';
import { newPasswordProblem } from '../lib/password';

export default function RegisterPage() {
  const navigate = useNavigate();
  const { t, i18n } = useTranslation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [passwordProblem, setPasswordProblem] = useState<string | null>(null);
  const [isEmailInvalid, setIsEmailInvalid] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);

    const problem = newPasswordProblem(password, confirmPassword);
    setPasswordProblem(problem);
    if (problem) return;

    setLoading(true);

    try {
      await register({
        email,
        password,
        locale: toLocale(i18n.language) ?? 'en',
      });
      navigate('/check-email', { replace: true, state: { email } });
    } catch (err) {
      // The password was checked above, so only the address can be refused.
      if (isProblemError(err) && err.problem.status === 422) setIsEmailInvalid(true);
      else setError(errorMessage(err, t));
    } finally {
      setLoading(false);
    }
  };

  return (
    <AuthCard title={t('auth.createAccount')}>
      {error && <Alert variant="destructive">{error}</Alert>}

      <form onSubmit={handleSubmit} noValidate className="space-y-4">
        <FormField
          label={t('auth.email')}
          type="email"
          value={email}
          error={isEmailInvalid ? t('auth.invalidEmail') : null}
          onChange={(e) => {
            setEmail(e.target.value);
            setIsEmailInvalid(false);
          }}
          required
          autoComplete="email"
          autoFocus
        />
        <NewPasswordFields
          label={t('auth.password')}
          password={password}
          confirmation={confirmPassword}
          problem={passwordProblem}
          onPasswordChange={(value) => {
            setPassword(value);
            setPasswordProblem(null);
          }}
          onConfirmationChange={(value) => {
            setConfirmPassword(value);
            setPasswordProblem(null);
          }}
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
