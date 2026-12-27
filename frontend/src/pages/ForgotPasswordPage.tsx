import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthCard from '../components/Auth/AuthCard';
import FormField from '../components/Common/FormField';
import TextLink from '../components/Common/TextLink';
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
        <Alert variant="destructive">{errorMessage(request.error, t)}</Alert>
      )}

      {request.isSuccess ? (
        <>
          <Alert variant="success" role="status">
            {t('forgotPassword.sent', { email: request.variables.email })}
          </Alert>
          <Button variant="outline" className="w-full" onClick={() => request.reset()}>
            {t('forgotPassword.again')}
          </Button>
        </>
      ) : (
        <form onSubmit={handleSubmit} className="space-y-4">
          <FormField
            label={t('auth.email')}
            type="email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            required
            autoFocus
            autoComplete="email"
          />
          <Button
            type="submit"
            className="w-full"
            disabled={!email.trim()}
            loading={request.isPending}
          >
            {t('forgotPassword.submit')}
          </Button>
        </form>
      )}

      <TextLink to="/login" className="text-sm">
        {t('auth.backToSignIn')}
      </TextLink>
    </AuthCard>
  );
}
