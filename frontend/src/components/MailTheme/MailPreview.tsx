import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import LoadingSpinner from '../Common/LoadingSpinner';
import { useMailPreview } from '../../hooks/useMailTheme';
import type { MailTheme } from '../../lib/mailTheme';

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
      {preview.data && (
        // The empty sandbox runs no script and follows no link.
        <iframe
          title={t('mailTheme.preview')}
          sandbox=""
          srcDoc={preview.data}
          className="h-[640px] w-full rounded-xl border bg-white"
        />
      )}
    </section>
  );
}
