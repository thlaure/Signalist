import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Link } from 'react-router-dom';
import { usePrivacy } from '../../hooks/usePrivacy';

/** Says why no email arrives, and where to change it. Nothing when all is well. */
export default function MailNotice() {
  const { t } = useTranslation();
  const { data } = usePrivacy().profile;

  if (!data || data.mail === 'on') return null;

  return (
    <Alert variant="warning" role="status">
      {t(data.mail === 'paused' ? 'digest.paused' : 'digest.mailOff')}
      <Button asChild variant="outline" size="sm">
        <Link to="/settings">{t('common.openSettings')}</Link>
      </Button>
    </Alert>
  );
}
