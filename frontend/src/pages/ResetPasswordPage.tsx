import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthCard from '../components/Auth/AuthCard';
import PasswordField from '../components/Common/PasswordField';
import { useResetPassword } from '../hooks/useAccountRecovery';
import { errorMessage, problemSlug, refusedFields } from '../lib/errors';

function readLink(params: URLSearchParams) {
  const userId = params.get('userId');
  const signature = params.get('signature');
  const expiresAt = Number(params.get('expiresAt'));

  return userId && signature && Number.isInteger(expiresAt) && expiresAt > 0
    ? { userId, signature, expiresAt }
    : null;
}

export default function ResetPasswordPage() {
  const { t } = useTranslation();
  const [searchParams] = useSearchParams();
  const reset = useResetPassword();
  const [password, setPassword] = useState('');

  const link = readLink(searchParams);
  const isLinkRefused = problemSlug(reset.error) === 'invalid-reset-link';
  const isPasswordRefused = refusedFields(reset.error).includes('password');

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (link) reset.mutate({ ...link, password });
  };

  if (reset.isSuccess) {
    return (
      <AuthCard title={t('resetPassword.title')}>
        <Alert variant="success" role="status">
          {t('resetPassword.success')}
        </Alert>
        <Button asChild className="w-full">
          <Link to="/login">{t('auth.signIn')}</Link>
        </Button>
      </AuthCard>
    );
  }

  if (!link || isLinkRefused) {
    return (
      <AuthCard title={t('resetPassword.title')}>
        <Alert variant="destructive">
          {t(link ? 'errors.invalidResetLink' : 'resetPassword.incomplete')}
        </Alert>
        <Button asChild className="w-full">
          <Link to="/forgot-password">{t('resetPassword.newLink')}</Link>
        </Button>
      </AuthCard>
    );
  }

  return (
    <AuthCard title={t('resetPassword.title')}>
      {reset.error && !isPasswordRefused && (
        <Alert variant="destructive">{errorMessage(reset.error, t)}</Alert>
      )}
      <form onSubmit={handleSubmit} noValidate className="space-y-4">
        <PasswordField
          label={t('resetPassword.newPassword')}
          value={password}
          help={t('auth.passwordHelp')}
          error={isPasswordRefused ? t('auth.passwordTooShort') : null}
          onChange={(event) => {
            setPassword(event.target.value);
            reset.reset();
          }}
          required
          autoComplete="new-password"
        />
        <Button
          type="submit"
          className="w-full"
          disabled={!password}
          loading={reset.isPending}
        >
          {t('resetPassword.submit')}
        </Button>
      </form>
    </AuthCard>
  );
}
