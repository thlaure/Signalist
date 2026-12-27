import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Link } from 'react-router-dom';
import { usePrivacy } from '../../hooks/usePrivacy';
import { hasDigestConsents } from '../../lib/digest';

/** Says why no email arrives, and where to change it. Nothing when all is well. */
export default function MailNotice() {
  const { t } = useTranslation();
  const { data } = usePrivacy().profile;

  if (!data) return null;
  if (!data.processingRestricted && hasDigestConsents(data)) return null;

  const isPaused = data.processingRestricted;

  return (
    <Alert variant="warning" role="status">
      {t(isPaused ? 'digest.paused' : 'digest.mailOff')}
      <Button asChild variant="outline" size="sm">
        <Link to="/settings">{t(isPaused ? 'digest.resume' : 'digest.turnOn')}</Link>
      </Button>
    </Alert>
  );
}
