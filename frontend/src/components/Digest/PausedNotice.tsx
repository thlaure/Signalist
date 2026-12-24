import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';

/** While an account is paused nothing else can be done: this replaces the other calls to action. */
export default function PausedNotice() {
  const { t } = useTranslation();

  return (
    <Alert
      severity="warning"
      role="status"
      action={
        <Button component={RouterLink} to="/settings" color="inherit">
          {t('digest.openSettings')}
        </Button>
      }
    >
      {t('digest.paused')}
    </Alert>
  );
}
