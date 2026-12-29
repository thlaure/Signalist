import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import LoadingSpinner from '../Common/LoadingSpinner';
import { useMailPreview } from '../../hooks/useMailTheme';
import type { MailTheme } from '../../lib/mailTheme';
import MailFrame from './MailFrame';

interface MailPreviewProps {
  theme: MailTheme;
  teamId?: string;
}

export default function MailPreview({ theme, teamId }: MailPreviewProps) {
  const { t } = useTranslation();
  const preview = useMailPreview(theme, teamId);

  return (
    <section className="space-y-2">
      <h2>{t('mailTheme.preview')}</h2>
      <p className="text-muted-foreground text-sm">{t('mailTheme.previewHelp')}</p>
      {preview.isError && (
        <Alert variant="warning">{t('mailTheme.previewFailed')}</Alert>
      )}
      {preview.isPending && <LoadingSpinner />}
      {preview.data && <MailFrame title={t('mailTheme.preview')} html={preview.data} />}
    </section>
  );
}
