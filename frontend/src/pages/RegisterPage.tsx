import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { register } from '../api/auth';
import AuthCard from '../components/Auth/AuthCard';
import FormField from '../components/Common/FormField';
import PasswordField from '../components/Common/PasswordField';
import TextLink from '../components/Common/TextLink';
import { errorMessage, refusedFields } from '../lib/errors';
import { toLocale } from '../lib/locale';
import { privacyUrl } from '../lib/siteUrl';

export default function RegisterPage() {
  const navigate = useNavigate();
  const { t, i18n } = useTranslation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [refused, setRefused] = useState<string[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const locale = toLocale(i18n.language) ?? 'en';
  const privacy = privacyUrl(locale);

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setRefused([]);
    setLoading(true);

    try {
      await register({
        email,
        password,
        locale,
      });
      navigate('/check-email', { replace: true, state: { email } });
    } catch (err) {
      const fields = refusedFields(err);
      setRefused(fields);
      if (fields.length === 0) setError(errorMessage(err, t));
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
          error={refused.includes('email') ? t('auth.invalidEmail') : null}
          onChange={(e) => {
            setEmail(e.target.value);
            setRefused(refused.filter((field) => field !== 'email'));
          }}
          required
          autoComplete="email"
          autoFocus
        />
        <PasswordField
          label={t('auth.password')}
          value={password}
          help={t('auth.passwordHelp')}
          error={refused.includes('password') ? t('auth.passwordTooShort') : null}
          onChange={(e) => {
            setPassword(e.target.value);
            setRefused(refused.filter((field) => field !== 'password'));
          }}
          required
          autoComplete="new-password"
        />
        <Button
          type="submit"
          className="w-full"
          disabled={!email || !password}
          loading={loading}
        >
          {t('auth.signUp')}
        </Button>
      </form>

      <p className="text-muted-foreground text-sm">
        {t('auth.haveAccount')}{' '}
        <TextLink to="/login">{t('auth.signIn')}</TextLink>
      </p>
      {privacy && (
        <p className="text-sm">
          <a href={privacy} className="text-muted-foreground underline underline-offset-4">
            {t('auth.privacy')}
          </a>
        </p>
      )}
    </AuthCard>
  );
}
