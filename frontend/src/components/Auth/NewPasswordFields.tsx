import { useTranslation } from 'react-i18next';
import FormField from '../Common/FormField';

interface NewPasswordFieldsProps {
  label: string;
  password: string;
  confirmation: string;
  /** What `newPasswordProblem` found when the form was sent, or null. */
  problem: string | null;
  onPasswordChange: (value: string) => void;
  onConfirmationChange: (value: string) => void;
}

export default function NewPasswordFields({
  label,
  password,
  confirmation,
  problem,
  onPasswordChange,
  onConfirmationChange,
}: NewPasswordFieldsProps) {
  const { t } = useTranslation();
  const isMismatch = problem === 'auth.passwordsMismatch';

  return (
    <>
      <FormField
        label={label}
        type="password"
        value={password}
        onChange={(event) => onPasswordChange(event.target.value)}
        required
        autoComplete="new-password"
        help={t('auth.passwordHelp')}
        error={problem && !isMismatch ? t(problem) : null}
      />
      <FormField
        label={t('auth.confirmPassword')}
        type="password"
        value={confirmation}
        onChange={(event) => onConfirmationChange(event.target.value)}
        required
        autoComplete="new-password"
        error={isMismatch ? t('auth.passwordsMismatch') : null}
      />
    </>
  );
}
