import TextField from '@mui/material/TextField';
import { useTranslation } from 'react-i18next';

interface NewPasswordFieldsProps {
  label: string;
  password: string;
  confirmation: string;
  onPasswordChange: (value: string) => void;
  onConfirmationChange: (value: string) => void;
}

export default function NewPasswordFields({
  label,
  password,
  confirmation,
  onPasswordChange,
  onConfirmationChange,
}: NewPasswordFieldsProps) {
  const { t } = useTranslation();
  const isMismatch = confirmation.length > 0 && password !== confirmation;

  return (
    <>
      <TextField
        label={label}
        type="password"
        value={password}
        onChange={(event) => onPasswordChange(event.target.value)}
        fullWidth
        required
        autoComplete="new-password"
        helperText={t('auth.passwordHelp')}
        sx={{ mb: 2 }}
      />
      <TextField
        label={t('auth.confirmPassword')}
        type="password"
        value={confirmation}
        onChange={(event) => onConfirmationChange(event.target.value)}
        fullWidth
        required
        autoComplete="new-password"
        error={isMismatch}
        helperText={isMismatch ? t('auth.passwordsMismatch') : undefined}
        sx={{ mb: 3 }}
      />
    </>
  );
}
