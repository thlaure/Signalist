import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthCard from '../components/Auth/AuthCard';
import NewPasswordFields from '../components/Auth/NewPasswordFields';
import { useResetPassword } from '../hooks/useAccountRecovery';
import { errorMessage, problemSlug } from '../lib/errors';
import { newPasswordProblem } from '../lib/password';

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
  const [confirmation, setConfirmation] = useState('');
  const [problem, setProblem] = useState<string | null>(null);

  const link = readLink(searchParams);
  const isLinkRefused = problemSlug(reset.error) === 'invalid-reset-link';

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (!link) return;

    const found = newPasswordProblem(password, confirmation);
    setProblem(found);
    if (found === null) reset.mutate({ ...link, password });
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
      {reset.error && <Alert variant="destructive">{errorMessage(reset.error, t)}</Alert>}
      <form onSubmit={handleSubmit} noValidate className="space-y-4">
        <NewPasswordFields
          label={t('resetPassword.newPassword')}
          password={password}
          confirmation={confirmation}
          problem={problem}
          onPasswordChange={(value) => {
            setPassword(value);
            setProblem(null);
          }}
          onConfirmationChange={(value) => {
            setConfirmation(value);
            setProblem(null);
          }}
        />
        <Button
          type="submit"
          className="w-full"
          disabled={!password || !confirmation}
          loading={reset.isPending}
        >
          {t('resetPassword.submit')}
        </Button>
      </form>
    </AuthCard>
  );
}
