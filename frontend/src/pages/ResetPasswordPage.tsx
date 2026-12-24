import { useState, type FormEvent } from 'react';
import { Link as RouterLink, useSearchParams } from 'react-router-dom';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import { useTranslation } from 'react-i18next';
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
  const [formError, setFormError] = useState<string | null>(null);

  const link = readLink(searchParams);
  const isLinkRefused = problemSlug(reset.error) === 'invalid-reset-link';

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (!link) return;

    const problem = newPasswordProblem(password, confirmation);
    setFormError(problem);
    if (problem === null) reset.mutate({ ...link, password });
  };

  if (reset.isSuccess) {
    return (
      <AuthCard title={t('resetPassword.title')}>
        <Alert severity="success" role="status" sx={{ mb: 3 }}>
          {t('resetPassword.success')}
        </Alert>
        <Button
          component={RouterLink}
          to="/login"
          variant="contained"
          size="large"
          fullWidth
        >
          {t('auth.signIn')}
        </Button>
      </AuthCard>
    );
  }

  if (!link || isLinkRefused) {
    return (
      <AuthCard title={t('resetPassword.title')}>
        <Alert severity="error" sx={{ mb: 3 }}>
          {t(link ? 'errors.invalidResetLink' : 'resetPassword.incomplete')}
        </Alert>
        <Button
          component={RouterLink}
          to="/forgot-password"
          variant="contained"
          size="large"
          fullWidth
        >
          {t('resetPassword.newLink')}
        </Button>
      </AuthCard>
    );
  }

  const error =
    (formError && t(formError)) ||
    (reset.error && errorMessage(reset.error, t));

  return (
    <AuthCard title={t('resetPassword.title')}>
      {error && (
        <Alert severity="error" sx={{ mb: 3 }}>
          {error}
        </Alert>
      )}
      <Box component="form" onSubmit={handleSubmit} noValidate>
        <NewPasswordFields
          label={t('resetPassword.newPassword')}
          password={password}
          confirmation={confirmation}
          onPasswordChange={setPassword}
          onConfirmationChange={setConfirmation}
        />
        <Button
          type="submit"
          variant="contained"
          size="large"
          fullWidth
          disabled={!password || !confirmation}
          loading={reset.isPending}
        >
          {t('resetPassword.submit')}
        </Button>
      </Box>
    </AuthCard>
  );
}
